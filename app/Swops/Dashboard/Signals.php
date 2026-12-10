<?php

declare(strict_types=1);

namespace App\Swops\Dashboard;

use App\Swops\Models\SwopsAction;
use App\Swops\Models\SwopsAlert;
use App\Swops\Orders\LineStatus;
use App\Swops\Orders\LineView;
use App\Swops\Orders\OrderView;
use App\Swops\Review\HandLines;
use App\Swops\Support\AppTime;
use Carbon\CarbonImmutable;

/**
 * What marks a line as stuck, and which steps Software Ops really did, for one page load: loaded
 * in bulk once and only read afterwards.
 *
 * - **Stuck:** an alert in `swops_alerts` for the line's current status (any mode, any stage); a
 *   line done by hand that is late (`HandLines::among`); or an order that waits on the customer
 *   while its invoice is overdue.
 * - **Done by Software Ops:** a `supplier`, `delivery` or `shipped` action whose mode is not
 *   `shadow`. Without an item it counts for every ComLine line of the order.
 *
 * No Python counterpart.
 */
final class Signals
{
	/**
	 * @param  array<int, array<string, true>>  $alerts  statuses with an alert, by item id
	 * @param  array<string, true>  $late  item uuids of late lines done by hand
	 * @param  array<int, list<array{item: ?int, kind: string}>>  $actions  by order id
	 */
	private function __construct(
		private readonly CarbonImmutable $now,
		private readonly array $alerts,
		private readonly array $late,
		private readonly array $actions,
	) {}

	/** @param  list<OrderView>  $orders */
	public static function load(array $orders, CarbonImmutable $now): self
	{
		$open = array_values(array_filter($orders, fn (OrderView $o) => array_filter($o->lines(), fn (LineView $l) => $l->dispatchedAt() === null) !== []));
		$items = array_merge(...array_map(fn (OrderView $o) => array_map(fn (LineView $l) => $l->item()->id, $o->lines()), $open ?: []));

		$alerts = [];
		foreach (SwopsAlert::whereIn('licence_order_item_id', $items)->get(['licence_order_item_id', 'status']) as $a) {
			$alerts[$a->licence_order_item_id][$a->status] = true;
		}
		$late = [];
		foreach (HandLines::among($open, $now) as $row) {
			$late[$row['item_uuid']] = true;
		}
		$actions = [];
		$ids = array_map(fn (OrderView $o) => $o->order()->id, $orders);
		foreach (SwopsAction::whereIn('licence_order_id', $ids)->where('mode', '!=', 'shadow')->whereIn('kind', ['supplier', 'delivery', 'shipped'])
			->get(['licence_order_id', 'licence_order_item_id', 'kind']) as $a) {
			$actions[$a->licence_order_id][] = ['item' => $a->licence_order_item_id, 'kind' => $a->kind];
		}

		return new self(AppTime::of($now), $alerts, $late, $actions);
	}

	public function now(): CarbonImmutable
	{
		return $this->now;
	}

	/** Not paid, and the invoice's due date is before today; never for a frozen order (e.g. a cancelled invoice). */
	public function overdue(OrderView $o): bool
	{
		$due = $o->order()->invoice?->due_at;

		return ! $o->frozen() && ! $o->isPaid() && $due !== null && $due->format('Y-m-d') < $this->now->format('Y-m-d');
	}

	/** The line waits for the payment: not paid, and nothing is on its way from ComLine (`open`, or `issued` held back). */
	public function waitsOnCustomer(OrderView $o, LineView $l): bool
	{
		return ! $o->isPaid() && in_array(LineStatus::of($o, $l), ['open', 'issued'], true);
	}

	public function stuck(OrderView $o, LineView $l): bool
	{
		if ($l->dispatchedAt() !== null) {
			return false;
		}

		return isset($this->alerts[$l->item()->id][LineStatus::of($o, $l)])
			|| isset($this->late[$l->uuid()])
			|| ($this->waitsOnCustomer($o, $l) && $this->overdue($o));
	}

	/** @return list<string> the steps of the line that Software Ops really did: `ordered`, `delivered` */
	public function byOps(OrderView $o, LineView $l): array
	{
		$steps = [];
		foreach ($this->actions[$o->order()->id] ?? [] as $a) {
			$mine = $a['item'] === null ? $l->supplierPath() === 'comline' : $a['item'] === $l->item()->id;
			if ($mine) {
				$steps[$a['kind'] === 'supplier' ? 'ordered' : 'delivered'] = true;
			}
		}

		return array_values(array_filter(['ordered', 'delivered'], fn (string $s) => isset($steps[$s])));
	}
}
