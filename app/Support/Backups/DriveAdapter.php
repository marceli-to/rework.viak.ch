<?php

declare(strict_types=1);

namespace App\Support\Backups;

use GuzzleHttp\ClientInterface;
use Masbug\Flysystem\GoogleDriveAdapter;

/**
 * The Drive adapter, with the service account's token fetched through the
 * same HTTP client as every other request ([[GoogleDriveDisk]]).
 *
 * The adapter fetches a token before its first call (`refreshToken`), and
 * there it calls `fetchAccessTokenWithAssertion()` without a client, so
 * Google's library builds a plain Guzzle client of its own: no timeouts, and
 * no CA bundle but the system's. On production's jailed shell there is no
 * system bundle (`/etc/pki/tls` is missing), and the first backup by hand
 * failed on that very request, 2026-12-19: *certificate verify failed*. This
 * hands the token request the disk's client, which carries the bundle.
 */
final class DriveAdapter extends GoogleDriveAdapter
{
	private ?ClientInterface $authHttp = null;

	public function fetchTokensThrough(ClientInterface $http): void
	{
		$this->authHttp = $http;
	}

	public function refreshToken(): void
	{
		if ($this->authHttp === null) {
			parent::refreshToken();

			return;
		}

		$client = $this->service->getClient();

		if (! $client->isAccessTokenExpired()) {
			return;
		}

		$client->getCache()->clear();
		$client->fetchAccessTokenWithAssertion($this->authHttp);
	}
}
