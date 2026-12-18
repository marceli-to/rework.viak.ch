<?php

declare(strict_types=1);

namespace App\Swops\Elis;

use App\Swops\Engine\Outcome;
use App\Swops\Models\SwopsAction;
use App\Swops\Orders\LineView;
use App\Swops\Orders\Orders;
use App\Swops\Support\AppTime;
use Carbon\CarbonImmutable;

/**
 * Rule 6: the eLIS lines of an order whose payment arrived (`.rework/20-elis.md`, *The design*). It
 * runs beside rule 1 on the same payment event and has no Python counterpart: the reference hands
 * eLIS lines to a person with the other supply paths, which is still what happens while the eLIS
 * path is `off`.
 *
 * The rule itself never calls eLIS and never delivers: it runs inside the event's transaction. It
 * records **what it would deliver and why** as a proposal (`swops_actions`, kind `elis_proposal`;
 * outcome `propose`), in both modes. In `approve` that proposal waits for the button on the order
 * page. In `alone`, when nothing asks for a person ([[Plan::automatic]]), it queues
 * [[DeliverElisJob]] for after the commit, and the job delivers through [[Deliverer]], which makes
 * every check again.
 */
final class ElisRule
{
	/** The rule's number in `swops_outcomes`: after the five ComLine rules. Every reason of it goes to a person. */
	public const RULE = 6;

	/** Null when the rule has nothing to say: the path is off, the order is not managed, or it has no eLIS line. */
	public function onPaid(string $number, string $eventId, CarbonImmutable $at): ?Outcome
	{
		if (! Elis::on()) {
			return null;
		}
		$order = (new Orders)->find($number);
		if ($order === null) {
			return null;    // rule 1 hands that on
		}
		$plan = Plan::for($order);
		if ($plan->lines === []) {
			return null;
		}
		$mode = Elis::mode();
		$out = new Outcome($eventId, self::RULE, 'propose', null, $order->number(),
			array_map(fn (LineView $l) => $l->uuid(), $plan->lines), mode: $mode);

		if ($plan->delivered()) {
			$out = $out->with(kind: 'done');
		} elseif ($plan->blocker !== null) {
			$out = $out->with(kind: 'hand_on', reason: $plan->blocker, detail: $plan->detail);
		} else {
			$out = $out->with(detail: trim($plan->text().' '.implode(' ', $plan->needsPerson)));
			SwopsAction::updateOrCreate(['kind' => 'elis_proposal', 'key' => $order->number(), 'mode' => $mode], [
				'licence_order_id' => $order->order()->id,
				'data' => ['tool' => 'deliver_elis', 'order_number' => $order->number(), 'elis_number' => $plan->number,
					'quantities' => $plan->quantities, 'needs_person' => $plan->needsPerson],
				'occurred_at' => AppTime::of($at),
			]);
			if ($mode === 'alone' && $plan->automatic()) {
				DeliverElisJob::dispatch($order->number())->afterCommit();
			}
		}
		$text = trim("{$out->kind}: ".($out->reason ?? $out->detail));
		$order->addHistory($at, 'rule:'.self::RULE, 'rule', $out->kind === 'hand_on' ? "{$text} (to person)" : $text, mode: $mode);

		return $out;
	}
}
