<?php

declare(strict_types=1);

namespace App\Swops\Orders;

use App\Models\LicenceOrder;
use App\Swops\Domain\ShopNumber;
use App\Swops\Models\SwopsLine;
use App\Swops\Models\SwopsOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Repository of order views with an identity map (one instance per order number and session), so
 * every tool call of a session sees the same objects. Port of `order()` and the order lookups of
 * `core/standin.py`. A missing `SwopsOrder` or `SwopsLine` row is created on first load, which only
 * the processor does (`new Orders`, through its session); the read side (the report, `HandLines`,
 * `Decisions`, the dashboard) uses `Orders::readOnly()`, which gives unsaved defaults and never
 * writes, so a read cannot race the processor for a row.
 */
final class Orders
{
	/** @var array<int, OrderView> */
	private array $views = [];

	public function __construct(private readonly bool $writes = true) {}

	/** Views that never write: a missing swops row is an unsaved default. */
	public static function readOnly(): self
	{
		return new self(writes: false);
	}

	/** A managed order by its five- or six-digit number. */
	public function find(string|int $number): ?OrderView
	{
		$n = ShopNumber::normalize($number);
		if (isset($this->views[$n])) {
			return $this->views[$n];
		}
		$order = $this->load($n);

		return $order !== null && ManagedScope::isManaged($order) ? $this->views[$n] = $this->view($order) : null;
	}

	/** Any app order, managed or not. */
	public function exists(string|int $number): bool
	{
		return $this->load(ShopNumber::normalize($number)) !== null;
	}

	/**
	 * Managed orders that are not frozen and still have a ComLine line not delivered, by number.
	 *
	 * @return list<OrderView>
	 */
	public function managedOpen(): array
	{
		return array_values(array_filter($this->managedOutstanding(),
			fn (OrderView $view) => array_filter($view->comlineLines(), fn (LineView $l) => $l->dispatchedAt() === null) !== []));
	}

	/**
	 * Managed orders that are not cancelled, still have an undispatched item and are not frozen, by
	 * number, whatever their supply paths.
	 *
	 * @return list<OrderView>
	 */
	public function managedOutstanding(): array
	{
		$query = self::managedQuery();
		if ($query === null) {
			return [];
		}

		return array_values(array_filter($this->views($query->outstanding()->orderBy('number')->get()),
			fn (OrderView $view) => ! $view->frozen()));
	}

	/**
	 * Every managed order that is not cancelled, outstanding or dispatched, frozen ones included,
	 * newest number first.
	 *
	 * @return list<OrderView>
	 */
	public function managed(): array
	{
		return $this->views(self::managedQuery()?->whereNull('cancelled_at')->orderByDesc('number')->get() ?? new Collection);
	}

	public function forget(): void
	{
		$this->views = [];
	}

	/** @return Builder<LicenceOrder>|null the orders placed in the app since the cutover; null without one */
	private static function managedQuery(): ?Builder
	{
		$since = ManagedScope::since();

		return $since === null ? null : LicenceOrder::query()->whereNull('shop_order_id')
			->where('created_at', '>=', $since)->with(['user', 'invoice', 'items.variant']);
	}

	private function load(int $n): ?LicenceOrder
	{
		return LicenceOrder::query()->with(['user', 'invoice', 'items.variant'])->where('number', ShopNumber::pad($n))->first();
	}

	/**
	 * The views of `$orders`, in their order. The swops rows of orders not yet in the identity map
	 * are loaded with one query per table.
	 *
	 * @param  Collection<int, LicenceOrder>  $orders
	 * @return list<OrderView>
	 */
	private function views(Collection $orders): array
	{
		$new = $orders->reject(fn (LicenceOrder $o) => isset($this->views[ShopNumber::normalize($o->number)]));
		$states = SwopsOrder::whereIn('licence_order_id', $new->pluck('id'))->get()->keyBy('licence_order_id');
		$lines = SwopsLine::whereIn('licence_order_item_id', $new->flatMap(fn (LicenceOrder $o) => $o->items->pluck('id')))
			->get()->keyBy('licence_order_item_id');

		return $orders->map(fn (LicenceOrder $o) => $this->views[ShopNumber::normalize($o->number)]
			??= $this->view($o, $states->all(), $lines->all()))->values()->all();
	}

	/**
	 * @param  array<int, SwopsOrder>|null  $states  preloaded rows by order id, null when not preloaded
	 * @param  array<int, SwopsLine>|null  $lines  preloaded rows by item id, null when not preloaded
	 */
	private function view(LicenceOrder $order, ?array $states = null, ?array $lines = null): OrderView
	{
		$state = $states[$order->id] ?? $this->row(SwopsOrder::class, ['licence_order_id' => $order->id], $states !== null);
		$views = $order->items->map(fn ($item) => new LineView($item,
			$lines[$item->id] ?? $this->row(SwopsLine::class, ['licence_order_item_id' => $item->id], $lines !== null)))->all();

		return new OrderView($order, $state, array_values($views));
	}

	/**
	 * The row for `$key`: created if missing, or, read only, an unsaved default. `$absent`: the bulk
	 * load already found no row, so read only needs no lookup.
	 *
	 * @template T of SwopsOrder|SwopsLine
	 *
	 * @param  class-string<T>  $model
	 * @param  array<string, int>  $key
	 * @return T
	 */
	private function row(string $model, array $key, bool $absent = false): SwopsOrder|SwopsLine
	{
		return match (true) {
			$this->writes => $model::firstOrCreate($key),
			$absent => new $model($key),
			default => $model::firstOrNew($key),
		};
	}
}
