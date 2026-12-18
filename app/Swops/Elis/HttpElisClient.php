<?php

declare(strict_types=1);

namespace App\Swops\Elis;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * eLIS's Remote API, the real thing ([[ElisClient]]). The paths hang directly off the address
 * (McNeel's documentation says `/remote-api/`, which is 404). The service provider hands this out
 * only in production or for the sandbox address (`Elis::real()`).
 *
 * **Nothing of a failed answer leaves this class but its `error` code.** A 401 repeats the API key
 * in `details`, so the body is never logged, stored, put into an exception or shown, and
 * `Response::throw()` (whose message quotes the body) is never called. For the same reason an
 * exception of the HTTP client is not kept as the previous one.
 */
final class HttpElisClient implements ElisClient
{
	private readonly string $baseUrl;

	public function __construct(string $baseUrl, #[SensitiveParameter] private readonly string $key, private readonly string $group)
	{
		$this->baseUrl = rtrim($baseUrl, '/');
		if ($this->baseUrl === '' || $this->key === '' || $this->group === '') {
			throw new RuntimeException('eLIS is not configured (ELIS_URL, ELIS_KEY, ELIS_GROUP).');
		}
	}

	public function inventory(): array
	{
		$stock = [];
		foreach ($this->rows($this->send(fn (PendingRequest $http) => $http->get($this->baseUrl.'/inventory'))) as $row) {
			if (is_string($row['productId'] ?? null)) {
				$stock[$row['productId']] = (int) ($row['valid'] ?? 0);
			}
		}

		return $stock;
	}

	public function deliveredUnder(string $invoiceNumber): array
	{
		$response = $this->send(fn (PendingRequest $http) => $http->get($this->baseUrl.'/licenses',
			['groupId' => $this->group, 'invoiceNumber' => $invoiceNumber]));
		$counts = [];
		foreach ($this->rows($response) as $licence) {
			// only the product is read: the licence's key and serial number stay in the answer
			if (is_string($licence['productId'] ?? null) && ! ($licence['returned'] ?? false)) {
				$counts[$licence['productId']] = ($counts[$licence['productId']] ?? 0) + 1;
			}
		}
		ksort($counts);

		return $counts;
	}

	public function deliver(array $quantities, array $customer, string $invoiceNumber): string
	{
		$response = $this->send(fn (PendingRequest $http) => $http->post($this->baseUrl.'/orders', [
			'quantities' => $quantities,
			'toCustomer' => $customer,
			'invoiceNumber' => $invoiceNumber,
			'notifyCustomer' => true,    // eLIS sends the licence; no remarks, the customer would read them
		]));
		// the answer also lists the licences with their keys: only the order's id is taken
		$id = $response->json('order.id');
		if (! is_int($id) && ! (is_string($id) && $id !== '')) {
			throw new ElisError('bad_answer');
		}

		return (string) $id;
	}

	/** @param  callable(PendingRequest): Response  $call */
	private function send(callable $call): Response
	{
		try {
			$response = $call(Http::withHeaders(['Elis-Api-Key' => $this->key, 'Accept-Language' => 'de'])
				->acceptJson()->asJson()->connectTimeout(5)->timeout(20));
		} catch (Throwable) {
			throw new ElisError('unreachable');
		}
		if ($response->successful()) {
			return $response;
		}
		// the 401 is sent as text/html though it is JSON, so the body is decoded here, not by its type
		$body = json_decode($response->body(), true);
		$code = is_array($body) ? ($body['error'] ?? null) : null;

		// a server error says nothing about what eLIS did before it failed: never a definite no, whatever code it names
		$named = $response->status() < 500 && is_string($code) && preg_match('/\Aerror_[a-z_]+\z/', $code) === 1;

		throw new ElisError($named ? $code : 'http_'.$response->status());
	}

	/**
	 * The rows of a list answer; a missing object is `200` with `null`.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rows(Response $response): array
	{
		$rows = $response->json();
		if ($rows === null) {
			return [];
		}
		if (! is_array($rows)) {
			throw new ElisError('bad_answer');
		}

		return array_values(array_filter($rows, is_array(...)));
	}
}
