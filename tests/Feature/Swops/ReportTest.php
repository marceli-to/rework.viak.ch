<?php

declare(strict_types=1);

use App\Swops\Engine\OutcomeLog;
use App\Swops\Models\SwopsEvent;
use Illuminate\Support\Facades\Artisan;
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
