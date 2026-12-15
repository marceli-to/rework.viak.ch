<?php

declare(strict_types=1);

namespace App\Swops\Console;

use App\Swops\Intake\Processor;
use Illuminate\Console\Command;

/**
 * `swops:process`: feeds the pending inbox events to the engine (`Processor::run`), every minute
 * from the schedule, and prints "{n} processed, {f} failed". A run with a failed event exits with
 * failure, so the schedule's output and exit code show it. Counterpart of the event loop of
 * `run_replay` in `flow/replay.py`.
 */
final class ProcessInbox extends Command
{
	protected $signature = 'swops:process';

	protected $description = 'Feed the pending Software Ops inbox events to the engine';

	public function handle(Processor $processor): int
	{
		$processed = $processor->run();
		$failed = $processor->failed();
		$this->line("{$processed} processed, {$failed} failed");

		return $failed > 0 ? self::FAILURE : self::SUCCESS;
	}
}
