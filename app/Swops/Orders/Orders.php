<?php

declare(strict_types=1);

namespace App\Swops\Orders;

use App\Models\LicenceOrder;
use App\Swops\Domain\ShopNumber;
use App\Swops\Models\SwopsLine;
use App\Swops\Models\SwopsOrder;

/**
 * Repository of order views with an identity map (one instance per order number and session), so
 * every tool call of a session sees the same objects. Port of `order()` and the order lookups of
 * `core/standin.py`. `SwopsOrder` and `SwopsLine` rows are created on first load.
 */
final class Orders
{
	/** @var array<int, OrderView> */
	private array $views = [];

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
		$since = ManagedScope::since();
		if ($since === null) {
			return [];
		}
		$open = [];
		$orders = LicenceOrder::query()->outstanding()->whereNull('shop_order_id')->where('created_at', '>=', $since)
			->with(['user', 'invoice', 'items.variant'])->orderBy('number')->get();
		foreach ($orders as $order) {
			$view = $this->views[ShopNumber::normalize($order->number)] ??= $this->view($order);
			if (! $view->frozen() && array_filter($view->comlineLines(), fn (LineView $l) => $l->dispatchedAt() === null) !== []) {
				$open[] = $view;
			}
		}

		return $open;
	}

	public function forget(): void
	{
		$this->views = [];
	}

	private function load(int $n): ?LicenceOrder
	{
		return LicenceOrder::query()->with(['user', 'invoice', 'items.variant'])->where('number', ShopNumber::pad($n))->first();
	}

	private function view(LicenceOrder $order): OrderView
	{
		$state = SwopsOrder::firstOrCreate(['licence_order_id' => $order->id]);
		$lines = $order->items->map(fn ($item) => new LineView($item, SwopsLine::firstOrCreate(['licence_order_item_id' => $item->id])))->all();

		return new OrderView($order, $state, array_values($lines));
	}
}
