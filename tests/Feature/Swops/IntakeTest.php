<?php

declare(strict_types=1);

use App\Enums\InvoiceStatus;
use App\Events\LicenceOrderPlaced;
use App\Swops\Intake\EventFailed;
use App\Swops\Intake\Inbox;
use App\Swops\Intake\MailIntake;
use App\Swops\Intake\Processor;
use App\Swops\Models\SwopsAction;
use App\Swops\Models\SwopsEvent;
use App\Swops\Models\SwopsLine;
use App\Swops\Models\SwopsMail;
use App\Swops\Models\SwopsOrder;
use App\Swops\Models\SwopsOutcome;
use App\Swops\Orders\Orders;
use App\Swops\Tools\Session;
use App\Swops\Tools\ToolDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Swops\Support\Fixtures;

// The intake (observers, listener, mail intake), the inbox and the processor, with the schedule.
// Includes the intent of `test_duplicate_events` in flow/tests/test_engine.py: the inbox drops a
// repeated event, so it reaches the engine once.

$process = function (): int {
	Fixtures::fetched();

	return app(Processor::class)->run();
};
$eventIds = fn (): array => SwopsEvent::orderBy('id')->pluck('event_id')->all();
$row = fn (SwopsOutcome $o): array => [$o->event_type, $o->rule, $o->kind, $o->reason, $o->order_number, $o->event_id];
$swopsEvents = function (): array {
	app()->forgetInstance(Schedule::class);

	return collect(app(Schedule::class)->events())
		->filter(fn (Event $e) => str_contains((string) $e->command, 'swops:'))
		->mapWithKeys(fn (Event $e) => [(string) preg_replace('/^.*\s/', '', (string) $e->command) => [$e->expression, $e->withoutOverlapping, $e->runInBackground]])
		->all();
};

beforeEach(function () {
	Fixtures::manage();
});

it('turns a paid invoice into a rule 1 outcome', function () use ($process, $eventIds, $row) {
	$order = Fixtures::order();

	// as the app pays an invoice (RecordCardPayment): in a transaction, the event only after the commit
	DB::transaction(function () use ($order, $eventIds) {
		$order->invoice->status = InvoiceStatus::Paid;
		$order->invoice->save();
		expect($eventIds())->toBe([]);
	});
	$event = SwopsEvent::sole();
	expect($event->only(['event_id', 'type', 'priority', 'payload']))
		->toBe(['event_id' => 'pay:091001', 'type' => 'paid', 'priority' => 0, 'payload' => ['order_number' => '091001']]);

	expect($process())->toBe(1);
	expect(SwopsOutcome::all()->map($row)->all())->toBe([['paid', 1, 'act', null, '091001', 'pay:091001']])
		->and(SwopsAction::pluck('kind')->all())->toBe(['supplier'])
		->and($event->refresh()->processed_at)->not->toBeNull()
		->and($event->failed_at)->toBeNull();
});

it('records the payment once', function () use ($process, $eventIds) {
	$order = Fixtures::order();
	foreach ([InvoiceStatus::Paid, InvoiceStatus::Open, InvoiceStatus::Paid] as $status) {
		$order->invoice->status = $status;
		$order->invoice->save();
	}

	expect($eventIds())->toBe(['pay:091001'])
		->and(app(Inbox::class)->record('pay:091001', 'paid', Fixtures::at(1), ['order_number' => '091001']))->toBeFalse()
		->and($eventIds())->toBe(['pay:091001'])
		->and($process())->toBe(1)
		->and(SwopsOutcome::count())->toBe(1)
		->and($process())->toBe(0)
		->and(SwopsOutcome::count())->toBe(1);
});

it('pays a free order when placed', function () use ($process, $eventIds, $row) {
	Mail::fake();
	$free = Fixtures::order();
	$free->update(['invoice_id' => null, 'total' => '0.00']);
	expect($free->refresh()->payment())->toBe('free');
	$priced = Fixtures::order('91002', [['u-2', 'MXO-1', 'MXO-Y', 1]]);

	LicenceOrderPlaced::dispatch($free);
	LicenceOrderPlaced::dispatch($priced);    // an open invoice: paid later, by the invoice

	expect($eventIds())->toBe(['pay:091001'])
		->and($process())->toBe(1)
		->and(SwopsOutcome::all()->map($row)->all())->toBe([['paid', 1, 'act', null, '091001', 'pay:091001']]);
});

