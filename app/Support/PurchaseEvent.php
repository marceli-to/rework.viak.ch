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
 *   and named in `coupon`. The items are [[AnalyticsItem]]'s, as every
 *   e-commerce event's.
 * - **Enhanced conversions** ([[19-conversion-tracking]], decided
 *   2026-12-17): `user_data.sha256_email_address`, the buyer's address
 *   normalised and hashed **here**, so the plain address never sits in
 *   `dataLayer` where every tag of the container could read it. Google's tags
 *   send it only with `ad_user_data` granted.
 */
final class PurchaseEvent
{
	/**
	 * @param  string|null  $email  the buyer's, hashed here for enhanced conversions
	 * @return array<string, mixed>|null null when nothing was sold for money (a free demo licence)
	 */
	public static function from(Basket $basket, ?Checkout $checkout, ?LicenceOrder $order, ?string $email = null): ?array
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
			$items[] = AnalyticsItem::course($item->event, $item->courseFee);

			if ($item->rental) {
				$items[] = AnalyticsItem::laptop($item->rentalFee);
			}
		}

		foreach ($basket->licences as $line) {
			$items[] = AnalyticsItem::licence($line->variant, $line->quantity);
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

		$event = ['event' => 'purchase', 'ecommerce' => $ecommerce];

		if ($email !== null && ($hash = self::hashEmail($email)) !== null) {
			$event['user_data'] = ['sha256_email_address' => $hash];
		}

		return $event;
	}

	/**
	 * The buyer's address for enhanced conversions, as Google normalises it
	 * before hashing: trimmed and lower-cased, and for `gmail.com` and
	 * `googlemail.com` without the dots before the `@`. Then SHA-256, hex.
	 */
	public static function hashEmail(string $email): ?string
	{
		$email = mb_strtolower(trim($email));

		if (! str_contains($email, '@')) {
			return null;
		}

		[$local, $domain] = explode('@', $email, 2);

		if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
			$email = str_replace('.', '', $local).'@'.$domain;
		}

		return hash('sha256', $email);
	}
}
