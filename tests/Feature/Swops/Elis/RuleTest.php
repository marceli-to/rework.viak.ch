<?php

declare(strict_types=1);

use App\Models\LicenceOrder;
use App\Models\User;
use App\Swops\Elis\DeliverElisJob;
use App\Swops\Elis\Deliverer;
use App\Swops\Elis\ElisClient;
use App\Swops\Elis\FakeElisClient;
use App\Swops\Intake\Inbox;
use App\Swops\Intake\Processor;
use App\Swops\Models\SwopsAction;
use App\Swops\Models\SwopsEvent;
use App\Swops\Models\SwopsHistory;
use App\Swops\Models\SwopsOutcome;
use App\Swops\Review\Decisions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Swops\Support\Fixtures;

// Rule 6: what Software Ops does with the eLIS lines of an order when its payment arrives.

beforeEach(function () {
	Mail::fake();
	Queue::fake();
	Fixtures::manage();
	config(['swops.elis.key' => 'test-key']);
	$this->fake = new FakeElisClient;
	app()->instance(ElisClient::class, $this->fake);
	$this->pay = function (string $number = '91001'): void {
		app(Inbox::class)->record("pay:0{$number}", 'paid', Fixtures::at(0), ['order_number' => "0{$number}"]);
		Fixtures::fetched();
		app(Processor::class)->run();
		expect(SwopsEvent::whereNotNull('failed_at')->count())->toBe(0);
	};
	$this->rule6 = fn () => SwopsOutcome::where('rule', 6)->get();
});

it('records a proposal on payment and delivers nothing while a person approves', function () {
	$order = Fixtures::rhinoOrder();

	($this->pay)();

	$row = ($this->rule6)()->sole();
	expect($row->kind)->toBe('propose')->and($row->reason)->toBeNull()->and($row->detail)->toBe('2× R90U')
		->and($row->mode)->toBe('approve')->and($row->event_type)->toBe('paid')->and($row->event_id)->toBe('pay:091001')
		->and($row->item_uuids)->toBe(['u-r90u'])->and($row->route)->toBeNull();
	$proposal = SwopsAction::where('kind', 'elis_proposal')->sole();
	expect($proposal->key)->toBe('091001')->and($proposal->mode)->toBe('approve')
		->and($proposal->data['quantities'])->toBe(['R90U' => 2])->and($proposal->data['needs_person'])->toBe([]);
	expect(SwopsHistory::where('actor', 'rule:6')->sole()->text)->toBe('propose: 2× R90U');
	expect($this->fake->calls)->toBe([])->and($order->items[0]->refresh()->dispatched_at)->toBeNull();
	Queue::assertNothingPushed();
});

it('queues the delivery in the mode alone', function () {
	config(['swops.mode' => 'live']);    // Software Ops live: eLIS on its own
	Fixtures::rhinoOrder();

	($this->pay)();

	expect(($this->rule6)()->sole()->kind)->toBe('propose');
	Queue::assertPushed(DeliverElisJob::class, fn (DeliverElisJob $job) => $job->number === '091001');
	expect($this->fake->calls)->toBe([]);    // the job delivers, after the event's transaction
});

it('delivers when the queued job runs', function () {
	config(['swops.mode' => 'live']);    // Software Ops live: eLIS on its own
	$order = Fixtures::rhinoOrder();

	(new DeliverElisJob('091001'))->handle(app(Deliverer::class));

	expect($this->fake->calls)->toHaveCount(1)->and($order->items[0]->refresh()->dispatched_at)->not->toBeNull();
});

it('waits for a person in the mode alone when the order asks for one', function (array $line, string $why) {
	config(['swops.mode' => 'live']);    // Software Ops live: eLIS on its own
	Fixtures::rhinoOrder('91001', [$line]);

	($this->pay)();

	$row = ($this->rule6)()->sole();
	expect($row->kind)->toBe('propose')->and($row->detail)->toContain($why);
	expect(SwopsAction::where('kind', 'elis_proposal')->sole()->data['needs_person'])->toBe([$why]);
	Queue::assertNothingPushed();
})->with([
	'eleven licences' => [['u-r90u', 'RHN-1013', null, 11], 'elis_above_quantity'],
	'EDU' => [Fixtures::RHINO_EDU, 'elis_edu'],
]);

