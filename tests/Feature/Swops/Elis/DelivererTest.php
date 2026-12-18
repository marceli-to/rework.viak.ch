<?php

declare(strict_types=1);

use App\Models\LicenceOrder;
use App\Models\User;
use App\Swops\Elis\DeliverElisJob;
use App\Swops\Elis\Deliverer;
use App\Swops\Elis\ElisClient;
use App\Swops\Elis\ElisDeliveryNotice;
use App\Swops\Elis\ElisError;
use App\Swops\Elis\ElisLowStock;
use App\Swops\Elis\FakeElisClient;
use App\Swops\Elis\Result;
use App\Swops\Models\SwopsAction;
use App\Swops\Models\SwopsHistory;
use App\Swops\Models\SwopsOrder;
use App\Swops\Models\SwopsOutcome;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Swops\Support\Fixtures;

// `deliver_elis`: the one operation that hands licences out of the eLIS warehouse.

beforeEach(function () {
	Mail::fake();
	Fixtures::manage();
	config(['swops.elis.key' => 'test-key']);
	$this->fake = new FakeElisClient;
	app()->instance(ElisClient::class, $this->fake);
	$this->admin = User::factory()->admin()->create(['first_name' => 'Petra', 'last_name' => 'Team']);
	$this->deliver = fn (string $number = '91001', ?User $by = null): Result => app(Deliverer::class)->deliver($number, $by, Fixtures::at(0, 10));
});

$state = fn (LicenceOrder $order): ?SwopsOrder => SwopsOrder::where('licence_order_id', $order->id)->first();

it('delivers a paid order when a person presses the button', function () use ($state) {
	$order = Fixtures::rhinoOrder();
	$order->update(['delivery_email' => 'lizenz@example.test']);

	$result = ($this->deliver)('91001', $this->admin);

	expect($result->delivered)->toBeTrue()->and($result->reason)->toBeNull()->and($result->elisOrderId)->toBe('1');
	expect($this->fake->calls)->toHaveCount(1)
		->and($this->fake->calls[0]['quantities'])->toBe(['R90U' => 2])
		->and($this->fake->calls[0]['invoiceNumber'])->toBe('R91001')    // the invoice number, as the team types it
		->and($this->fake->calls[0]['customer']['email'])->toBe('lizenz@example.test')
		->and($this->fake->calls[0]['customer']['preferredLanguageId'])->toBe('de');

	$item = $order->items[0]->refresh();
	expect($item->dispatched_at?->format('Y-m-d H:i'))->toBe('2026-11-16 11:00')    // 10:00 UTC in app time
		->and($item->dispatched_by)->toBe($this->admin->id);
	$s = $state($order);
	expect($s->elis_order_id)->toBe('1')->and($s->elis_delivered_at)->not->toBeNull()
		->and($s->elis_delivered_by)->toBe($this->admin->id)->and($s->elis_mail_at)->not->toBeNull();

	Mail::assertQueued(ElisDeliveryNotice::class, fn (ElisDeliveryNotice $m) => $m->hasTo('lizenz@example.test'));
	$outcome = SwopsOutcome::sole();
	expect($outcome->rule)->toBe(6)->and($outcome->kind)->toBe('act')->and($outcome->mode)->toBe('approve')
		->and($outcome->event_type)->toBe('elis_deliver')->and($outcome->order_number)->toBe('091001')->and($outcome->item_uuids)->toBe(['u-r90u']);
	$action = SwopsAction::where('kind', 'elis_delivery')->sole();
	expect($action->mode)->toBe('approve')->and($action->key)->toBe('091001')
		->and($action->data['quantities'])->toBe(['R90U' => 2])->and($action->data['elis_order_id'])->toBe('1')->and($action->data['tool'])->toBe('deliver_elis')
		->and($action->data['elis_number'])->toBe('R91001');
	$mail = SwopsAction::where('kind', 'elis_mail')->sole();
	expect($mail->to)->toBe(['lizenz@example.test'])
		->and($mail->body)->toStartWith('Deine Rhino-Lizenz – Bestellung 091001')->toContain('Lizenzen an lizenz@example.test');    // for «Mail ansehen»
	expect(SwopsHistory::where('kind', 'deliver_elis')->sole()->actor)->toBe('Petra Team');
});

it('delivers nothing on its own while a person has to approve', function () {
	$order = Fixtures::rhinoOrder();

	$result = ($this->deliver)();

	expect($result->delivered)->toBeFalse()->and($result->reason)->toBe('elis_needs_approval')
		->and($this->fake->calls)->toBe([])->and($order->items[0]->refresh()->dispatched_at)->toBeNull();
	Mail::assertNothingQueued();
});