it('records a Versendet tick as a person delivery', function () use ($process) {
	$order = Fixtures::order();
	$item = $order->items->first();
	$tick = now()->getTimestamp();
	$item->forceFill(['dispatched_at' => now()])->save();    // the app's tick (LicenceOrderController::dispatch)

	$event = SwopsEvent::sole();
	expect($event->only(['event_id', 'type', 'priority']))
		->toBe(['event_id' => "person_delivered:091001:u-mxo:{$tick}", 'type' => 'person_delivered', 'priority' => 1])
		->and($event->payload)->toEqual(['order_number' => '091001', 'item_uuid' => 'u-mxo']);    // MySQL orders JSON keys

	expect($process())->toBe(1);
	$outcome = SwopsOutcome::sole();
	expect([$outcome->event_type, $outcome->rule, $outcome->kind, $outcome->order_number, $outcome->item_uuids])
		->toBe(['person_delivered', null, 'act', '091001', ['u-mxo']])
		->and(SwopsLine::where('licence_order_item_id', $item->id)->value('delivered_at'))->not->toBeNull();
});

it('reopens the line when the Versendet tick is taken off, and closes it when it is set again', function () use ($process, $eventIds) {
	$order = Fixtures::order();
	$item = $order->items->first();
	$delivered = fn () => SwopsLine::where('licence_order_item_id', $item->id)->value('delivered_at');
	$item->forceFill(['dispatched_at' => now()])->save();
	$process();

	$this->travel(1)->minutes();
	$off = now()->getTimestamp();
	$item->forceFill(['dispatched_at' => null])->save();    // taken off by mistake
	expect($process())->toBe(1)
		->and($delivered())->toBeNull()
		->and(Orders::readOnly()->find('91001')->line('u-mxo')->dispatchedAt())->toBeNull();

	$this->travel(1)->minutes();
	$on = now()->getTimestamp();
	$item->forceFill(['dispatched_at' => now()])->save();    // and set again
	expect($process())->toBe(1)
		->and($delivered())->not->toBeNull()
		->and(array_slice($eventIds(), 1))->toBe(["person_undelivered:091001:u-mxo:{$off}", "person_delivered:091001:u-mxo:{$on}"]);
});

it('records nothing for a Versendet tick on a line ComLine does not supply', function () use ($eventIds) {
	Fixtures::product('McNeel', 'RHI-1', null);
	$order = Fixtures::order(lines: [['u-rhi', 'RHI-1', null, 1], ['u-free', null, null, 1], Fixtures::MXO]);

	foreach (['u-rhi', 'u-free'] as $uuid) {    // an eLIS line and a free line
		$order->items->firstWhere('uuid', $uuid)->forceFill(['dispatched_at' => now()])->save();
	}

	expect($eventIds())->toBe([]);
});

it("derives person_ordered from VIAK's order mail to ComLine", function () use ($eventIds) {
	Fixtures::order();
	$intake = app(MailIntake::class);

	$mail = $intake->store(Fixtures::viakMail('v1', 'Bestellung 91001'));

	expect($mail)->toBeInstanceOf(SwopsMail::class)->and($eventIds())->toBe(['person_ordered:091001']);
	$event = SwopsEvent::sole();
	expect($event->only(['type', 'priority', 'payload']))->toBe(['type' => 'person_ordered', 'priority' => 1, 'payload' => ['order_number' => '091001']])
		->and($event->occurred_at->getTimestamp())->toBe(Fixtures::at(0, 8)->getTimestamp());

	// only the first order mail is the ordering (real_orderings): one stored earlier, here without
	// the intake as before the replay's start, leaves a later one without an event
	Fixtures::order('91002', [['u-2', 'MXO-1', 'MXO-Y', 1]]);
	SwopsMail::fromMailArray(Fixtures::viakMail('v2', 'Bestellung 91002', when: Fixtures::at(0, 7)));
	$intake->store(Fixtures::viakMail('v3', 'AW: Bestellung 091002', when: Fixtures::at(0, 9)));
	// not to ComLine, and an order the app does not have
	$intake->store(Fixtures::viakMail('v4', 'Bestellung 91001', to: 'kunde@example.test'));
	$intake->store(Fixtures::viakMail('v5', 'Bestellung 99999'));

	expect($eventIds())->toBe(['person_ordered:091001']);
});

it('records a ComLine mail for the engine, once', function () use ($process, $eventIds) {
	$intake = app(MailIntake::class);

	$mail = $intake->store(Fixtures::confirmation('c1'));
	$intake->store(Fixtures::confirmation('c1'));

	$event = SwopsEvent::sole();
	expect($eventIds())->toBe(['c1'])
		->and($event->only(['type', 'priority', 'payload']))->toBe(['type' => 'mail', 'priority' => 2, 'payload' => ['swops_mail_id' => $mail->id]])
		->and($event->occurred_at->getTimestamp())->toBe(CarbonImmutable::parse('2026-11-16T10:00:00+00:00')->getTimestamp())
		->and($process())->toBe(1)
		->and(SwopsOutcome::sole()->event_type)->toBe('mail');
});