it('hands an order it cannot deliver to a person', function () {
	Fixtures::rhinoOrder('91001', [Fixtures::RHINO_LAB]);

	($this->pay)();

	$row = ($this->rule6)()->sole();
	expect($row->kind)->toBe('hand_on')->and($row->reason)->toBe('elis_unmapped')->and($row->route)->toBe('person')->and($row->detail)->toBe('RHN-1093');
	expect(SwopsAction::where('kind', 'elis_proposal')->count())->toBe(0);
});

it('has nothing to say about an order without eLIS lines', function () {
	Fixtures::order('91001', [Fixtures::MXO], 'paid');

	($this->pay)();

	expect(($this->rule6)())->toHaveCount(0)->and(SwopsOutcome::where('rule', 1)->count())->toBe(1);
});

it('is done when a person already delivered the eLIS lines', function () {
	$order = Fixtures::rhinoOrder();
	$order->items[0]->forceFill(['dispatched_at' => now()])->save();

	($this->pay)();

	expect(($this->rule6)()->sole()->kind)->toBe('done');
});

it('leaves everything as it was while the eLIS path is off', function () {
	config(['swops.elis.key' => null]);    // no key: the eLIS path is off
	Fixtures::rhinoOrder();

	($this->pay)();

	expect(($this->rule6)())->toHaveCount(0);
	expect(SwopsOutcome::where('kind', 'follow_up')->sole()->reason)->toBe('other_supply_path');
});

it('no longer hands its own lines on as another supply path', function () {
	Fixtures::rhinoOrder();

	($this->pay)();

	expect(SwopsOutcome::where('reason', 'other_supply_path')->count())->toBe(0);
});

it('still hands on the lines of the paths a person runs', function () {
	Fixtures::product('Epic Games', 'TWM-1', null);
	Fixtures::rhinoOrder('91001', [Fixtures::RHINO_UPGRADE, ['u-twm', 'TWM-1', null, 1]]);

	($this->pay)();

	expect(SwopsOutcome::where('kind', 'follow_up')->sole()->reason)->toBe('other_supply_path');
	$entries = array_filter((new Decisions)->forOrder(LicenceOrder::first()), fn ($e) => $e->reason === 'other_supply_path');
	expect(array_values(array_map(fn ($e) => $e->itemUuid, $entries)))->toBe(['u-twm']);
});

it('orders the ComLine line of a mixed order as before', function () {
	Fixtures::rhinoOrder('91001', [Fixtures::RHINO_UPGRADE, Fixtures::MXO]);

	($this->pay)();

	expect(SwopsOutcome::where('rule', 1)->where('kind', 'act')->count())->toBe(1)
		->and(SwopsAction::where('kind', 'supplier')->count())->toBe(1)
		->and(($this->rule6)()->sole()->item_uuids)->toBe(['u-r90u']);
});

it('shows the proposal and the delivery as decisions on the approval step', function () {
	$order = Fixtures::rhinoOrder();
	($this->pay)();
	app(Deliverer::class)->deliver('91001', User::factory()->admin()->create(), Fixtures::at(0, 10));

	$entries = (new Decisions)->forOrder($order);
	$kinds = array_map(fn ($e) => [$e->kind, $e->action['kind'] ?? null, $e->step, $e->effective], array_values(array_filter($entries, fn ($e) => $e->rule === 6)));

	expect($kinds)->toBe([
		['propose', 'elis_proposal', 'approval', true],
		['act', 'elis_delivery', 'approval', true],
		['act', 'elis_mail', 'delivered', true],
	]);
});
