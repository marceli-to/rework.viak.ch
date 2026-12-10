<?php

declare(strict_types=1);

namespace App\Swops\Intake;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\LicenceOrder;
use App\Swops\Orders\ManagedScope;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * An invoice that becomes paid (card payment, bank sync, by hand) is a payment event `pay:{number}`
 * for each managed licence order on it. Counterpart of the paid events of `_events` in
 * `flow/replay.py`, which the replay reads from RMA (`_paid_time`); live, the app's own status
 * change is the signal. Runs after the commit and only records an inbox row; any failure is
 * reported and never reaches the app's save. Does nothing while Software Ops is disabled.
 */
final class InvoiceObserver
{
	public bool $afterCommit = true;

	public function updated(Invoice $invoice): void
	{
		if (! config('swops.enabled')) {
			return;
		}
		try {
			if (! $invoice->wasChanged('status') || $invoice->status !== InvoiceStatus::Paid) {
				return;
			}
			foreach (LicenceOrder::query()->where('invoice_id', $invoice->id)->get() as $order) {
				if (ManagedScope::isManaged($order)) {
					app(Inbox::class)->record("pay:{$order->number}", 'paid', CarbonImmutable::now(), ['order_number' => (string) $order->number]);
				}
			}
		} catch (Throwable $e) {
			report($e);
		}
	}
}
