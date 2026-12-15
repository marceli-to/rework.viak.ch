<?php

declare(strict_types=1);

namespace App\Swops\Intake;

use App\Events\LicenceOrderPlaced;
use App\Swops\Orders\ManagedScope;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Throwable;

/**
 * A free order (no invoice, #35) is paid when placed, so its placing is the payment event
 * `pay:{number}`. Counterpart of the paid events of `_events` in `flow/replay.py`; a priced order is
 * paid through its invoice (`InvoiceObserver`). Runs after the commit and only records an inbox row;
 * any failure is reported and never reaches the app's checkout. Does nothing while Software Ops is
 * disabled.
 */
final class RecordFreeOrderPayment implements ShouldHandleEventsAfterCommit
{
	public function handle(LicenceOrderPlaced $placed): void
	{
		if (! config('swops.enabled')) {
			return;
		}
		try {
			$order = $placed->order;
			if (! ManagedScope::isManaged($order) || $order->payment() !== 'free') {
				return;
			}
			app(Inbox::class)->record("pay:{$order->number}", 'paid', CarbonImmutable::now(), ['order_number' => (string) $order->number]);
		} catch (Throwable $e) {
			report($e);
		}
	}
}
