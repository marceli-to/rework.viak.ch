<?php

declare(strict_types=1);

namespace App\Swops\Orders;

use Carbon\CarbonImmutable;

/**
 * The status of an order line, derived from the fields the operations set. Port of
 * `core/status.py` (`line_status`, `status_since`); `delivered` reads the app's dispatch tick or
 * Software Ops' own shipped mark, `paid` reads `swops_orders.paid_at`.
 */
final class LineStatus
{
	public const STATUSES = ['open', 'paid', 'ordered', 'confirmed', 'issued', 'delivered'];

	public static function of(OrderView $order, LineView $line): string
	{
		$a = $line->state();

		return match (true) {
			$line->dispatchedAt() !== null => 'delivered',
			$a->issued_at !== null => 'issued',   // R77: licence data alone is not "issued"
			$a->confirmed_at !== null || filled($a->supplier_order_no) => 'confirmed',
			$a->supplier_ordered_at !== null => 'ordered',
			$order->payment() === 'paid' => 'paid',
			default => 'open',
		};
	}

	/** The timestamp that belongs to the current status; null when the status came from a field without one. */
	public static function since(OrderView $order, LineView $line): ?CarbonImmutable
	{
		$a = $line->state();
		$at = match (self::of($order, $line)) {
			'delivered' => $line->dispatchedAt(),
			'issued' => $a->issued_at,
			'confirmed' => $a->confirmed_at,
			'ordered' => $a->supplier_ordered_at,
			'paid' => $order->state()->paid_at,
			'open' => $order->date(),
		};

		return $at === null ? null : CarbonImmutable::instance($at);
	}
}
