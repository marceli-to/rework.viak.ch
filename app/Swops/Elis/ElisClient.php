<?php

declare(strict_types=1);

namespace App\Swops\Elis;

/**
 * McNeel's eLIS warehouse, as far as Software Ops uses it (`.rework/20-elis.md`, *What it can do*).
 * `HttpElisClient` is the real one, `FakeElisClient` everything else (`Elis::real()`). No licence key
 * crosses this boundary: `deliver()` gives the eLIS order id and nothing else of the answer. Every
 * failure is an `ElisError`.
 */
interface ElisClient
{
	/**
	 * `GET /inventory`.
	 *
	 * @return array<string, int> the licences in stock (`valid`) per product id
	 */
	public function inventory(): array;

	/**
	 * `GET /licenses?groupId=&invoiceNumber=`: what eLIS already delivered under one of our order numbers.
	 *
	 * @return array<string, int> licences per product id, returned ones left out; empty for none
	 */
	public function deliveredUnder(string $invoiceNumber): array;

	/**
	 * `POST /orders`: hands licences from the stock to a customer, and eLIS mails them. Not undone by
	 * deleting anything.
	 *
	 * @param  array<string, int>  $quantities  product id => count
	 * @param  array<string, string>  $customer  `email` and what else `toCustomer` takes
	 * @return string the id of the eLIS order
	 */
	public function deliver(array $quantities, array $customer, string $invoiceNumber): string;
}
