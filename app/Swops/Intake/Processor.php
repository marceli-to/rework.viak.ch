<?php

declare(strict_types=1);

namespace App\Swops\Intake;

use App\Swops\Elis\ElisRule;
use App\Swops\Engine\Engine;
use App\Swops\Engine\Outcome;
use App\Swops\Engine\OutcomeLog;
use App\Swops\Models\SwopsEvent;
use App\Swops\Models\SwopsMail;
use App\Swops\Support\AppTime;
use App\Swops\Support\State;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Feeds the pending inbox events to the engine in time order and logs the outcomes. Port of the
 * event loop of `run_replay` in `flow/replay.py` (the dispatch by event kind and `_event_rows`),
 * without the replay's simulated AI. One transaction per event: the engine's writes, the outcome
 * rows and `processed_at` commit together, so an event that throws leaves none of its state behind;
 * it is then marked `failed_at` with its error, reported (`EventFailed`, with the event id) and the
 * run goes on with the next event. A failed event is not taken again. One run at a time
 * (`Cache::lock`).
 *
 * Only events up to the start of the last successful mail fetch (minus `gmail.lag_seconds`) are handled:
 * a mail reaches Software Ops only at the next fetch, so an app event must not overtake a mail that was
 * already in the mailbox. Without a fetch yet, nothing is handled.
 */
final class Processor
{
	/** The number of events that failed in the last run. */
	private int $failed = 0;

	/** Processes the pending events and returns how many were processed (failed ones not counted, see `failed()`). */
	public function run(): int
	{
		$this->failed = 0;
		$lock = Cache::lock('swops:process', 300);
		if (! $lock->get()) {
			return 0;
		}
		try {
			$fetched = State::get(State::MAIL_FETCH);
			$this->warnIfStale($fetched);
			if ($fetched === null) {
				return 0;
			}
			$engine = Engine::fromConfig();
			$processed = 0;
			$pending = SwopsEvent::whereNull('processed_at')->whereNull('failed_at')
				->where('occurred_at', '<=', AppTime::of($fetched->subSeconds((int) config('swops.gmail.lag_seconds'))))
				->orderBy('occurred_at')->orderBy('priority')->orderBy('id')->get();
			foreach ($pending as $event) {
				try {
					DB::transaction(fn () => $this->process($engine, $event));
					$processed++;
				} catch (Throwable $e) {
					SwopsEvent::whereKey($event->id)->update([
						'failed_at' => AppTime::of(CarbonImmutable::now()),
						'error' => mb_strcut($e::class.': '.$e->getMessage(), 0, 65000),    // fits the text column
					]);
					$this->failed++;
					report(new EventFailed($event->event_id, $event->type, $e));
				}
			}

			return $processed;
		} finally {
			$lock->release();
		}
	}

	/** How many events failed in the last `run()`: marked `failed_at`, reported, not taken again. */
	public function failed(): int
	{
		return $this->failed;
	}

	/** Reports a missing or old fetch, but at most once per `stale_minutes`. */
	private function warnIfStale(?CarbonImmutable $fetched): void
	{
		$minutes = (int) config('swops.gmail.stale_minutes');
		if (($fetched === null || $fetched->lessThan(CarbonImmutable::now()->subMinutes($minutes)))
			&& Cache::add('swops:mail-fetch-stale', true, now()->addMinutes($minutes))) {
			report(new MailFetchStale($fetched));
		}
	}

	private function process(Engine $engine, SwopsEvent $event): void
	{
		$at = CarbonImmutable::instance($event->occurred_at);
		foreach ($this->dispatch($engine, $event, $at) as $outcome) {
			OutcomeLog::write($outcome, $event->type, $at, $event->id);
		}
		SwopsEvent::whereKey($event->id)->update(['processed_at' => AppTime::of(CarbonImmutable::now())]);
		if ($event->type === 'daily') {
			State::put(State::DAILY_CHECK, CarbonImmutable::now());
		}
	}

	/**
	 * The engine's handler for the event's type.
	 *
	 * @return list<Outcome>
	 */
	private function dispatch(Engine $engine, SwopsEvent $event, CarbonImmutable $at): array
	{
		$payload = (array) $event->payload;

		return match ($event->type) {
			// rule 1 for the ComLine lines, then rule 6 for the eLIS lines (nothing while that path is off)
			'paid' => array_values(array_filter([
				$engine->onPaid((string) $payload['order_number'], $event->event_id, $at),
				(new ElisRule)->onPaid((string) $payload['order_number'], $event->event_id, $at),
			])),
			'mail' => [$engine->onMail(SwopsMail::findOrFail($payload['swops_mail_id']), $at)],
			'person_ordered', 'person_delivered', 'person_undelivered' => [$engine->onPerson($event->type, (string) $payload['order_number'],
				isset($payload['item_uuid']) ? (string) $payload['item_uuid'] : null, $event->event_id, $at)],
			'daily' => $engine->dailyCheck($at),
			default => throw new InvalidArgumentException("unknown event type: {$event->type}"),
		};
	}
}
