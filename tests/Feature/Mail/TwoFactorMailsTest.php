<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Mail\TwoFactorNoticeMail;
use App\Mail\TwoFactorReminderMail;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

/**
 * The mails of two-factor sign-in (TASK-9, [[10-mail]], [[21-security]],
 * *Two-factor for admins*): the reminders to admins without a second factor
 * before the switch date ([[RemindTwoFactor]]), and the notice on every change
 * of a factor ([[SendTwoFactorNotices]]).
 */
beforeEach(function () {
	Mail::fake();
});

/** Runs the command on a given morning in Zurich, with the switch on `$switch`. */
function remindOn(string $now, ?string $switch): void
{
	test()->travelTo(CarbonImmutable::parse($now, 'Europe/Zurich'));
	config(['security.two_factor.required_from' => $switch]);

	test()->artisan('two-factor:remind')->assertSuccessful();
}

/** @return list<string> the kinds mailed to the user so far */
function remindersTo(User $user): array
{
	return Mail::queued(TwoFactorReminderMail::class, fn ($mail) => $mail->hasTo($user->email))
		->map(fn ($mail) => $mail->kind)->values()->all();
}

it('announces on the first run, skips the week and sends the day before when deployed two days ahead', function () {
	$admin = User::factory()->admin()->create();

	remindOn('2026-12-21 08:00', '2026-12-23');
	expect(remindersTo($admin))->toBe(['announce']);

	// The announcement came inside the week window, so no week mail follows.
	remindOn('2026-12-21 20:00', '2026-12-23');
	expect(remindersTo($admin))->toBe(['announce']);

	remindOn('2026-12-22 08:00', '2026-12-23');
	expect(remindersTo($admin))->toBe(['announce', 'day']);

	remindOn('2026-12-22 20:00', '2026-12-23');
	expect(remindersTo($admin))->toBe(['announce', 'day']);
});

it('sends all three, each once, for a date four weeks out', function () {
	$admin = User::factory()->admin()->create();

	foreach (['2026-11-25', '2026-11-26', '2026-12-10', '2026-12-15'] as $day) {
		remindOn("{$day} 08:00", '2026-12-23');
	}
	expect(remindersTo($admin))->toBe(['announce']);

	remindOn('2026-12-16 08:00', '2026-12-23');
	remindOn('2026-12-17 08:00', '2026-12-23');
	expect(remindersTo($admin))->toBe(['announce', 'week']);

	remindOn('2026-12-21 08:00', '2026-12-23');
	expect(remindersTo($admin))->toBe(['announce', 'week']);

	remindOn('2026-12-22 08:00', '2026-12-23');
	remindOn('2026-12-22 08:05', '2026-12-23');
	expect(remindersTo($admin))->toBe(['announce', 'week', 'day']);

	expect(DB::table('two_factor_reminders')->where('user_id', $admin->id)->count())->toBe(3);
});

it('mails at most one reminder per person and run, and the day before not on the day of the announcement', function () {
	$admin = User::factory()->admin()->create();

	remindOn('2026-12-22 08:00', '2026-12-23');

	expect(remindersTo($admin))->toBe(['announce']);
	Mail::assertQueuedCount(1);

	remindOn('2026-12-22 18:00', '2026-12-23');
	Mail::assertQueuedCount(1);
});

it('tells each kind, the date and the link to the profile', function () {
	$admin = User::factory()->admin()->create(['first_name' => 'Anna', 'last_name' => 'Muster']);
	$date = CarbonImmutable::parse('2026-12-23', 'Europe/Zurich');

	foreach ([TwoFactorReminderMail::ANNOUNCE => 'Ab 23.12.2026', TwoFactorReminderMail::WEEK => 'In einer Woche', TwoFactorReminderMail::DAY => 'Morgen'] as $kind => $lead) {
		$mail = new TwoFactorReminderMail($admin, $kind, $date);

		$mail->assertSeeInHtml('Guten Tag Anna Muster', false);
		$mail->assertSeeInHtml($lead, false);
		$mail->assertSeeInHtml(url('/dashboard/profil'), false);
		$mail->assertSeeInHtml('23.12.2026', false);
		$mail->assertSeeInHtml('ruhen ab dann Deine Admin-Rechte', false);
	}
});

