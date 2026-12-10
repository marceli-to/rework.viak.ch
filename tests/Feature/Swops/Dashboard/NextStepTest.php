<?php

declare(strict_types=1);

use App\Enums\InvoiceStatus;
use App\Models\LicenceOrder;
use App\Models\LicenceOrderItem;
use App\Swops\Dashboard\Board;
use App\Swops\Dashboard\NextStep;
use App\Swops\Dashboard\Signals;
use App\Swops\Models\SwopsAction;
use App\Swops\Models\SwopsAlert;
use App\Swops\Models\SwopsLine;
use App\Swops\Support\AppTime;
use Carbon\CarbonImmutable;
use Tests\Feature\Swops\Support\Fixtures;

// The dashboard's next step per order: one fixed text per state, derived from the facts. Fixture
// times are UTC, the texts are in Zürich time (one hour later in November).

$at = Fixtures::at(...);

beforeEach(function () {
	Fixtures::manage();
	config(['swops.mode' => 'shadow']);
});

/** The next step, the groups, the signals and the view of order `$number` at `$now`. */
$nextOf = function (string $number, CarbonImmutable $now): array {
	$board = new Board;
	$signals = Signals::load($board->orders(), $now);
	$view = $board->find($number);
	$next = (new NextStep)->for($view, $signals);

	return [$next, (new NextStep)->groups($view, $next, $signals), $signals, $view];
};

$lineState = function (LicenceOrderItem $item, array $values): void {
	SwopsLine::updateOrCreate(['licence_order_item_id' => $item->id],
		array_map(fn ($v) => $v instanceof CarbonImmutable ? AppTime::of($v) : $v, $values));
};

$alert = function (LicenceOrderItem $item, string $status, CarbonImmutable $at): void {
	SwopsAlert::create(['licence_order_item_id' => $item->id, 'status' => $status, 'stage' => 'alert', 'at' => AppTime::of($at), 'mode' => 'shadow']);
};

$paidOrder = function (string $number = '91001', array $lines = [Fixtures::MXO]): LicenceOrder {
	$order = Fixtures::order($number, $lines);
	Fixtures::paid($order);
	Fixtures::engine()->onPaid($number, "pay:{$number}", Fixtures::at(0));

	return $order->refresh();
};

it('asks the customer to pay, with the due date', function () use ($at, $nextOf) {
	$order = Fixtures::order();
	$order->invoice->forceFill(['due_at' => '2027-01-06'])->save();

	[$next, $groups] = $nextOf('91001', $at(0));

	expect([$next->who, $next->text, $next->stuck])->toBe(['Kunde', 'Zahlung offen, fällig 06.01.', false])
		->and($groups)->toBe(['offen', 'zahlung']);
});

it('marks an overdue invoice as stuck', function () use ($at, $nextOf) {
	$order = Fixtures::order();
	$order->invoice->forceFill(['due_at' => '2026-11-16'])->save();

	[$next, $groups] = $nextOf('91001', $at(4));

	expect([$next->who, $next->text, $next->stuck])->toBe(['Kunde', 'Zahlung 4 Tage überfällig', true])
		->and($next->context)->toBe('Rechnung R91001 war am 16.11.2026 fällig. In RMA ist keine Zahlung verbucht.')
		->and($groups)->toBe(['offen', 'haengt', 'zahlung']);
});

it('waits for the payment, not the team, on an unpaid issued line', function () use ($at, $nextOf, $lineState) {
	$order = Fixtures::order();
	$lineState($order->items[0], ['supplier_ordered_at' => $at(0), 'confirmed_at' => $at(0, 10), 'issued_at' => $at(0, 14)]);

	[$next] = $nextOf('91001', $at(1));

	expect($next->who)->toBe('Kunde')
		->and($next->text)->toStartWith('Zahlung offen');
});

