<?php

declare(strict_types=1);

namespace App\Swops\Review;

use App\Swops\Domain\Deadlines;
use App\Swops\Orders\LineStatus;
use App\Swops\Orders\Orders;
use App\Swops\Orders\OrderView;
use Carbon\CarbonImmutable;

/**
 * The lines done by hand that are late: paid lines on a supply path Software Ops does not run yet
 * (eLIS, Epic, Avangate, direct; no ComLine, no free line) that nobody ticked "Versendet" within the
 * deadline of their path (`swops.by_hand_deadlines`, counted from the order's payment, `paid_at`).
 * Read-only: it writes no row, raises no alarm and hands nothing over. No Python counterpart.
 */
final class HandLines
{
	/**
	 * Late lines at `$now` among the managed outstanding orders, by order number.
	 *
	 * @return list<array{order_number: string, item_uuid: string, title: string, supplier_path: string, paid_at: CarbonImmutable}>
	 */
	public function late(CarbonImmutable $now): array
	{
		return self::among(Orders::readOnly()->managedOutstanding(), $now);
	}

	/**
	 * Late lines at `$now` among `$orders`, in their order; for callers that already hold the views.
	 *
	 * @param  iterable<OrderView>  $orders
	 * @return list<array{order_number: string, item_uuid: string, title: string, supplier_path: string, paid_at: CarbonImmutable}>
	 */
	public static function among(iterable $orders, CarbonImmutable $now): array
	{
		$late = [];
		foreach ($orders as $order) {
			foreach ($order->lines() as $line) {
				$path = $line->supplierPath();
				if ($path === null || $path === 'comline' || LineStatus::of($order, $line) !== 'paid') {
					continue;
				}
				$paidAt = LineStatus::since($order, $line);
				if ($paidAt !== null && Deadlines::passed($paidAt, $now, config("swops.by_hand_deadlines.{$path}"))) {
					$late[] = ['order_number' => $order->number(), 'item_uuid' => $line->uuid(), 'title' => $line->title(),
						'supplier_path' => $path, 'paid_at' => $paidAt];
				}
			}
		}

		return $late;
	}
}
