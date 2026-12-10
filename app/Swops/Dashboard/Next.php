<?php

declare(strict_types=1);

namespace App\Swops\Dashboard;

use Carbon\CarbonImmutable;

/**
 * An order's next step on the dashboard: whose turn it is (`Kunde`, `Team`, `ComLine`), a short
 * text for the list, one sentence of context for the order page, and whether it hangs. `since` is
 * when the line entered its state; `deliveredAt` is set once every line is delivered. No Python
 * counterpart.
 */
final readonly class Next
{
	public function __construct(
		public ?string $who,
		public string $text,
		public ?string $context,
		public bool $stuck,
		public int $more,
		public ?CarbonImmutable $since,
		public ?CarbonImmutable $deliveredAt,
	) {}

	public function done(): bool
	{
		return $this->deliveredAt !== null;
	}
}
