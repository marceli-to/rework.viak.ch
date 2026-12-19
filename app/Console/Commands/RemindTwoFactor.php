<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\Role;
use App\Mail\TwoFactorReminderMail;
use App\Models\User;
use App\Support\TwoFactor;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Asks the admins who have no second factor to set one up, before the switch
 * date ([[21-security]], *Two-factor for admins*; TASK-9).
 *
 * **Three kinds, each to each person once** (`two_factor_reminders`): `announce`
 * as soon as a date is set, `week` a week before it, `day` the day before.
 * At most one mail per person and run, in the days of Zurich. The rules:
 *
 * - no `announce` yet: `announce`;
 * - else from the day before, no `day` yet, and the `announce` not sent today:
 *   `day`;
 * - else from a week before, no `week` yet, and the `announce` sent before
 *   that window began: `week`. An announcement that already fell inside the
 *   week says as much, so a deploy two days before the date sends `announce`,
 *   then `day`, and no `week`.
 *
 * Nothing once the date is reached, or while none is set. Whoever holds the
 * admin role is asked, also while it rests; a deactivated or deleted account
 * and one with a confirmed factor are not.
 */
class RemindTwoFactor extends Command
{
	protected $signature = 'two-factor:remind';

	protected $description = 'Remind admins without a second factor of the two-factor switch date';

	public function handle(): int
	{
		$date = TwoFactor::requiredFrom();
		$today = CarbonImmutable::now('Europe/Zurich')->startOfDay();

		if ($date === null || ! $today->lessThan($date)) {
			$this->info('No switch date ahead; nothing sent.');

			return self::SUCCESS;
		}

		$sent = 0;

		User::query()
			->withRole(Role::Admin)
			->whereNull('deactivated_at')
			->get()
			->reject(fn (User $user) => $user->hasTwoFactor())
			->each(function (User $user) use ($date, $today, &$sent): void {
				$kind = $this->due($user, $date, $today);

				if ($kind === null) {
					return;
				}

				Mail::to($user)->send(new TwoFactorReminderMail($user, $kind, $date));

				DB::table('two_factor_reminders')->insert(['user_id' => $user->id, 'kind' => $kind, 'sent_at' => now()]);
				$sent++;
			});

		$this->info("Reminded {$sent} admin(s).");

		return self::SUCCESS;
	}

	/** What this person is owed today, if anything. */
	private function due(User $user, CarbonImmutable $date, CarbonImmutable $today): ?string
	{
		$sent = DB::table('two_factor_reminders')->where('user_id', $user->id)->pluck('sent_at', 'kind')
			->map(fn (string $at) => CarbonImmutable::parse($at, config('app.timezone'))->setTimezone('Europe/Zurich'));

		$announced = $sent[TwoFactorReminderMail::ANNOUNCE] ?? null;

		if ($announced === null) {
			return TwoFactorReminderMail::ANNOUNCE;
		}

		if (! $today->lessThan($date->subDay()) && ! isset($sent[TwoFactorReminderMail::DAY]) && ! $announced->startOfDay()->equalTo($today)) {
			return TwoFactorReminderMail::DAY;
		}

		if (! $today->lessThan($date->subDays(7)) && ! isset($sent[TwoFactorReminderMail::WEEK]) && $announced->lessThan($date->subDays(7))) {
			return TwoFactorReminderMail::WEEK;
		}

		return null;
	}
}
