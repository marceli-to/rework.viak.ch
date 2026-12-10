<?php

declare(strict_types=1);

use App\Swops\Intake\Inbox;
use App\Swops\Intake\MailFetchStale;
use App\Swops\Intake\MailIntake;
use App\Swops\Intake\Processor;
use App\Swops\Models\SwopsAction;
use App\Swops\Models\SwopsOutcome;
use App\Swops\Support\State;
use Carbon\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Tests\Feature\Swops\Support\Fixtures;

// A mail reaches Software Ops only at the next fetch, so the processor handles events only up to the
// start of the last successful fetch (minus `gmail.lag_seconds`).

beforeEach(function () {
	Fixtures::manage();
	Carbon::setTestNow(Fixtures::at(0, 10, 10));
});
afterEach(fn () => Carbon::setTestNow());

$run = fn (): int => app(Processor::class)->run();

it('handles only events up to the last mail fetch', function () use ($run) {
	Fixtures::order(payment: 'paid');
	app(Inbox::class)->record('pay:091001', 'paid', Fixtures::at(0, 10, 2), ['order_number' => '091001']);
	State::put(State::MAIL_FETCH, Fixtures::at(0, 10, 1));    // handles up to 10:00
	expect($run())->toBe(0);
	State::put(State::MAIL_FETCH, Fixtures::at(0, 10, 5));    // handles up to 10:04
	expect($run())->toBe(1);
});

it('handles a mail that arrived before a newer payment first', function () use ($run) {
	Fixtures::order(payment: 'paid');
	app(Inbox::class)->record('pay:091001', 'paid', Fixtures::at(0, 10, 2), ['order_number' => '091001']);
	State::put(State::MAIL_FETCH, Fixtures::at(0, 10, 1));
	expect($run())->toBe(0);
	// the next fetch brings VIAK's hand-made order, which reached the mailbox at 09:58
	app(MailIntake::class)->store(Fixtures::viakMail('v1', 'Bestellung 91001', when: Fixtures::at(0, 9, 58)));
	State::put(State::MAIL_FETCH, Fixtures::at(0, 10, 5));
	expect($run())->toBe(2)
		->and(SwopsOutcome::orderBy('id')->get()->map(fn (SwopsOutcome $o) => [$o->event_type, $o->kind])->all())
		->toBe([['person_ordered', 'act'], ['paid', 'done']])
		->and(SwopsAction::where('kind', 'supplier')->count())->toBe(0);
});

it('waits and warns before the first mail fetch', function () use ($run) {
	Exceptions::fake();
	app(Inbox::class)->record('daily:2026-11-16', 'daily', Fixtures::at(0, 8));
	expect($run())->toBe(0);
	Exceptions::assertReported(fn (MailFetchStale $e) => $e->lastFetch === null);
});

it('warns at most every 30 minutes when the mail fetch is stale', function () use ($run) {
	Exceptions::fake();
	State::put(State::MAIL_FETCH, Fixtures::at(0, 9, 39));    // 31 minutes before now
	$run();
	$run();
	Exceptions::assertReportedCount(1);
	Carbon::setTestNow(Fixtures::at(0, 10, 41));
	$run();
	Exceptions::assertReportedCount(2);
});

it('does not warn while the mail fetch is fresh', function () use ($run) {
	Exceptions::fake();
	State::put(State::MAIL_FETCH, Fixtures::at(0, 10, 5));
	$run();
	Exceptions::assertNothingReported();
});

it('remembers when the daily check last ran', function () use ($run) {
	app(Inbox::class)->record('daily:2026-11-16', 'daily', Fixtures::at(0, 8));
	State::put(State::MAIL_FETCH, Fixtures::at(0, 10, 5));
	$run();
	expect(State::get(State::DAILY_CHECK)?->getTimestamp())->toBe(Fixtures::at(0, 10, 10)->getTimestamp());
});
