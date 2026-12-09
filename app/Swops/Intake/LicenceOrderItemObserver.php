<?php

declare(strict_types=1);

namespace App\Swops\Intake;

use App\Models\LicenceOrderItem;
use App\Swops\Models\SwopsLine;
use App\Swops\Orders\LineView;
use App\Swops\Orders\ManagedScope;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * The app's "Versendet" tick on a ComLine line of a managed order is a person's delivery,
 * `person_delivered:{number}:{item uuid}`. Counterpart of the `person_delivered` events of `_events`
 * in `flow/replay.py` (`real_deliveries`), per line; like `_person`, only ComLine lines that are not
 * free lines count, so other lines record nothing. Taking the tick off and setting it again is the
 * same event. Runs after the commit and only records an inbox row; any failure is reported and
 * never reaches the app's save. Does nothing while Software Ops is disabled.
 */
final class LicenceOrderItemObserver
{
	public bool $afterCommit = true;

	public function updated(LicenceOrderItem $item): void
	{
		if (! config('swops.enabled')) {
			return;
		}
		try {
			// `getPrevious()`, not `getOriginal()`: after the commit the original is already the new value
			$previous = $item->getPrevious();
			if (! array_key_exists('dispatched_at', $previous) || $previous['dispatched_at'] !== null || $item->dispatched_at === null) {
				return;
			}
			$order = $item->order;
			if ($order === null || ! ManagedScope::isManaged($order)) {
				return;
			}
			$line = new LineView($item, new SwopsLine);    // only the supply path is read: no swops row is created
			if ($line->supplierPath() !== 'comline' || $line->freeLine()) {
				return;
			}
			app(Inbox::class)->record("person_delivered:{$order->number}:{$item->uuid}", 'person_delivered', CarbonImmutable::now(),
				['order_number' => (string) $order->number, 'item_uuid' => (string) $item->uuid]);
		} catch (Throwable $e) {
			report($e);
		}
	}
}
