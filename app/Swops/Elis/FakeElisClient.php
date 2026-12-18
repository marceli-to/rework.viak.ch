<?php

declare(strict_types=1);

namespace App\Swops\Elis;

/**
 * A made-up eLIS warehouse in memory ([[ElisClient]]): what is bound everywhere but production and
 * the sandbox, as the fake accounting system is for Run My Accounts. It behaves as the API is
 * documented: stock goes down with a delivery, an invoice number is taken once, more than the stock
 * is refused. A test sets the public fields. It lives as long as the container, so in local
 * development every request starts with the full stock.
 */
final class FakeElisClient implements ElisClient
{
	/** @var array<string, int> product id => licences in stock (as measured 2026-12-17) */
	public array $stock = ['R90' => 50, 'R90U' => 30, 'R90-E' => 1, 'R90U-E' => 2];

	/** @var array<string, array<string, int>> invoice number => quantities delivered under it */
	public array $orders = [];

	/** @var list<array{quantities: array<string, int>, customer: array<string, string>, invoiceNumber: string}> every `deliver()` that went through */
	public array $calls = [];

	/** The next call fails with this error code, once. */
	public ?string $failNext = null;

	/** The next delivery is made, but its answer is lost (a timeout after eLIS did its work), once. */
	public bool $loseAnswer = false;

	public function inventory(): array
	{
		$this->failIfAsked();

		return $this->stock;
	}

	public function deliveredUnder(string $invoiceNumber): array
	{
		$this->failIfAsked();

		return $this->orders[$invoiceNumber] ?? [];
	}

	public function deliver(array $quantities, array $customer, string $invoiceNumber): string
	{
		$this->failIfAsked();
		if (isset($this->orders[$invoiceNumber])) {
			throw new ElisError('error_data_duplicate_invoice');
		}
		foreach ($quantities as $product => $quantity) {
			if ($quantity < 1 || $quantity > ($this->stock[$product] ?? 0)) {
				throw new ElisError('error_data_invalid_quantity');
			}
		}
		foreach ($quantities as $product => $quantity) {
			$this->stock[$product] -= $quantity;
		}
		ksort($quantities);
		$this->orders[$invoiceNumber] = $quantities;
		$this->calls[] = ['quantities' => $quantities, 'customer' => $customer, 'invoiceNumber' => $invoiceNumber];
		if ($this->loseAnswer) {
			$this->loseAnswer = false;

			throw new ElisError('unreachable');
		}

		return (string) count($this->orders);
	}

	private function failIfAsked(): void
	{
		if ($this->failNext !== null) {
			$error = $this->failNext;
			$this->failNext = null;

			throw new ElisError($error);
		}
	}
}