it('delivers on its own in the mode alone, with nobody named', function () use ($state) {
	config(['swops.mode' => 'live']);    // Software Ops live: eLIS on its own
	$order = Fixtures::rhinoOrder();

	$result = ($this->deliver)();

	expect($result->delivered)->toBeTrue()->and($this->fake->calls)->toHaveCount(1)
		->and($order->items[0]->refresh()->dispatched_by)->toBeNull()->and($state($order)->elis_delivered_by)->toBeNull()
		->and(SwopsOutcome::sole()->mode)->toBe('alone')->and(SwopsHistory::where('kind', 'deliver_elis')->sole()->actor)->toBe('rule:6');
});

it('leaves what asks for a person to the button, also in the mode alone', function (array $line, string $payment, string $reason) {
	config(['swops.mode' => 'live']);    // Software Ops live: eLIS on its own
	Fixtures::rhinoOrder('91001', [$line], $payment);

	$result = ($this->deliver)();

	expect($result->delivered)->toBeFalse()->and($result->reason)->toBe($reason)->and($this->fake->calls)->toBe([]);
	expect(($this->deliver)('91001', $this->admin)->delivered)->toBe($reason !== 'elis_stock_short');
})->with([
	'eleven licences' => [['u-r90u', 'RHN-1013', null, 11], 'paid', 'elis_above_quantity'],
	'EDU' => [Fixtures::RHINO_EDU, 'paid', 'elis_edu'],
	'unpaid' => [Fixtures::RHINO_UPGRADE, 'open', 'elis_unpaid'],
]);

it('does nothing while the eLIS path is off', function () {
	config(['swops.elis.key' => null]);    // no key: the eLIS path is off
	Fixtures::rhinoOrder();

	$result = ($this->deliver)('91001', $this->admin);

	expect($result->delivered)->toBeFalse()->and($result->reason)->toBe('elis_off')->and($this->fake->calls)->toBe([])->and(SwopsOutcome::count())->toBe(0);
});

it('refuses what the plan blocks, and says why', function () {
	$order = Fixtures::rhinoOrder('91001', [Fixtures::RHINO_UPGRADE, Fixtures::RHINO_LAB]);

	$result = ($this->deliver)('91001', $this->admin);

	expect($result->delivered)->toBeFalse()->and($result->reason)->toBe('elis_unmapped')->and($result->detail)->toBe('RHN-1093')
		->and($this->fake->calls)->toBe([])->and($order->items[0]->refresh()->dispatched_at)->toBeNull();
	$outcome = SwopsOutcome::sole();
	expect($outcome->kind)->toBe('hand_on')->and($outcome->reason)->toBe('elis_unmapped')->and($outcome->route)->toBe('person');
});

it('refuses an order Software Ops does not manage', function () {
	config(['swops.managed_since' => '2030-01-01']);
	Fixtures::rhinoOrder();

	expect(($this->deliver)('91001', $this->admin)->reason)->toBe('order_not_managed')
		->and(($this->deliver)('99999', $this->admin)->reason)->toBe('order_not_found')
		->and($this->fake->calls)->toBe([]);
});

it('delivers nothing when the stock is short of one product', function () use ($state) {
	$this->fake->stock['R90'] = 0;
	$order = Fixtures::rhinoOrder('91001', [Fixtures::RHINO_UPGRADE, Fixtures::RHINO_FULL]);

	$result = ($this->deliver)('91001', $this->admin);

	expect($result->reason)->toBe('elis_stock_short')->and($result->detail)->toBe('R90 (0)')->and($this->fake->calls)->toBe([])
		->and($order->items[0]->refresh()->dispatched_at)->toBeNull()->and($state($order)->elis_attempted_at)->toBeNull();
});

it('delivers nothing when eLIS does not answer the checks', function () {
	Fixtures::rhinoOrder();
	$this->fake->failNext = 'unreachable';

	expect(($this->deliver)('91001', $this->admin)->reason)->toBe('elis_unreachable')->and($this->fake->calls)->toBe([]);
});

// Review focus 1: a call whose answer was lost.
it('finishes a delivery whose answer was lost, without delivering twice', function () use ($state) {
	$order = Fixtures::rhinoOrder();
	$this->fake->loseAnswer = true;

	$first = ($this->deliver)('91001', $this->admin);

	expect($first->delivered)->toBeFalse()->and($first->reason)->toBe('elis_unconfirmed')
		->and($order->items[0]->refresh()->dispatched_at)->toBeNull()->and($state($order)->elis_attempted_at)->not->toBeNull();
	Mail::assertNothingQueued();

	$second = ($this->deliver)('91001', $this->admin);

	expect($second->delivered)->toBeTrue()->and($this->fake->orders)->toHaveCount(1)->and($this->fake->calls)->toHaveCount(1)
		->and($order->items[0]->refresh()->dispatched_at)->not->toBeNull()
		->and($state($order)->elis_order_id)->toBeNull()->and($state($order)->elis_delivered_at)->not->toBeNull();
	Mail::assertQueued(ElisDeliveryNotice::class, 1);
});

