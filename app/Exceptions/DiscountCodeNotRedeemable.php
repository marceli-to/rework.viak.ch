<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * A code was typed in and will not apply ([[06-bookings]]).
 *
 * Exists so the customer is told. Legacy's `Discount::apply()` returned `FALSE`
 * on failure and `Booking::create()` wrote that into `discount_amount`, where
 * PHP made it 0 — so an expired code showed a discounted basket, charged full
 * price, and said nothing. Silence is the bug; this is the fix.
 */
class DiscountCodeNotRedeemable extends RuntimeException
{
	// Not `$code`: Exception already has one, and it is an int.
	// German, because the customer reads it: the basket and the payment step
	// show it as it comes (it was English until 2026-12-14).
	public function __construct(public readonly string $discountCode, ?string $message = null)
	{
		parent::__construct($message ?? "Der Gutschein-Code {$discountCode} ist ungültig, abgelaufen oder bereits eingelöst.");
	}

	/** A valid code with nothing in the basket it is for ([[PriceBasket]]). */
	public static function nothingCovered(string $discountCode): self
	{
		return new self($discountCode, "Der Gutschein-Code {$discountCode} gilt für keinen Artikel im Warenkorb.");
	}
}
