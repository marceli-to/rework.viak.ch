<?php

declare(strict_types=1);

namespace App\Swops\Console;

use App\Swops\Intake\Inbox;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * `swops:daily`: records today's daily deadline check (`daily:{Y-m-d}`, at now) in the inbox, at
 * 08:00 from the schedule; once per day, a second run is dropped by the inbox. Counterpart of the
 * daily events of `_events` in `flow/replay.py` (`DAILY_AT`).
 */
final class QueueDailyCheck extends Command
{
	protected $signature = 'swops:daily';

	protected $description = 'Queue the Software Ops daily deadline check';

	public function handle(Inbox $inbox): int
	{
		$now = CarbonImmutable::now(config('app.timezone'));
		$id = 'daily:'.$now->format('Y-m-d');
		$this->line($inbox->record($id, 'daily', $now) ? "queued {$id}" : "{$id} already queued");

		return self::SUCCESS;
	}
}