it('stores a batch of mails oldest first', function () {
	app(MailIntake::class)->storeMany([
		Fixtures::confirmation('c1'),                                        // 10:00
		Fixtures::viakMail('v1', 'Bestellung 91001', when: Fixtures::at(0, 9)),
		Fixtures::viakMail('v0', 'Frage', when: Fixtures::at(0, 8)),
	]);

	expect(SwopsMail::orderBy('id')->pluck('gmail_id')->all())->toBe(['v0', 'v1', 'c1']);
});

it('isolates a failing mail in a batch', function () {
	Exceptions::fake();
	$broken = [...Fixtures::viakMail('bad', 'Frage', when: Fixtures::at(0, 8)), 'date' => 'not a date'];

	app(MailIntake::class)->storeMany([
		$broken,
		Fixtures::confirmation('c1'),    // 10:00
		Fixtures::viakMail('v1', 'Frage', when: Fixtures::at(0, 9)),
	]);

	expect(SwopsMail::orderBy('id')->pluck('gmail_id')->all())->toBe(['v1', 'c1'])    // the others are stored, oldest first
		->and(SwopsMail::where('gmail_id', 'bad')->exists())->toBeFalse();
	Exceptions::assertReportedCount(1);
});

it('ignores orders outside the scope', function () use ($eventIds) {
	Mail::fake();
	config(['swops.managed_since' => null]);
	$order = Fixtures::order();
	Fixtures::paid($order);
	$order->items->first()->forceFill(['dispatched_at' => now()])->save();
	app(MailIntake::class)->store(Fixtures::viakMail('v1', 'Bestellung 91001'));
	expect($eventIds())->toBe([]);

	// a Shopware import is never managed, whatever the cutoff
	config(['swops.managed_since' => '2000-01-01']);
	$import = Fixtures::order('91002', [['u-2', 'MXO-1', 'MXO-Y', 1]]);
	$import->forceFill(['shop_order_id' => str_repeat('a', 32), 'total' => '0.00'])->save();
	Fixtures::paid($import);
	$import->items->first()->forceFill(['dispatched_at' => now()])->save();
	LicenceOrderPlaced::dispatch($import->refresh());

	expect($eventIds())->toBe([]);
});

it('records no events for mails dated before the managed scope', function () use ($eventIds) {
	Fixtures::order();    // created 01.11.2026 10:15 UTC
	config(['swops.managed_since' => '2026-11-01 11:15:00']);    // app time (Zurich), i.e. the order's creation: it is managed
	$intake = app(MailIntake::class);

	// one minute before the cutoff: stored as context, no `mail` and no `person_ordered` event
	$intake->store([...Fixtures::confirmation('c1'), 'date' => '2026-11-01T10:14:00+00:00']);
	$intake->store(Fixtures::viakMail('v1', 'Bestellung 91001', when: CarbonImmutable::parse('2026-11-01T10:14:30+00:00')));
	expect(SwopsMail::orderBy('id')->pluck('gmail_id')->all())->toBe(['c1', 'v1'])
		->and($eventIds())->toBe([]);

	// the same mails at or after the cutoff record their events
	$intake->store([...Fixtures::confirmation('c2'), 'date' => '2026-11-01T10:15:00+00:00']);
	$intake->store(Fixtures::viakMail('v2', 'Bestellung 91001'));    // 16.11.2026
	expect($eventIds())->toBe(['c2', 'person_ordered:091001']);

	// with no cutoff nothing is managed: a ComLine mail is stored without an event
	config(['swops.managed_since' => null]);
	$intake->store(Fixtures::confirmation('c3'));
	expect(SwopsMail::where('gmail_id', 'c3')->exists())->toBeTrue()
		->and($eventIds())->toBe(['c2', 'person_ordered:091001']);
});

it("never fails the app's save when the inbox throws", function () {
	Exceptions::fake();
	Mail::fake();
	app()->instance(Inbox::class, new class extends Inbox
	{
		public function record(string $eventId, string $type, CarbonImmutable $at, array $payload = []): bool
		{
			throw new RuntimeException('inbox down');
		}
	});
	$order = Fixtures::order();
	$item = $order->items->first();

	$order->invoice->status = InvoiceStatus::Paid;
	$saved = DB::transaction(fn () => $order->invoice->save());
	$item->forceFill(['dispatched_at' => now()])->save();
	$order->update(['invoice_id' => null]);
	LicenceOrderPlaced::dispatch($order->refresh());

	expect($saved)->toBeTrue()
		->and(DB::table('invoices')->where('number', 'R91001')->value('status'))->toBe('PAID')
		->and($item->fresh()->dispatched_at)->not->toBeNull()
		->and(SwopsEvent::count())->toBe(0);
	Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'inbox down');
});