// Review focus 2: a person delivered it in the eLIS app.
it('delivers nothing when eLIS already knows the invoice number from someone else', function () {
	$order = Fixtures::rhinoOrder();
	$this->fake->orders['R91001'] = ['R90U' => 2];

	$result = ($this->deliver)('91001', $this->admin);

	expect($result->delivered)->toBeFalse()->and($result->reason)->toBe('elis_already_delivered')
		->and($this->fake->calls)->toBe([])->and($order->items[0]->refresh()->dispatched_at)->toBeNull();
	Mail::assertNothingQueued();
});

it('hands a delivery of its own that does not match the order to a person', function () {
	$order = Fixtures::rhinoOrder();
	$this->fake->loseAnswer = true;
	($this->deliver)('91001', $this->admin);
	$this->fake->orders['R91001'] = ['R90U' => 1];

	$result = ($this->deliver)('91001', $this->admin);

	expect($result->reason)->toBe('elis_mismatch')->and($order->items[0]->refresh()->dispatched_at)->toBeNull();
});

it('reads back a duplicate that eLIS refuses on the call itself', function () {
	$order = Fixtures::rhinoOrder();
	// between the lookup and the call another run delivered the same order
	$fake = new class extends FakeElisClientDouble {};
	$fake->inner = $this->fake;
	app()->instance(ElisClient::class, $fake);

	$result = ($this->deliver)('91001', $this->admin);

	expect($result->delivered)->toBeTrue()->and($this->fake->orders)->toHaveCount(1)->and($order->items[0]->refresh()->dispatched_at)->not->toBeNull();
});

it('hands a definite refusal of eLIS to a person and forgets the attempt', function () use ($state) {
	$order = Fixtures::rhinoOrder();
	$fake = new class extends FakeElisClientDouble {};
	$fake->inner = $this->fake;
	$fake->refuse = 'error_security_invalid_api_key';
	app()->instance(ElisClient::class, $fake);

	$result = ($this->deliver)('91001', $this->admin);

	expect($result->reason)->toBe('elis_refused')->and($result->detail)->toBe('error_security_invalid_api_key')
		->and($state($order)->elis_attempted_at)->toBeNull()->and($order->items[0]->refresh()->dispatched_at)->toBeNull();
});

// Review focus 4: two presses.
it('lets only one run work on an order at a time', function () {
	Fixtures::rhinoOrder();
	$lock = Cache::lock('swops:elis:091001', 120);
	$lock->get();

	$result = ($this->deliver)('91001', $this->admin);
	$lock->release();

	expect($result->delivered)->toBeFalse()->and($result->reason)->toBe('elis_busy')->and($this->fake->calls)->toBe([]);
});

it('delivers once however often the button is pressed', function () {
	Fixtures::rhinoOrder();

	($this->deliver)('91001', $this->admin);
	$again = ($this->deliver)('91001', $this->admin);

	expect($again->delivered)->toBeTrue()->and($this->fake->calls)->toHaveCount(1)
		->and(SwopsAction::where('kind', 'elis_delivery')->count())->toBe(1);
	Mail::assertQueued(ElisDeliveryNotice::class, 1);
});

// Review focus 5: a mixed order.
it('delivers and ticks only the eLIS lines of a mixed order', function () {
	$order = Fixtures::rhinoOrder('91001', [Fixtures::RHINO_UPGRADE, Fixtures::MXO]);

	($this->deliver)('91001', $this->admin);

	expect($order->items[0]->refresh()->dispatched_at)->not->toBeNull()->and($order->items[1]->refresh()->dispatched_at)->toBeNull()
		->and($this->fake->calls[0]['quantities'])->toBe(['R90U' => 2]);
});

it('sends our mail again when it did not go out with the delivery', function () use ($state) {
	$order = Fixtures::rhinoOrder();
	($this->deliver)('91001', $this->admin);
	$state($order)->update(['elis_mail_at' => null]);

	$result = ($this->deliver)('91001', $this->admin);

	expect($result->delivered)->toBeTrue()->and($state($order)->elis_mail_at)->not->toBeNull()->and($this->fake->calls)->toHaveCount(1);
	Mail::assertQueued(ElisDeliveryNotice::class, 2);
});