it('gives the team the ComLine order once paid', function () use ($at, $nextOf, $paidOrder) {
	$paidOrder();

	[$next, $groups] = $nextOf('91001', $at(0, 10));

	expect([$next->who, $next->text, $next->stuck])->toBe(['Team', 'Bei ComLine bestellen', false])
		->and($next->context)->toBe('Bezahlt am Mo 16.11. um 10:00.')
		->and($groups)->toBe(['offen']);
});

it('marks a paid ComLine line as stuck after its alert', function () use ($at, $nextOf, $alert, $paidOrder) {
	$order = $paidOrder();
	$alert($order->items[0], 'paid', $at(1, 10));

	[$next] = $nextOf('91001', $at(1, 11));

	expect([$next->who, $next->text, $next->stuck])->toBe(['Team', 'Bestellung überfällig', true])
		->and($next->context)->toEndWith('Die Frist ist 1 Arbeitstag.');
});

it('waits for ComLine after the order and counts working days', function () use ($at, $nextOf, $lineState, $alert, $paidOrder) {
	$order = $paidOrder();
	$lineState($order->items[0], ['supplier_ordered_at' => $at(0)]);
	$alert($order->items[0], 'ordered', $at(3));

	[$next, $groups] = $nextOf('91001', $at(3, 9, 30));

	expect([$next->who, $next->text, $next->stuck])->toBe(['ComLine', 'Keine Bestätigung seit 3 Arbeitstagen', true])
		->and($groups)->toBe(['offen', 'haengt', 'lieferant']);
});

it('says the confirmation is pending before the deadline', function () use ($at, $nextOf, $lineState, $paidOrder) {
	$order = $paidOrder();
	$lineState($order->items[0], ['supplier_ordered_at' => $at(0)]);

	[$next] = $nextOf('91001', $at(1));

	expect([$next->who, $next->text, $next->stuck])->toBe(['ComLine', 'Bestätigung ausstehend', false])
		->and($next->context)->toBe('Bestellt am Mo 16.11. um 10:00.');
});

it('counts calendar days for a missing licence', function () use ($at, $nextOf, $lineState, $alert, $paidOrder) {
	$order = $paidOrder();
	$lineState($order->items[0], ['supplier_ordered_at' => $at(0), 'confirmed_at' => $at(0, 10)]);
	$alert($order->items[0], 'confirmed', $at(8));

	[$next] = $nextOf('91001', $at(8, 9, 30));

	expect([$next->who, $next->text, $next->stuck])->toBe(['ComLine', 'Keine Lizenz seit 8 Tagen', true]);
});

it('asks the team for the delivery mail once the licence is in', function () use ($at, $nextOf, $lineState, $paidOrder) {
	$order = $paidOrder();
	$lineState($order->items[0], ['supplier_ordered_at' => $at(0), 'confirmed_at' => $at(0, 10), 'issued_at' => $at(0, 14)]);

	[$next] = $nextOf('91001', $at(0, 15));

	expect([$next->who, $next->text])->toBe(['Team', 'Hinweis-Mail senden']);
});

it('flags a late eLIS line without writing a swops row', function () use ($at, $nextOf, $paidOrder) {
	Fixtures::product('McNeel', 'RH-8', null);
	$paidOrder('91001', [['u-rh', 'RH-8', null, 1]]);
	$rows = SwopsLine::count();

	[$next] = $nextOf('91001', $at(1, 9, 1));

	expect([$next->who, $next->text, $next->stuck])->toBe(['Team', 'eLIS-Lieferung überfällig', true])
		->and($next->context)->toBe('Von Hand über eLIS. Bezahlt am Mo 16.11. um 10:00. Frist für eLIS: 1 Arbeitstag.')
		->and(SwopsLine::count())->toBe($rows);
});

it('says to deliver through eLIS before the deadline', function () use ($at, $nextOf, $paidOrder) {
	Fixtures::product('McNeel', 'RH-8', null);
	$paidOrder('91001', [['u-rh', 'RH-8', null, 1]]);

	[$next] = $nextOf('91001', $at(0, 15));

	expect([$next->who, $next->text, $next->stuck])->toBe(['Team', 'Über eLIS liefern', false]);
});

