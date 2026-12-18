<?php

declare(strict_types=1);

namespace App\Swops\Elis;

use App\Swops\Models\SwopsAction;
use App\Swops\Models\SwopsOutcome;
use App\Swops\Orders\Orders;
use App\Swops\Support\AppTime;
use Carbon\CarbonImmutable;

/**
 * The record of the eLIS path, for the decision to switch `deliver_elis` from `approve` to `alone`
 * (`operations.md`, *Approvals*: the learning rule, e.g. 20 approvals in a row without a change).
 * That switch comes with Software Ops' live mode, which a person sets ([[Elis]]`::mode`); this only
 * counts. Read-only.
 *
 * A person cannot edit a proposal: the button delivers what Software Ops proposed, or nothing. So
 * "without a change" means the person used the button; the change is a delivery made by hand in
 * the eLIS app instead (the order's eLIS lines ticked «Versendet» without an eLIS delivery of ours).
 */
final class Record
{
	/**
	 * @return array{mode: string, proposals: int, by_button: int, alone: int, refusals: array<string, int>, approvals_in_a_row: int}
	 */
	public static function between(CarbonImmutable $from, CarbonImmutable $to): array
	{
		$period = [AppTime::of($from), AppTime::of($to)];
		$deliveries = SwopsAction::where('kind', 'elis_delivery')->whereBetween('occurred_at', $period)->get();
		$refusals = [];
		foreach (SwopsOutcome::where('rule', ElisRule::RULE)->where('event_type', 'elis_deliver')->where('kind', 'hand_on')
			->whereBetween('time', $period)->get() as $row) {
			$refusals[(string) $row->reason] = ($refusals[(string) $row->reason] ?? 0) + 1;
		}
		ksort($refusals);

		return [
			'mode' => Elis::mode(),
			'proposals' => SwopsAction::where('kind', 'elis_proposal')->whereBetween('occurred_at', $period)->count(),
			'by_button' => $deliveries->filter(fn (SwopsAction $a) => ($a->data['by'] ?? null) !== null)->count(),
			'alone' => $deliveries->filter(fn (SwopsAction $a) => ($a->data['by'] ?? null) === null)->count(),
			'refusals' => $refusals,
			'approvals_in_a_row' => self::approvalsInARow(),
		];
	}

	/**
	 * The proposals, newest first, that a person approved with the button, up to the first one
	 * delivered by hand instead. A proposal still waiting, and one Software Ops delivered alone, are
	 * passed over.
	 */
	public static function approvalsInARow(): int
	{
		$orders = Orders::readOnly();
		$count = 0;
		foreach (SwopsAction::where('kind', 'elis_proposal')->orderByDesc('occurred_at')->orderByDesc('id')->get() as $proposal) {
			$order = $orders->find((string) $proposal->key);
			if ($order === null) {
				continue;
			}
			$state = $order->state();
			if ($state->elis_delivered_at !== null) {
				$count += $state->elis_delivered_by !== null ? 1 : 0;
			} elseif (Plan::for($order)->delivered()) {
				break;    // ticked without an eLIS delivery of ours: done by hand
			}
		}

		return $count;
	}
}
