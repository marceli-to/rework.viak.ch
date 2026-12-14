<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Checkout;
use App\Models\LicenceOrder;

/**
 * The `purchase` event for Google's dataLayer ([[11-tracking]], step 2).
 *
 * Built from the basket the server priced at *Bestellen*, never in the
 * browser, and pushed **once** by the confirmation page ([[CheckoutSession]]).
 * It replaces what Google Ads counted until now: every form on the site, a
 * login as much as a booking, at a flat CHF 100.
 *
 * - `value` is **net after the code, without VAT**: courses carry none,
 *   laptops and licences do, so net is the number that compares.
 * - `transaction_id` is the checkout's uuid, or the licence order's when the
 *   basket held licences only; Google drops a second push with the same id.
 * - The item prices are list prices; what the code took off is in `value`
 *   and named in `coupon`.
 */
final class PurchaseEvent
{
	/** @return array<string, mixed>|null null when nothing was sold for money (a free demo licence) */
	public static function from(Basket $basket, ?Checkout $checkout, ?LicenceOrder $order): ?array
	{
		$value = bcadd(
			bcsub($basket->net(), $basket->discount, 2),
			bcsub($basket->licenceNet(), $basket->licenceDiscount(), 2),
			2,
		);

		$id = $checkout?->uuid ?? $order?->uuid;

		if ($id === null || bccomp($value, '0.00', 2) <= 0) {
			return null;
		}

		$items = [];

		foreach ($basket->items as $item) {
			$items[] = [
				'item_id' => $item->event->number(),
				'item_name' => (string) $item->event->course->title,
				'item_category' => 'Kurs',
				'price' => (float) $item->courseFee,
				'quantity' => 1,
			];

			if ($item->rental) {
				$items[] = [
					'item_id' => 'laptop',
					'item_name' => 'Laptop-Miete',
					'item_category' => 'Laptop',
					'price' => (float) $item->rentalFee,
					'quantity' => 1,
				];
			}
		}

		foreach ($basket->licences as $line) {
			$items[] = [
				'item_id' => (string) $line->variant->sku,
				'item_name' => trim($line->variant->product->title.' '.$line->variant->title),
				'item_category' => 'Lizenz',
				'price' => (float) $line->variant->price,
				'quantity' => $line->quantity,
			];
		}

		$ecommerce = [
			'transaction_id' => $id,
			'value' => (float) $value,
			'currency' => 'CHF',
			'items' => $items,
		];

		if ($basket->discountCode !== null) {
			$ecommerce['coupon'] = $basket->discountCode->code;
		}

		return ['event' => 'purchase', 'ecommerce' => $ecommerce];
	}
}
