<?php

declare(strict_types=1);

use App\Models\User;
use App\Swops\Elis\Deliverer;
use App\Swops\Elis\ElisClient;
use App\Swops\Elis\ElisRule;
use App\Swops\Elis\FakeElisClient;
use App\Swops\Elis\Record;
use App\Swops\Engine\OutcomeLog;
use App\Swops\Models\SwopsEvent;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Swops\Support\Fixtures;

beforeEach(function () {
	Fixtures::manage();
	config(['swops.mode' => 'shadow']);
});

/** Day 0: rule 1 would order at 10:00, a person ordered at 14:19. */
$scenario = function () {
	$order = Fixtures::order();
	Fixtures::paid($order);
	$engine = Fixtures::engine();
	OutcomeLog::write($engine->onPaid('91001', 'pay:91001', Fixtures::at(0, 10)), 'paid', Fixtures::at(0, 10), null);
	OutcomeLog::write($engine->onPerson('person_ordered', '91001', null, 'person_ordered:91001', Fixtures::at(0, 14, 19)), 'person_ordered', Fixtures::at(0, 14, 19), null);
};

it('reports a shadow decision next to the real step', function () use ($scenario) {
	$scenario();

	$this->artisan('swops:report', ['--since' => '2026-11-16', '--until' => '2026-11-17'])
		->expectsOutputToContain('Software Ops 4 h 19 min earlier')->assertSuccessful();
});

it('prints valid JSON with readable umlauts', function () use ($scenario) {
	$scenario();

	Artisan::call('swops:report', ['--since' => '2026-11-16', '--until' => '2026-11-17', '--json' => true]);
	$out = Artisan::output();
	$json = json_decode($out, true, flags: JSON_THROW_ON_ERROR);

	expect($json['entries'][0]['action']['subject'])->toBe('Bestellung 091001')
		->and($json)->toHaveKeys(['from', 'to', 'mode', 'last_mail_fetch', 'last_daily_check', 'counts', 'entries', 'failed_events'])
		->and($out)->not->toContain('\u00');
});

it('reports an empty period', function () {
	$this->artisan('swops:report', ['--since' => '2026-11-16', '--until' => '2026-11-17'])
		->expectsOutputToContain('Last mail fetch: never')->assertSuccessful();
});

it('lists failed events', function () {
	SwopsEvent::create(['event_id' => 'e1', 'type' => 'mail', 'priority' => 1, 'occurred_at' => now(), 'payload' => [],
		'failed_at' => now(), 'error' => 'RuntimeException: boom']);

	Artisan::call('swops:report', ['--json' => true]);

	expect(json_decode(Artisan::output(), true)['failed_events'][0]['error'])->toContain('boom');
});

it('lists late lines done by hand', function () {
	Fixtures::product('McNeel', 'RH-8', null);
	Fixtures::paid(Fixtures::order('91001', [['u-rh', 'RH-8', null, 1]]));
	Fixtures::engine()->onPaid('91001', 'pay:91001', Fixtures::at(0));

	Artisan::call('swops:report', ['--since' => '2026-11-16', '--until' => '2026-11-18', '--json' => true]);
	$json = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
	expect($json['late_by_hand'][0]['item_uuid'])->toBe('u-rh')
		->and($json['late_by_hand'][0]['paid_at'])->toStartWith('2026-11-16T');

	$this->artisan('swops:report', ['--since' => '2026-11-16', '--until' => '2026-11-18'])
		->expectsOutputToContain('Late by hand: 1')->assertSuccessful();
});

it('includes the day of a date-only --until', function () use ($scenario) {
	$scenario();

	Artisan::call('swops:report', ['--since' => '2026-11-16', '--until' => '2026-11-16', '--json' => true]);

	expect(json_decode(Artisan::output(), true)['entries'])->not->toBeEmpty();
});

it('reports the eLIS record: proposals, approvals, refusals and the approvals in a row', function () {
	Mail::fake();
	config(['swops.elis.key' => 'test-key']);
	$fake = new FakeElisClient;
	app()->instance(ElisClient::class, $fake);
	$admin = User::factory()->admin()->create();
	$deliverer = app(Deliverer::class);
	foreach (['91001', '91002', '91003'] as $i => $number) {
		Fixtures::rhinoOrder($number, [["u-r90u-{$i}", 'RHN-1013', null, 2]]);
		OutcomeLog::write((new ElisRule)->onPaid($number, "pay:{$number}", Fixtures::at(0, 9)), 'paid', Fixtures::at(0, 9), null);
	}
	$deliverer->deliver('91001', $admin, Fixtures::at(0, 10));
	$deliverer->deliver('91002', $admin, Fixtures::at(0, 11));
	$fake->stock['R90U'] = 0;
	$deliverer->deliver('91003', $admin, Fixtures::at(0, 12));

	$this->artisan('swops:report', ['--since' => '2026-11-16', '--until' => '2026-11-17'])
		->expectsOutputToContain('eLIS (mode approve): 3 proposals, 2 delivered by the button, 0 by Software Ops alone')
		->expectsOutputToContain('refused: elis_stock_short 1')
		->expectsOutputToContain('approvals in a row: 2')
		->assertSuccessful();

	Artisan::call('swops:report', ['--since' => '2026-11-16', '--until' => '2026-11-17', '--json' => true]);
	expect(json_decode(Artisan::output(), true)['elis'])->toBe(['mode' => 'approve', 'proposals' => 3, 'by_button' => 2, 'alone' => 0,
		'refusals' => ['elis_stock_short' => 1], 'approvals_in_a_row' => 2]);
});

it('starts the approvals in a row again after a delivery made by hand in the eLIS app', function () {
	Mail::fake();
	config(['swops.elis.key' => 'test-key']);
	app()->instance(ElisClient::class, new FakeElisClient);
	$admin = User::factory()->admin()->create();
	$orders = [];
	foreach (['91001', '91002', '91003'] as $i => $number) {
		$orders[$number] = Fixtures::rhinoOrder($number, [["u-r90u-{$i}", 'RHN-1013', null, 1]]);
		(new ElisRule)->onPaid($number, "pay:{$number}", Fixtures::at(0, 9, $i));
	}
	app(Deliverer::class)->deliver('91001', $admin, Fixtures::at(0, 10));
	$orders['91002']->items[0]->forceFill(['dispatched_at' => now()])->save();    // by hand
	app(Deliverer::class)->deliver('91003', $admin, Fixtures::at(0, 12));

	expect(Record::approvalsInARow())->toBe(1);
});

it('says nothing about eLIS while its path is off', function () {
	Artisan::call('swops:report', ['--since' => '2026-11-16', '--until' => '2026-11-17']);

	expect(Artisan::output())->not->toContain('eLIS (mode');
});