it('picks the most urgent line and counts the others', function () use ($at, $nextOf, $lineState, $paidOrder) {
	Fixtures::product('McNeel', 'RH-8', null);
	$order = $paidOrder('91001', [['u-rh', 'RH-8', null, 1], Fixtures::MXO]);
	$lineState($order->items[1], ['supplier_ordered_at' => $at(0, 10)]);

	[$next, $groups] = $nextOf('91001', $at(1, 9, 1));

	expect($next->text)->toBe('RH-8 Jahresmietlizenz: eLIS-Lieferung überfällig')
		->and($next->more)->toBe(1)
		->and($groups)->toBe(['offen', 'haengt', 'lieferant']);
});

it('is done when every line is ticked Versendet', function () use ($at, $nextOf, $paidOrder) {
	$order = $paidOrder('91001', [Fixtures::MXO, Fixtures::CHAOS]);
	$order->items[0]->forceFill(['dispatched_at' => AppTime::of($at(1))])->save();
	$order->items[1]->forceFill(['dispatched_at' => AppTime::of($at(2))])->save();

	[$next, $groups] = $nextOf('91001', $at(3));

	expect($next->done())->toBeTrue()
		->and($next->deliveredAt->equalTo($at(2)))->toBeTrue()
		->and($groups)->toBe(['erledigt']);
});

it('hands a frozen order to the team', function () use ($at, $nextOf) {
	$order = Fixtures::order();
	$order->invoice->forceFill(['status' => InvoiceStatus::Cancelled])->save();

	[$next, $groups] = $nextOf('91001', $at(0));

	expect([$next->who, $next->text, $next->stuck])->toBe(['Team', 'Von Hand prüfen', true])
		->and($next->context)->toContain('die Rechnung ist storniert')
		->and($groups)->toBe(['offen', 'haengt']);
});

it('puts a bought-ahead order with an overdue invoice in Hängt', function () use ($at, $nextOf, $lineState) {
	$order = Fixtures::order();
	$order->invoice->forceFill(['due_at' => '2026-11-16'])->save();
	$lineState($order->items[0], ['supplier_ordered_at' => $at(0)]);

	[, $groups] = $nextOf('91001', $at(4));

	expect($groups)->toContain('haengt');
});

it('counts no further lines when every line waits on the payment', function () use ($at, $nextOf) {
	Fixtures::order('91001', [Fixtures::MXO, Fixtures::CHAOS]);

	[$next] = $nextOf('91001', $at(0));

	expect([$next->who, $next->more])->toBe(['Kunde', 0]);
});

it('does not call a cancelled invoice overdue', function () use ($at, $nextOf) {
	$order = Fixtures::order();
	$order->invoice->forceFill(['status' => InvoiceStatus::Cancelled, 'due_at' => '2026-11-16'])->save();

	[, , $signals, $view] = $nextOf('91001', $at(4));

	expect($signals->overdue($view))->toBeFalse();
});

it('counts only live actions as done by Software Ops', function () use ($at, $nextOf, $paidOrder) {
	$order = $paidOrder();
	$action = fn (string $key, string $mode) => SwopsAction::create(['kind' => 'supplier', 'key' => $key, 'licence_order_id' => $order->id,
		'data' => [], 'mode' => $mode, 'occurred_at' => AppTime::of($at(0))]);
	$action('k-shadow', 'shadow');

	[, , $signals, $view] = $nextOf('91001', $at(1));
	expect($signals->byOps($view, $view->lines()[0]))->toBe([]);

	$action('k-live', 'live');
	[, , $signals, $view] = $nextOf('91001', $at(1));
	expect($signals->byOps($view, $view->lines()[0]))->toBe(['ordered']);
});
