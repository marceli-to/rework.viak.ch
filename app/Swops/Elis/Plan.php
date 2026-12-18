<?php

declare(strict_types=1);

namespace App\Swops\Elis;

use App\Swops\Orders\LineView;
use App\Swops\Orders\OrderView;

/**
 * What an order would get out of the eLIS warehouse, and what stands in the way, read from the
 * order alone (no call to eLIS: stock and what eLIS already holds are [[Deliverer]]'s checks).
 *
 * All eLIS lines of an order are one delivery or none. Two kinds of obstacle:
 *
 * - **`blocker`**: nobody delivers through Software Ops, the button included. The first that
 *   applies: `elis_no_lines`, `frozen`, `elis_partly_ticked` (a person finishes it in the eLIS app),
 *   `elis_unmapped` (an article without an eLIS product, the Lab licences), `no_delivery_address`.
 * - **`needsPerson`**: Software Ops does not deliver on its own, the button does: `elis_unpaid`,
 *   `elis_above_quantity` (more than `swops.elis.max_quantity` licences), `elis_edu` (a person
 *   checks the student status).
 *
 * **`number`** is what the delivery goes under in eLIS (its `invoiceNumber`, taken once per
 * warehouse): the order's invoice number, as the team types it in the eLIS app (seen 2026-12-18:
 * 000617 for order 013169), else the order number, for a free order has no invoice.
 *
 * No Python counterpart.
 */
final readonly class Plan
{
	/**
	 * @param  list<LineView>  $lines  the order's eLIS lines
	 * @param  array<string, int>  $quantities  eLIS product id => licences, sorted by product
	 * @param  list<string>  $needsPerson
	 */
	private function __construct(
		public array $lines,
		public array $quantities,
		public ?string $blocker,
		public string $detail,
		public array $needsPerson,
		private bool $delivered,
		public string $number,
	) {}

	public static function for(OrderView $o): self
	{
		$lines = $o->elisLines();
		$quantities = [];
		$unmapped = [];
		$edu = false;
		foreach ($lines as $line) {
			$product = Elis::product($line->sku());
			if ($product === null) {
				$unmapped[] = $line->sku() ?? $line->title();

				continue;
			}
			$quantities[$product] = ($quantities[$product] ?? 0) + $line->quantity();
			$edu = $edu || Elis::personOnly($product) || $line->education();
		}
		ksort($quantities);
		$ticked = count(array_filter($lines, fn (LineView $l) => $l->item()->dispatched_at !== null));
		$delivered = $lines !== [] && ($o->state()->elis_delivered_at !== null || $ticked === count($lines));

		[$blocker, $detail] = match (true) {
			$lines === [] => ['elis_no_lines', ''],
			$delivered => [null, ''],
			$o->frozen() => ['frozen', ''],
			$ticked > 0 => ['elis_partly_ticked', "{$ticked} von ".count($lines)],
			$unmapped !== [] => ['elis_unmapped', implode(', ', $unmapped)],
			$o->deliveryEmail() === null => ['no_delivery_address', ''],
			default => [null, ''],
		};

		$needsPerson = array_keys(array_filter([
			'elis_unpaid' => ! $o->isPaid(),
			'elis_above_quantity' => array_sum($quantities) > (int) config('swops.elis.max_quantity'),
			'elis_edu' => $edu,
		]));

		$number = (string) ($o->order()->invoice?->number ?: $o->number());

		return new self($lines, $quantities, $blocker, $detail, $needsPerson, $delivered, $number);
	}

	/** The licences of the whole delivery. */
	public function total(): int
	{
		return array_sum($this->quantities);
	}

	/** Already out: eLIS delivered it through Software Ops, or a person ticked every eLIS line. */
	public function delivered(): bool
	{
		return $this->delivered;
	}

	/** The button can deliver it (stock permitting). */
	public function deliverable(): bool
	{
		return ! $this->delivered && $this->blocker === null;
	}

	/** Software Ops may deliver it without a person, once its mode is `alone`. */
	public function automatic(): bool
	{
		return $this->deliverable() && $this->needsPerson === [];
	}

	/** "1× R90, 5× R90U" */
	public function text(): string
	{
		return implode(', ', array_map(fn (string $product, int $n) => "{$n}× {$product}", array_keys($this->quantities), $this->quantities));
	}
}
