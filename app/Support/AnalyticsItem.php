<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Event;
use App\Models\LicenceProduct;
use App\Models\LicenceVariant;

/**
 * One line of an e-commerce event's `items`, the same for every event that
 * carries them ([[19-conversion-tracking]]): `view_item`, `add_to_cart`,
 * `begin_checkout` and `purchase` ([[PurchaseEvent]]).
 *
 * One shape in one place, so that a remarketing list of *viewed but not
 * bought* can match a course by its id: `item_id` is the event's number
 * (`07-120326`), the licence's SKU, or `laptop`. The prices are list prices,
 * net; a code is the `purchase`'s business.
 */
final class AnalyticsItem
{
	/** @return array<string, mixed> */
	public static function course(Event $event, ?string $fee = null): array
	{
		return [
			'item_id' => $event->number(),
			'item_name' => (string) $event->course->title,
			'item_category' => 'Kurs',
			'price' => (float) ($fee ?? $event->fee()),
			'quantity' => 1,
		];
	}

	/** @return array<string, mixed> */
	public static function laptop(string $fee): array
	{
		return [
			'item_id' => 'laptop',
			'item_name' => 'Laptop-Miete',
			'item_category' => 'Laptop',
			'price' => (float) $fee,
			'quantity' => 1,
		];
	}

	/** @return array<string, mixed> */
	public static function licence(LicenceVariant $variant, int $quantity = 1): array
	{
		return [
			'item_id' => (string) $variant->sku,
			'item_name' => trim($variant->product->title.' '.$variant->title),
			'item_category' => 'Lizenz',
			'price' => (float) $variant->price,
			'quantity' => $quantity,
		];
	}

	/**
	 * The listed licences of a page's products, for its `view_item`: the
	 * software's licence page and its Angebot, which both sell them.
	 *
	 * @param  iterable<LicenceProduct>  $products  with their variants loaded
	 * @return list<array<string, mixed>>
	 */
	public static function licences(iterable $products): array
	{
		$items = [];

		foreach ($products as $product) {
			foreach ($product->variants->where('listed', true) as $variant) {
				$items[] = self::licence($variant->setRelation('product', $product));
			}
		}

		return $items;
	}

	/**
	 * A page's `view_item`, pushed as the page renders: no value, since a
	 * course page lists several dates and a software page several licences,
	 * and none of them is *the* one viewed.
	 *
	 * @param  list<array<string, mixed>>  $items
	 * @return array<string, mixed>|null null when the page offers nothing to buy
	 */
	public static function viewItem(array $items): ?array
	{
		return $items === [] ? null : [
			'event' => 'view_item',
			'ecommerce' => ['currency' => 'CHF', 'items' => $items],
		];
	}
}