it('keeps going after a failing event', function () use ($process) {
	// the engine throws for order 091001 after it has set paid_at (a tool fails unexpectedly)
	app()->instance(ToolDispatcher::class, new class extends ToolDispatcher
	{
		public function dispatch(Session $s, string $name, array $args): array
		{
			if (($args['order_number'] ?? null) === '091001') {
				throw new RuntimeException('tool failed');
			}

			return parent::dispatch($s, $name, $args);
		}
	});
	$first = Fixtures::order();
	$second = Fixtures::order('91002', [['u-2', 'MXO-1', 'MXO-Y', 1]]);
	$this->travelTo(Fixtures::at(0));
	Fixtures::paid($first);
	$this->travelTo(Fixtures::at(0, 10));
	Fixtures::paid($second);
	// and a person event for an order the app does not have: the engine refuses it
	app(Inbox::class)->record('person_ordered:099999', 'person_ordered', Fixtures::at(0, 11), ['order_number' => '099999']);

	Exceptions::fake();
	$this->travelTo(Fixtures::at(0, 12));    // the fetch covers every event above
	Fixtures::fetched();
	$processor = app(Processor::class);
	expect($processor->run())->toBe(1)->and($processor->failed())->toBe(2);
	// each failure is reported, named by its event
	Exceptions::assertReported(fn (EventFailed $e) => $e->eventId === 'pay:091001' && $e->type === 'paid'
		&& $e->getPrevious()?->getMessage() === 'tool failed' && $e->context() === ['event_id' => 'pay:091001', 'type' => 'paid']);
	Exceptions::assertReported(fn (EventFailed $e) => $e->eventId === 'person_ordered:099999');
	$failed = SwopsEvent::firstWhere('event_id', 'pay:091001');
	expect($failed->failed_at)->not->toBeNull()
		->and($failed->processed_at)->toBeNull()
		->and($failed->error)->toContain('RuntimeException')->toContain('tool failed')
		// one transaction per event: the failed one left no outcome, history or paid_at behind
		->and(SwopsOutcome::where('event_id', 'pay:091001')->exists())->toBeFalse()
		->and(SwopsOrder::where('licence_order_id', $first->id)->value('paid_at'))->toBeNull()
		->and(DB::table('swops_history')->where('licence_order_id', $first->id)->exists())->toBeFalse()
		->and(SwopsEvent::firstWhere('event_id', 'pay:091002')->processed_at)->not->toBeNull()
		->and(SwopsOutcome::where('event_id', 'pay:091002')->value('kind'))->toBe('act')
		->and(SwopsEvent::firstWhere('event_id', 'person_ordered:099999')->error)->toContain('RuntimeException');
	// a failed event is not taken again
	expect($process())->toBe(0);

	// from the console, a run with a failed event says so and fails
	app(Inbox::class)->record('person_ordered:099998', 'person_ordered', Fixtures::at(0, 12), ['order_number' => '099998']);
	Fixtures::fetched();
	$this->artisan('swops:process')->expectsOutput('0 processed, 1 failed')->assertFailed();
});

it('queues the daily check and processes the inbox from the console', function () use ($eventIds) {
	$this->travelTo(Fixtures::at(0, 7));    // 08:00 in Zurich

	$this->artisan('swops:daily')->assertSuccessful();
	$this->artisan('swops:daily')->assertSuccessful();
	$event = SwopsEvent::sole();
	expect($eventIds())->toBe(['daily:2026-11-16'])
		->and($event->only(['type', 'priority']))->toBe(['type' => 'daily', 'priority' => 3])
		->and($event->occurred_at->getTimestamp())->toBe(Fixtures::at(0, 7)->getTimestamp());

	Fixtures::fetched();
	$this->artisan('swops:process')->expectsOutput('1 processed, 0 failed')->assertSuccessful();
	expect($event->refresh()->processed_at)->not->toBeNull();
});

it('schedules Software Ops only when enabled', function () use ($swopsEvents) {
	config(['swops.enabled' => true]);
	// [cron, without overlapping, in the background]
	expect($swopsEvents())->toBe([
		'swops:process' => ['* * * * *', true, true],
		'swops:daily' => ['0 8 * * *', false, true],
		'swops:fetch-mail' => ['*/5 * * * *', true, true],
	]);

	config(['swops.enabled' => false]);
	expect($swopsEvents())->toBe([]);
});

it('skips its own sent mail', function () use ($eventIds) {
	Fixtures::order();
	SwopsAction::create(['kind' => 'supplier', 'message_id' => '<swops-own@viak.ch>', 'data' => [], 'mode' => 'shadow']);

	$mail = app(MailIntake::class)->store([...Fixtures::viakMail('v1', 'Bestellung 91001'), 'message_id' => '<swops-own@viak.ch>']);

	expect($mail->own)->toBeTrue()->and($eventIds())->toBe([]);
});
