<?php

declare(strict_types=1);

namespace App\Swops\Orders;

use App\Models\LicenceOrder;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Which app orders Software Ops manages: those placed in the app (no `shop_order_id`) at or after
 * `swops.managed_since`. With no cutoff configured nothing is managed. The same cutoff decides which
 * stored mails carry events (`MailIntake`). No Python counterpart; the reference harness only sees
 * staging orders.
 */
final class ManagedScope
{
	/** The cutoff `swops.managed_since`, read in app time; null when it is not set. */
	public static function since(): ?CarbonImmutable
	{
		$since = config('swops.managed_since');

		return blank($since) ? null : CarbonImmutable::parse((string) $since, config('app.timezone'));
	}

	/** `$at` is at or after the cutoff. With no cutoff nothing is in scope. */
	public static function covers(?CarbonInterface $at): bool
	{
		$since = self::since();

		return $since !== null && $at !== null && CarbonImmutable::instance($at)->greaterThanOrEqualTo($since);
	}

	public static function isManaged(LicenceOrder $order): bool
	{
		return $order->shop_order_id === null && self::covers($order->created_at);
	}
}
