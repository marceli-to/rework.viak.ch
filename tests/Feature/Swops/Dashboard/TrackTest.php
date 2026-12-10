<?php

declare(strict_types=1);

use App\Enums\InvoiceStatus;
use App\Models\LicenceOrder;
use App\Models\LicenceOrderItem;
use App\Swops\Dashboard\Board;
use App\Swops\Dashboard\Signals;
use App\Swops\Dashboard\Step;
use App\Swops\Dashboard\Track;
use App\Swops\Models\SwopsAction;
use App\Swops\Models\SwopsAlert;
use App\Swops\Models\SwopsLine;
use App\Swops\Support\AppTime;
use Carbon\CarbonImmutable;
use Tests\Feature\Swops\Support\Fixtures;

// The five steps of a line, real state only: they follow `LineStatus::of()`, so a step whose mark
// is missing still shows as done when a later one is there.

$at = Fixtures::at(...);

beforeEach(function () {
	Fixtures::manage();
	config(['swops.mode' => 'shadow']);
});

/** @return list<Step> the track of the first line of order 91001 at `$now` */
$trackOf = function (CarbonImmutable $now): array {
	$board = new Board;
	$signals = Signals::load($board->orders(), $now);
	$view = $board->find('91001');

	return (new Track)->line($view, $view->lines()[0], $signals);
};

$states = fn (array $steps) => array_map(fn (Step $s) => $s->state, $steps);

$lineState = function (LicenceOrderItem $item, array $values): void {
	SwopsLine::updateOrCreate(['licence_order_item_id' => $item->id],
		array_map(fn ($v) => $v instanceof CarbonImmutable ? AppTime::of($v) : $v, $values));
};

$paidOrder = function (array $lines = [Fixtures::MXO]): LicenceOrder {
	$order = Fixtures::order('91001', $lines);
	Fixtures::paid($order);
	Fixtures::engine()->onPaid('91001', 'pay:91001', Fixtures::at(0));

	return $order->refresh();
};

it('shows a paid ComLine line waiting for the team', function () use ($at, $trackOf, $states, $paidOrder) {
	$paidOrder();

	$steps = $trackOf($at(0, 10));

	expect($states($steps))->toBe(['done', 'wait', 'todo', 'todo', 'todo'])
		->and(array_map(fn (Step $s) => $s->key, $steps))->toBe(['paid', 'ordered', 'confirmed', 'issued', 'delivered'])
		->and($steps[0]->actor)->toBe('RMA')
		->and($steps[0]->at?->equalTo($at(0)))->toBeTrue()
		->and($steps[1]->actor)->toBe('Team');
});

it('marks the waiting step as stuck when there is an alert for it', function () use ($at, $trackOf, $states, $lineState, $paidOrder) {
	$order = $paidOrder();
	$lineState($order->items[0], ['supplier_ordered_at' => $at(0, 10)]);
	SwopsAlert::create(['licence_order_item_id' => $order->items[0]->id, 'status' => 'ordered', 'stage' => 'alert', 'at' => AppTime::of($at(3)), 'mode' => 'shadow']);

	$steps = $trackOf($at(3, 9, 30));

	expect($states($steps))->toBe(['done', 'done', 'stuck', 'todo', 'todo'])
		->and([$steps[1]->actor, $steps[2]->actor])->toBe(['Team', 'ComLine'])
		->and($steps[1]->at?->equalTo($at(0, 10)))->toBeTrue();
});

it('shows a line ticked Versendet as done all through', function () use ($at, $trackOf, $states, $paidOrder) {
	$order = $paidOrder();
	$order->items[0]->forceFill(['dispatched_at' => AppTime::of($at(1))])->save();

	$steps = $trackOf($at(2));

	expect($states($steps))->toBe(['done', 'done', 'done', 'done', 'done'])
		->and($steps[1]->at)->toBeNull()
		->and($steps[4]->at?->equalTo($at(1)))->toBeTrue();
});

it('does not credit ComLine with a licence a Versendet tick filled in', function () use ($at, $trackOf, $states, $paidOrder) {
	$paidOrder();
	// the app's tick runs this; it also sets issued_at to the tick's moment when ComLine's Lieferstatus is missing
	Fixtures::engine()->onPerson('person_delivered', '91001', 'u-mxo', 'pd:91001', $at(1, 9));

	$steps = $trackOf($at(2));

	expect($states($steps))->toBe(['done', 'done', 'done', 'done', 'done'])
		->and([$steps[1]->actor, $steps[1]->at])->toBe([null, null])
		->and([$steps[3]->actor, $steps[3]->at])->toBe([null, null])
		->and($steps[4]->at?->equalTo($at(1, 9)))->toBeTrue();
});

it('shows a bought-ahead line waiting on the payment and on ComLine', function () use ($at, $trackOf, $states, $lineState) {
	$order = Fixtures::order('91001');
	$lineState($order->items[0], ['supplier_ordered_at' => $at(0)]);

	$steps = $trackOf($at(0, 12));

	expect($states($steps))->toBe(['wait', 'done', 'wait', 'todo', 'todo'])
		->and([$steps[0]->actor, $steps[2]->actor])->toBe(['Kunde', 'ComLine']);
});

it('holds the delivery of an unpaid line back for the payment', function () use ($at, $trackOf, $states, $lineState) {
	$order = Fixtures::order('91001');
	$lineState($order->items[0], ['supplier_ordered_at' => $at(0), 'confirmed_at' => $at(0, 10), 'issued_at' => $at(0, 14)]);

	expect($states($trackOf($at(1))))->toBe(['wait', 'done', 'done', 'done', 'todo']);
});

it('gives a hand line three steps', function () use ($at, $trackOf, $states, $paidOrder) {
	Fixtures::product('McNeel', 'RH-8', null);
	$paidOrder([['u-rh', 'RH-8', null, 1]]);

	$steps = $trackOf($at(0, 15));

	expect(array_map(fn (Step $s) => $s->key, $steps))->toBe(['paid', 'manual', 'delivered'])
		->and($states($steps))->toBe(['done', 'manual', 'wait']);
});

it('shows a live supplier action as done by Software Ops', function () use ($at, $trackOf, $lineState, $paidOrder) {
	$order = $paidOrder();
	$lineState($order->items[0], ['supplier_ordered_at' => $at(0, 10)]);
	SwopsAction::create(['kind' => 'supplier', 'key' => 'k1', 'licence_order_id' => $order->id, 'data' => [], 'mode' => 'live', 'occurred_at' => AppTime::of($at(0))]);

	$steps = $trackOf($at(1));

	expect([$steps[1]->state, $steps[1]->actor])->toBe(['so', 'Software Ops']);
});

it('shows nobody on turn for a frozen order', function () use ($at, $trackOf, $states) {
	$order = Fixtures::order('91001');
	$order->invoice->forceFill(['status' => InvoiceStatus::Cancelled])->save();

	expect($states($trackOf($at(0))))->toBe(['todo', 'todo', 'todo', 'todo', 'todo']);
});
