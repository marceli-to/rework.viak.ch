<?php

declare(strict_types=1);

namespace App\Swops\Gmail;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Read-only access to the VIAK mailbox through the Gmail REST API (Laravel HTTP client). It only
 * lists and gets messages and sets no labels, although the token's `gmail.modify` scope (kept for
 * the later phases) would allow more. Counterpart of the `list_ids` and
 * `get_message` calls of `mailbox-mcp/gmail_reader.py`, which uses the Google client library and a
 * token file; here the access token comes from the refresh token in `config('swops.gmail')`.
 */
final class GmailClient
{
	private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

	private const API = 'https://gmail.googleapis.com/gmail/v1/users/me';

	private const TOKEN_KEY = 'swops:gmail:access_token';

	/** Seconds a request may take in all, and to connect. */
	public const TIMEOUT = 30;

	public const CONNECT_TIMEOUT = 10;

	/** The access token, cached for its `expires_in` minus 60 seconds. */
	public function accessToken(): string
	{
		$cached = Cache::get(self::TOKEN_KEY);
		if (is_string($cached) && $cached !== '') {
			return $cached;
		}
		$response = self::http()->asForm()->post(self::TOKEN_URL, [
			'grant_type' => 'refresh_token',
			'client_id' => config('swops.gmail.client_id'),
			'client_secret' => config('swops.gmail.client_secret'),
			'refresh_token' => config('swops.gmail.refresh_token'),
		])->throw();
		$token = (string) $response->json('access_token');
		if ($token === '') {
			throw new RuntimeException('Gmail token response has no access_token');
		}
		Cache::put(self::TOKEN_KEY, $token, max(1, (int) $response->json('expires_in', 3600) - 60));

		return $token;
	}

	/**
	 * Throws unless the token belongs to `config('swops.gmail.mailbox')` (compared case-insensitively).
	 * There is no default mailbox: with `SWOPS_GMAIL_MAILBOX` unset it throws before any request.
	 */
	public function assertMailbox(): void
	{
		$expected = (string) config('swops.gmail.mailbox');
		if (trim($expected) === '') {
			throw new RuntimeException('SWOPS_GMAIL_MAILBOX is not set: the mailbox the Gmail fetch reads must be configured');
		}
		$actual = (string) $this->request()->get(self::API.'/profile')->throw()->json('emailAddress');
		if ($actual === '' || strcasecmp($actual, $expected) !== 0) {
			throw new RuntimeException("Gmail token is for mailbox '{$actual}', expected '{$expected}'");
		}
	}

	/**
	 * The ids of the messages matching a Gmail search, following `nextPageToken`; Gmail lists newest first.
	 *
	 * @return list<string>
	 */
	public function listIds(string $query): array
	{
		$ids = [];
		$page = null;
		do {
			$response = $this->request()->get(self::API.'/messages', array_filter(['q' => $query, 'maxResults' => 500, 'pageToken' => $page]))->throw();
			foreach ($response->json('messages', []) as $message) {
				$ids[] = (string) $message['id'];
			}
			$page = $response->json('nextPageToken');
		} while (is_string($page) && $page !== '');

		return $ids;
	}

	/**
	 * One message with headers and body parts (`format=full`).
	 *
	 * @return array<string, mixed>
	 */
	public function get(string $id): array
	{
		return $this->request()->get(self::API.'/messages/'.rawurlencode($id), ['format' => 'full'])->throw()->json();
	}

	private function request(): PendingRequest
	{
		return self::http()->withToken($this->accessToken())->acceptJson();
	}

	/** Every call to Google is bounded, so a hanging connection cannot block the fetch. */
	private static function http(): PendingRequest
	{
		return Http::timeout(self::TIMEOUT)->connectTimeout(self::CONNECT_TIMEOUT);
	}
}
