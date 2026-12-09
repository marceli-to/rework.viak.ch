<?php

declare(strict_types=1);

namespace App\Swops\Tools;

use App\Swops\Orders\Orders;
use Carbon\CarbonImmutable;

/**
 * One run of rule tools: the moment the effects are dated with, who acts (`rule:<n>` or `person`),
 * the mode, the mail counters of the limits and a fresh order identity map. Port of the session
 * state of `core/standin.py` (`moment`, `counters`, `order()`) and of `Ctx` in `core/tools.py`.
 */
final class Session
{
	/** @param  array<string, int>  $counters */
	public function __construct(
		public CarbonImmutable $moment,
		public string $actor,
		public string $mode,
		public array $counters,
		public Orders $orders,
	) {}

	public static function start(CarbonImmutable $moment, string $actor): self
	{
		return new self($moment, $actor, (string) config('swops.mode'), [], new Orders);
	}
}
