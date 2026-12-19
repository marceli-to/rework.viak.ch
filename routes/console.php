<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
	$this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * **The queue worker runs from cron** (Marcel, 2026-09-29; [[00-foundation]],
 * *Queue and schedule*). Production has one crontab line,
 *
 *     * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
 *
 * and each minute that starts a worker which empties the queue and stops, at
 * the latest after 55 seconds so the next minute's never overlaps it. Mail,
 * PDFs and accounting posts wait at most a minute, with retries and
 * `failed_jobs` — where legacy's own `Tasks/Job` sent two mails a minute and
 * dropped any that failed.
 *
 * In the background, so a long queue does not hold up the rest of the
 * schedule. Locally, `composer dev` runs a listener instead.
 */
Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=3 --backoff=60')
	->everyMinute()
	->withoutOverlapping()
	->runInBackground();

/*
 * Planned dates ten days away or less, not yet reminded ([[RemindUndecidedEvents]]).
 * Hourly rather than legacy's once-a-minute exact-day match: it asks "crossed,
 * and not yet reminded", so a missed run only delays a reminder.
 */
Schedule::command('events:remind')->hourly()->withoutOverlapping();

/*
 * Every morning at 08:00, the admins without a second factor are asked to set
 * one up, while the switch date is ahead: when it is set, a week before, the
 * day before; each once ([[RemindTwoFactor]], [[21-security]]). Silent once
 * the date is reached or while none is set.
 */
Schedule::command('two-factor:remind')->dailyAt('08:00')->withoutOverlapping();

// Failed jobs are kept a month to look into, then go.
Schedule::command('queue:prune-failed --hours=720')->daily();

/*
 * Daily at 09:00, an hour after Run My Accounts matches the bank's payments
 * at 08:00 (Christoph, 2026-12-16; [[03-invoices]], *Where the rule lives*).
 * At 01:00, as it ran before, a payment matched in the morning showed on the
 * site only the next night. Only in production: outside it the accounting
 * system is a fake with nothing to report ([[AccountingSystem]]).
 */
Schedule::command('invoices:sync')->dailyAt('09:00')->environments('production')->withoutOverlapping();

/*
 * **The nightly backup to Google Drive** (2026-12-19, `config/backup.php`,
 * [[21-security]] *The nightly backup*). Only in production, and only with
 * BACKUP_ENABLED: staging is a second copy of the app on the same host and
 * must never send its own, and a laptop has nothing to keep. Read when the
 * schedule is built, so off means absent from `schedule:list`.
 *
 * The cleanup first, so the night's zip finds the room the cleanup keeps for
 * it; the monitor in office hours, so its mail is read the same morning.
 * Swiss time (`config/app.php`). The run in the background: the upload of
 * about 800 MB takes minutes, and the queue worker starts from the same
 * crontab line every minute. Each lock lasts twelve hours, so a run killed
 * with the server does not block the next night (the default is a day).
 */
if (config('backup.enabled')) {
	Schedule::command('backup:clean')->dailyAt('02:00')->environments('production')->withoutOverlapping(720);
	Schedule::command('backup:run')->dailyAt('02:30')->environments('production')->withoutOverlapping(720)->runInBackground();
	Schedule::command('backup:monitor')->dailyAt('09:15')->environments('production')->withoutOverlapping(720);
}
