<?php

declare(strict_types=1);

namespace App\Swops\Elis;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Software Ops delivering an order's eLIS lines on its own, in the mode `alone` ([[ElisRule]] queues
 * it after the payment event committed, so no call that hands out licences runs inside a
 * transaction that can still roll back). **One try**: a delivery is never repeated by code; what
 * went wrong is in the order's history, and the order then waits for the button.
 */
final class DeliverElisJob implements ShouldQueue
{
	use Dispatchable;
	use InteractsWithQueue;
	use Queueable;

	public int $tries = 1;

	/** Longer than three slow calls to eLIS (20 s each), shorter than the queue's `retry_after` (90 s), so a slow run is never picked up twice. */
	public int $timeout = 80;

	public function __construct(public readonly string $number) {}

	public function handle(Deliverer $deliverer): void
	{
		$deliverer->deliver($this->number, null, CarbonImmutable::now());
	}

	/** Killed or failed: nobody knows how far it got, so it is put on record for a person ([[Deliverer::died]]). */
	public function failed(?Throwable $e): void
	{
		app(Deliverer::class)->died($this->number, CarbonImmutable::now());
	}
}
