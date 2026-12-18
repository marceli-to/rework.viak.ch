<?php

declare(strict_types=1);

namespace App\Swops\Engine;

use App\Swops\Domain\Routing;
use App\Swops\Models\SwopsOutcome;
use App\Swops\Support\AppTime;
use Carbon\CarbonImmutable;

/**
 * Writes an outcome as `swops_outcomes` rows. Port of `_event_rows` and `_routed` (R95) in
 * `flow/replay.py`: one row per outcome with the route of its hand-on (`Routing::route`) or of its
 * mail to the AI (`ai`), empty for an act, done or skip; then one row of kind `follow_up` per
 * follow-up, routed by `Routing::route($rule, $followUp)`, without a detail. Both rows carry the
 * outcome's item uuids (the reference rows have none; the column is required).
 */
final class OutcomeLog
{
	public static function write(Outcome $o, string $eventType, CarbonImmutable $time, ?int $swopsEventId): void
	{
		$row = [
			'swops_event_id' => $swopsEventId,
			'time' => AppTime::of($time),
			'event_type' => $eventType,
			'rule' => $o->rule,
			'order_number' => $o->orderNumber,
			'event_id' => $o->eventId,
			'item_uuids' => $o->itemUuids,
			'mode' => $o->mode ?? (string) config('swops.mode'),
		];
		$cases = self::routed($o);
		$own = null;
		foreach ($cases as [$case, , $route]) {
			if ($case !== 'follow_up') {
				$own = $route;
				break;
			}
		}
		SwopsOutcome::create([...$row, 'kind' => $o->kind, 'reason' => $o->reason, 'route' => $own, 'detail' => $o->detail]);
		foreach ($cases as [$case, $reason, $route]) {
			if ($case === 'follow_up') {
				SwopsOutcome::create([...$row, 'kind' => 'follow_up', 'reason' => $reason, 'route' => $route, 'detail' => null]);
			}
		}
	}

	/**
	 * `_routed`: (row kind, reason, route) of each case an outcome hands on: its hand-on, or its mail
	 * to the AI (`human_mail`), then its follow-up. An act, done or skip itself goes nowhere.
	 *
	 * @return list<array{0: string, 1: string, 2: string}>
	 */
	private static function routed(Outcome $o): array
	{
		$cases = [];
		if ($o->kind === 'hand_on') {
			$cases[] = ['hand_on', $o->reason ?? '', Routing::route($o->rule, $o->reason)];
		} elseif ($o->kind === 'ai') {
			$cases[] = ['ai', $o->reason ?? 'human_mail', 'ai'];
		}
		if ($o->followUp !== null && $o->followUp !== '') {
			$cases[] = ['follow_up', $o->followUp, Routing::route($o->rule, $o->followUp)];
		}

		return $cases;
	}
}
