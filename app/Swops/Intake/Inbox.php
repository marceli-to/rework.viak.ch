<?php

declare(strict_types=1);

namespace App\Swops\Intake;

use App\Swops\Support\AppTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Software Ops' inbox: one `swops_events` row per event, in the shape of `add` in `_events` of
 * `flow/replay.py` (time, `PRIORITY` of the type, payload). The processor reads it in time order,
 * ties broken by the priority (payments, then person events, then mails, then the daily check) and
 * then by insertion. Idempotent by `event_id`: a repeat is dropped here. Deviation from the
 * reference: a repeat writes no `duplicate_event` outcome (Python `_first_time`). Not final, so a
 * test can bind a double (`app(Inbox::class)`).
 */
class Inbox
{
	/** `PRIORITY`: ties at the same moment. */
	public const PRIORITY = ['paid' => 0, 'person_ordered' => 1, 'person_delivered' => 1, 'person_undelivered' => 1, 'mail' => 2, 'daily' => 3];

	/**
	 * Records an event, false when its id is already in the inbox.
	 *
	 * @param  array<string, mixed>  $payload
	 */
	public function record(string $eventId, string $type, CarbonImmutable $at, array $payload = []): bool
	{
		$priority = self::PRIORITY[$type] ?? throw new InvalidArgumentException("unknown event type: {$type}");
		$now = AppTime::of(CarbonImmutable::now());

		return DB::table('swops_events')->insertOrIgnore([
			'event_id' => $eventId,
			'type' => $type,
			'priority' => $priority,
			'occurred_at' => AppTime::of($at),
			'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
			'created_at' => $now,
			'updated_at' => $now,
		]) === 1;
	}
}
