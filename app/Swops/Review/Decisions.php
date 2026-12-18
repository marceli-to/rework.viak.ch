<?php

declare(strict_types=1);

namespace App\Swops\Review;

use App\Models\LicenceOrder;
use App\Swops\Elis\Elis;
use App\Swops\Elis\ElisRule;
use App\Swops\Models\SwopsAction;
use App\Swops\Models\SwopsOutcome;
use App\Swops\Orders\LineStatus;
use App\Swops\Orders\LineView;
use App\Swops\Orders\Orders;
use App\Swops\Support\AppTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Software Ops' decisions per order line and step, read from `swops_outcomes` and `swops_actions`.
 * No Python counterpart. How an entry is built:
 *
 * 1. Each outcome row (by `time`, then `id`) gives an entry for each of its item uuids, or one entry
 *    with no item when the list is empty. The `other_supply_path` follow-up lists rule 1's ComLine
 *    lines (as in the reference), but it is about the order's lines on other supply paths, so its
 *    entries go to those lines.
 * 2. The actions of a row are the `swops_actions` of its order with the same mode, `occurred_at`
 *    equal to the row's `time`, and no item or the line's item (a uuid that is no line takes only the no-item ones). A `follow_up` row and a row without a rule (a person event) have none, an action belongs to the first row that takes it, and a
 *    `label` action is skipped. A `handover` has no item, so it belongs to the first row with the same
 *    reason (`data.reason`), one per row, not to the first row of the order. Each action gives its own entry; a row without actions gives one
 *    bare entry.
 * 3. The step of an action: `supplier` is `ordered`; `update` is `confirmed` (outcome `received`) or
 *    `issued`; `delivery` and `shipped` are `delivered`; `handover` has the bare step; `invoice_upload` none.
 *    Rule 6 (eLIS): `elis_proposal` and `elis_delivery` are `approval`, `elis_mail` is `delivered`.
 * 4. The bare step: rule 1 `ordered`, rule 2 `confirmed`, rule 3 `issued`, rule 6 `approval`; rule 0 with reason
 *    `deadline_<status>` the status after it; the event `person_ordered` `ordered`, `person_delivered`
 *    `delivered`; otherwise none (also `person_undelivered`, the tick taken off).
 * 5. `effective`: an `update` action is (it is ComLine's real report); any other action is unless the
 *    mode is `shadow`; a bare entry only for the person events (`person_undelivered` included).
 * 6. `realAt` only for a non-effective `supplier` (the line's `supplier_ordered_at`), `delivery` or
 *    `shipped` (the line's `dispatchedAt()`) action; null while the real step is missing.
 */
final class Decisions
{
	/** @return list<Entry> */
	public function forOrder(LicenceOrder $order): array
	{
		return $this->entries(SwopsOutcome::where('order_number', $order->number)->orderBy('time')->orderBy('id')->get());
	}

	/** @return list<Entry> */
	public function between(CarbonImmutable $from, CarbonImmutable $to): array
	{
		return $this->entries(SwopsOutcome::whereBetween('time', [AppTime::of($from), AppTime::of($to)])->orderBy('time')->orderBy('id')->get());
	}

	/** @return array<string, array<string, int>> outcome rows per `"rule {n}"` or `"person"`, then per kind */
	public function counts(CarbonImmutable $from, CarbonImmutable $to): array
	{
		$counts = [];
		foreach (SwopsOutcome::whereBetween('time', [AppTime::of($from), AppTime::of($to)])->get() as $o) {
			$key = $o->rule === null ? 'person' : "rule {$o->rule}";
			$counts[$key][$o->kind] = ($counts[$key][$o->kind] ?? 0) + 1;
		}
		ksort($counts);

		return $counts;
	}

	/**
	 * @param  Collection<int, SwopsOutcome>  $outcomes
	 * @return list<Entry>
	 */
	private function entries(Collection $outcomes): array
	{
		$orders = Orders::readOnly();
		$ids = LicenceOrder::whereIn('number', $outcomes->pluck('order_number')->filter()->unique())->pluck('id', 'number');
		$actions = SwopsAction::whereIn('licence_order_id', $ids->values())->where('kind', '!=', 'label')->orderBy('id')->get()->groupBy('licence_order_id');
		$entries = [];
		$claimed = [];    // an action belongs to the first rule row that finds it
		foreach ($outcomes as $o) {
			$mine = $o->kind === 'follow_up' || $o->rule === null ? collect() : ($actions[$ids[$o->order_number] ?? 0] ?? collect())
				->filter(fn (SwopsAction $a) => ! isset($claimed[$a->id]) && $a->mode === $o->mode && $a->occurred_at?->getTimestamp() === $o->time->getTimestamp());
			// a handover has no item, so it goes by reason: the first unclaimed one with the row's reason
			$handover = $mine->first(fn (SwopsAction $a) => $a->kind === 'handover' && ($a->data['reason'] ?? null) === $o->reason);
			$mine = $mine->filter(fn (SwopsAction $a) => $a->kind !== 'handover' || $a === $handover);
			$view = $o->order_number === null ? null : $orders->find($o->order_number);
			$uuids = $o->kind === 'follow_up' && $o->reason === 'other_supply_path' && $view !== null
				? array_values(array_map(fn (LineView $l) => $l->uuid(),
					array_filter($view->lines(), fn (LineView $l) => ! in_array($l->supplierPath(), Elis::ownPaths(), true))))
				: (array) $o->item_uuids;
			foreach ($uuids ?: [null] as $uuid) {
				$line = $uuid === null ? null : $view?->line($uuid);
				$own = $mine->filter(fn (SwopsAction $a) => $a->licence_order_item_id === null || $uuid === null || $a->licence_order_item_id === $line?->item()->id);
				foreach ($own->isEmpty() ? [null] : $own as $action) {
					$entries[] = $this->entry($o, $uuid, $action, $line);
					if ($action !== null) {
						$claimed[$action->id] = true;
					}
				}
			}
		}

		return $entries;
	}

	private function entry(SwopsOutcome $o, ?string $uuid, ?SwopsAction $action, ?LineView $line): Entry
	{
		$bare = $this->bareStep($o);
		$step = $action === null ? $bare : match ($action->kind) {
			'supplier' => 'ordered',
			'update' => match ($action->data['outcome'] ?? null) {
				'received' => 'confirmed',
				'issued' => 'issued',
				default => null,
			},
			'delivery', 'shipped', 'elis_mail' => 'delivered',
			'elis_proposal', 'elis_delivery' => 'approval',
			'handover' => $bare,
			default => null,
		};
		$effective = match (true) {
			$action === null => in_array($o->event_type, ['person_ordered', 'person_delivered', 'person_undelivered'], true),
			$action->kind === 'update' => true,
			default => $o->mode !== 'shadow',
		};
		$realAt = null;
		if ($action !== null && ! $effective && $line !== null) {
			$realAt = match ($action->kind) {
				'supplier' => $line->state()->supplier_ordered_at,
				'delivery', 'shipped' => $line->dispatchedAt(),
				default => null,
			};
		}

		return new Entry(
			moment: CarbonImmutable::instance($o->time),
			rule: $o->rule,
			kind: $o->kind,
			reason: $o->reason,
			route: $o->route,
			mode: $o->mode,
			eventType: $o->event_type,
			eventId: $o->event_id,
			orderNumber: $o->order_number,
			itemUuid: $uuid,
			step: $step,
			effective: $effective,
			action: $action === null ? null : ['kind' => $action->kind, 'to' => $action->to, 'subject' => $action->subject, 'body' => $action->body, 'data' => $action->data],
			realAt: $realAt === null ? null : CarbonImmutable::instance($realAt),
			detail: filled($o->detail) ? $o->detail : null,
		);
	}

	private function bareStep(SwopsOutcome $o): ?string
	{
		if (str_starts_with((string) $o->reason, 'deadline_') && $o->rule === 0) {
			$next = array_search(substr($o->reason, 9), LineStatus::STATUSES, true);

			return $next === false ? null : (LineStatus::STATUSES[$next + 1] ?? null);
		}

		return match (true) {
			$o->rule === 1 => 'ordered',
			$o->rule === 2 => 'confirmed',
			$o->rule === 3 => 'issued',
			$o->rule === ElisRule::RULE => 'approval',
			$o->event_type === 'person_ordered' => 'ordered',
			$o->event_type === 'person_delivered' => 'delivered',
			default => null,
		};
	}
}
