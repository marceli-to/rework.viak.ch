<?php

declare(strict_types=1);

namespace App\Swops\Dashboard;

use App\Swops\Orders\OrderView;

/**
 * One order in the list: its view, its next step and its groups (`offen`, `erledigt`, `haengt`,
 * `zahlung`, `lieferant`). No Python counterpart.
 */
final readonly class Row
{
	/** @param  list<string>  $groups */
	public function __construct(
		public OrderView $order,
		public Next $next,
		public array $groups,
	) {}

	/** The town of the invoice address given with the order, else the account's. */
	public function city(): string
	{
		return (string) ($this->order->order()->invoice_address['city'] ?? $this->order->order()->user?->city ?? '');
	}

	public function total(): float
	{
		return (float) ($this->order->grandTotal() ?? 0);
	}
}