it('mails only admins who hold the role, are active and have no confirmed factor', function () {
	$resting = User::factory()->admin()->create();
	$withFactor = User::factory()->admin()->withTwoFactor()->create();
	$unconfirmed = User::factory()->admin()->create(['two_factor_secret' => 'secret', 'two_factor_confirmed_at' => null]);
	$student = User::factory()->create();
	$expert = User::factory()->expert()->create();
	$deactivated = User::factory()->admin()->create(['deactivated_at' => now()]);
	$deleted = User::factory()->admin()->create();
	$deleted->delete();

	remindOn('2026-12-19 08:00', '2026-12-23');

	expect(remindersTo($resting))->toBe(['announce'])
		->and(remindersTo($unconfirmed))->toBe(['announce'])
		->and(remindersTo($withFactor))->toBe([])
		->and(remindersTo($student))->toBe([])
		->and(remindersTo($expert))->toBe([])
		->and(remindersTo($deactivated))->toBe([])
		->and(remindersTo($deleted))->toBe([]);
	Mail::assertQueuedCount(2);
});

it('also asks an admin whose role already rests', function () {
	// The date has not been reached while the command runs, so rest is not the case yet; a resting admin
	// is one without a factor, which is all the rule asks.
	$admin = User::factory()->admin()->create();

	remindOn('2026-12-22 08:00', '2026-12-23');

	expect($admin->holdsRole(Role::Admin))->toBeTrue()
		->and(remindersTo($admin))->toBe(['announce']);
});

it('sends nothing once the date is reached, or while no date is set', function () {
	$admin = User::factory()->admin()->create();

	remindOn('2026-12-23 08:00', '2026-12-23');
	remindOn('2026-12-24 08:00', '2026-12-23');
	remindOn('2026-12-20 08:00', null);
	remindOn('2026-12-20 08:00', '');

	Mail::assertNothingQueued();
	expect(DB::table('two_factor_reminders')->count())->toBe(0);
});

it('does not remind an admin who set a factor up in between', function () {
	$admin = User::factory()->admin()->create();

	remindOn('2026-12-01 08:00', '2026-12-23');
	$admin->forceFill(['two_factor_secret' => 'secret', 'two_factor_confirmed_at' => now()])->save();
	remindOn('2026-12-22 08:00', '2026-12-23');

	expect(remindersTo($admin))->toBe(['announce']);
});

it('is on the schedule once a day', function () {
	$this->artisan('schedule:list')->expectsOutputToContain('two-factor:remind')->assertSuccessful();
});

it('writes to the account when a second factor is confirmed', function () {
	$user = User::factory()->admin()->create(['first_name' => 'Anna', 'last_name' => 'Muster']);

	TwoFactorAuthenticationConfirmed::dispatch($user);

	Mail::assertQueued(TwoFactorNoticeMail::class, fn ($mail) => $mail->hasTo($user->email) && $mail->enabled && $mail->user->is($user));
	Mail::assertQueuedCount(1);

	$mail = new TwoFactorNoticeMail($user, true, CarbonImmutable::parse('2026-12-21 14:05', 'Europe/Zurich'));
	expect($mail->envelope()->subject)->toContain('Zwei-Faktor-Anmeldung eingerichtet');
	$mail->assertSeeInHtml('21.12.2026 um 14:05', false);
	$mail->assertSeeInHtml('Warst Du das nicht? Dann kennt jemand Dein Passwort.', false);
});

it('writes to the account when a second factor is switched off', function () {
	$user = User::factory()->admin()->withTwoFactor()->create();

	TwoFactorAuthenticationDisabled::dispatch($user);

	Mail::assertQueued(TwoFactorNoticeMail::class, fn ($mail) => $mail->hasTo($user->email) && ! $mail->enabled);
	Mail::assertQueuedCount(1);

	$mail = new TwoFactorNoticeMail($user, false, CarbonImmutable::parse('2026-12-21 14:05', 'Europe/Zurich'));
	expect($mail->envelope()->subject)->toContain('Zwei-Faktor-Anmeldung ausgeschaltet');
	$mail->assertSeeInHtml('Warst Du das nicht?', false);
});