it('keeps the delivery when our mail fails', function () use ($state) {
	$order = Fixtures::rhinoOrder();
	Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));

	$result = ($this->deliver)('91001', $this->admin);

	expect($result->delivered)->toBeTrue()->and($order->items[0]->refresh()->dispatched_at)->not->toBeNull()->and($state($order)->elis_mail_at)->toBeNull();
});

it('takes the delivery off the known stock and warns when it runs low', function () {
	config(['swops.elis.low_stock' => ['R90U' => 28], 'swops.elis.alert_to' => 'lager@example.test']);
	Fixtures::rhinoOrder();

	($this->deliver)('91001', $this->admin);

	expect(DB::table('swops_elis_stock')->where('product_id', 'R90U')->value('valid'))->toBe(28);
	Mail::assertQueued(ElisLowStock::class, 1);
});

it('stores no licence key anywhere', function () {
	Fixtures::rhinoOrder();

	($this->deliver)('91001', $this->admin);

	foreach (['swops_actions', 'swops_history', 'swops_outcomes', 'swops_orders'] as $table) {
		expect(json_encode(DB::table($table)->get()))->not->toContain('licenseKey')->not->toContain('serialNumber');
	}
});

/** A client that lets another run win between the lookup and the call, or refuses the call outright. */
abstract class FakeElisClientDouble implements ElisClient
{
	public FakeElisClient $inner;

	public ?string $refuse = null;

	public function inventory(): array
	{
		return $this->inner->inventory();
	}

	public function deliveredUnder(string $invoiceNumber): array
	{
		return $this->inner->deliveredUnder($invoiceNumber);
	}

	public function deliver(array $quantities, array $customer, string $invoiceNumber): string
	{
		if ($this->refuse !== null) {
			throw new ElisError($this->refuse);
		}
		$this->inner->deliver($quantities, $customer, $invoiceNumber);    // the other run

		return $this->inner->deliver($quantities, $customer, $invoiceNumber);    // ours: refused as a duplicate
	}
}

// --- after the review ----------------------------------------------------------

it('does not call eLIS again right after a call without an answer, while eLIS shows nothing yet', function () {
	Fixtures::rhinoOrder();
	$fake = new class extends FakeElisClientDouble {};
	$fake->inner = $this->fake;
	$fake->refuse = 'unreachable';    // no answer, and eLIS shows nothing (yet)
	app()->instance(ElisClient::class, $fake);
	$deliverer = app(Deliverer::class);

	expect($deliverer->deliver('91001', $this->admin, Fixtures::at(0, 10))->reason)->toBe('elis_unconfirmed');
	$fake->refuse = null;
	$soon = $deliverer->deliver('91001', $this->admin, Fixtures::at(0, 10, 2));

	expect($soon->delivered)->toBeFalse()->and($soon->reason)->toBe('elis_unconfirmed')->and($this->fake->calls)->toBe([]);

	$later = $deliverer->deliver('91001', $this->admin, Fixtures::at(0, 10, 6));

	expect($later->delivered)->toBeTrue()->and($this->fake->calls)->toHaveCount(1);
});

it('still sends our mail when the low-stock warning cannot be sent', function () use ($state) {
	config(['swops.elis.low_stock' => ['R90U' => 30], 'swops.elis.alert_to' => 'lager@example.test']);
	$order = Fixtures::rhinoOrder();
	Mail::shouldReceive('to')->with('lager@example.test')->andThrow(new RuntimeException('smtp down'));
	Mail::shouldReceive('to')->with('kunde@example.test')->once()->andReturn(Mockery::mock(['send' => null]));

	$result = ($this->deliver)('91001', $this->admin);

	expect($result->delivered)->toBeTrue()->and($state($order)->elis_mail_at)->not->toBeNull();
});

it('leaves a trace when the queued delivery dies', function () use ($state) {
	config(['swops.mode' => 'live']);    // Software Ops live: eLIS on its own
	$order = Fixtures::rhinoOrder();
	$state = fn () => SwopsOrder::where('licence_order_id', $order->id)->first();

	(new DeliverElisJob('091001'))->failed(new RuntimeException('worker killed'));

	$row = SwopsOutcome::sole();
	expect($row->kind)->toBe('hand_on')->and($row->reason)->toBe('elis_unconfirmed')->and($row->rule)->toBe(6)
		->and(SwopsHistory::where('kind', 'deliver_elis')->count())->toBe(1)
		->and((new DeliverElisJob('091001'))->timeout)->toBe(80);
});
