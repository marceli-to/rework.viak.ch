<?php

declare(strict_types=1);

namespace App\Swops\Gmail;

use App\Swops\Domain\Addresses;
use Carbon\CarbonImmutable;

/**
 * Maps a Gmail API message (`format=full`) to the mail shape of Software Ops. Port of `record`,
 * `_headers`, `_date`, `_walk` and `_html_to_text` in `mailbox-mcp/gmail_reader.py`, with three
 * changes: `thread_id` is the conversation root from `References` (never Gmail's `threadId`, which
 * groups ComLine's same-day confirmations by subject), `dkim` is read from `Authentication-Results`,
 * and `message_id` is added. Attachments are not read.
 */
final class GmailMessageMapper
{
	/**
	 * @param  array<string, mixed>  $message
	 * @return array<string, mixed>
	 */
	public static function toMail(array $message): array
	{
		$payload = $message['payload'] ?? [];
		$headers = self::headers($payload);
		$plain = [];
		$rich = [];
		self::walk($payload, $plain, $rich);
		$messageId = self::header($headers, 'message-id');

		return [
			'id' => (string) $message['id'],
			'message_id' => $messageId === '' ? null : $messageId,
			'thread_id' => self::root($headers),
			'date' => CarbonImmutable::createFromTimestampUTC(intdiv((int) ($message['internalDate'] ?? 0), 1000))->toIso8601String(),
			'from' => self::header($headers, 'from'),
			'to' => self::header($headers, 'to'),
			'cc' => self::header($headers, 'cc'),
			'reply_to' => self::header($headers, 'reply-to'),
			'subject' => self::header($headers, 'subject'),
			'body' => $plain !== [] ? implode("\n", $plain) : self::htmlToText(implode("\n", $rich)),
			'dkim' => self::dkim($headers, self::header($headers, 'from')),
		];
	}

	/** `_html_to_text`. */
	public static function htmlToText(string $markup): string
	{
		$markup = preg_replace('#<(script|style).*?</\1>#is', ' ', $markup) ?? '';
		$markup = preg_replace('#<br\s*/?>|</p>|</div>|</tr>#i', "\n", $markup) ?? '';
		$text = html_entity_decode(preg_replace('/<[^>]+>/', ' ', $markup) ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = preg_replace('/\n\s*\n+/u', "\n\n", $text) ?? '';
		$text = preg_replace('/[ \t]+/', ' ', $text) ?? '';

		return preg_replace('/^\s+|\s+$/u', '', $text) ?? '';
	}

	/**
	 * `_headers`: name (lower case) => values in message order. The last value of a name is the one
	 * the reference keeps; `Authentication-Results` is read from the first (topmost) one.
	 *
	 * @param  array<string, mixed>  $payload
	 * @return array<string, list<string>>
	 */
	private static function headers(array $payload): array
	{
		$out = [];
		foreach ($payload['headers'] ?? [] as $header) {
			$out[strtolower((string) $header['name'])][] = (string) $header['value'];
		}

		return $out;
	}

	/** @param  array<string, list<string>>  $headers */
	private static function header(array $headers, string $name): string
	{
		return isset($headers[$name]) ? end($headers[$name]) : '';
	}

	/**
	 * The conversation root: the first id of `References`, else `In-Reply-To`, else the mail's own
	 * `Message-ID`, without angle brackets.
	 *
	 * @param  array<string, list<string>>  $headers
	 */
	private static function root(array $headers): ?string
	{
		foreach (['references', 'in-reply-to', 'message-id'] as $name) {
			$id = self::firstId(self::header($headers, $name));
			if ($id !== null) {
				return $id;
			}
		}

		return null;
	}

	private static function firstId(string $value): ?string
	{
		if (preg_match('/<([^<>\s]+)>/', $value, $m)) {
			return $m[1];
		}
		$first = preg_split('/\s+/', trim($value))[0] ?? '';

		return $first === '' ? null : $first;
	}

	/**
	 * `pass` or `fail` when the (topmost) `Authentication-Results` header names a dkim result for the
	 * sender's domain (`header.i=@domain` or `header.d=domain`), else `none`. A pass for another
	 * domain does not count: a forwarded or relayed mail is not authenticated as the sender.
	 *
	 * @param  array<string, list<string>>  $headers
	 */
	private static function dkim(array $headers, string $from): string
	{
		$address = Addresses::parse($from)[0] ?? '';
		$domain = strtolower(substr((string) strrchr($address, '@'), 1));
		$results = $headers['authentication-results'][0] ?? '';
		if ($domain === '' || $results === '') {
			return 'none';
		}
		$quoted = preg_quote($domain, '/');
		$verdict = 'none';
		foreach (explode(';', $results) as $segment) {
			if (! preg_match('/\bdkim=(pass|fail)\b/i', $segment, $m)) {
				continue;
			}
			if (! preg_match("/\\bheader\\.(?:i=@|d=)\"?{$quoted}(?![\\w.-])/i", $segment)) {
				continue;
			}
			if (strtolower($m[1]) === 'pass') {
				return 'pass';
			}
			$verdict = 'fail';
		}

		return $verdict;
	}

	/**
	 * `_walk` without attachments: collects the text of text/plain and text/html parts that have a
	 * body and no filename.
	 *
	 * @param  array<string, mixed>  $part
	 * @param  list<string>  $plain
	 * @param  list<string>  $rich
	 */
	private static function walk(array $part, array &$plain, array &$rich): void
	{
		$data = $part['body']['data'] ?? null;
		$mime = (string) ($part['mimeType'] ?? '');
		if ($data && empty($part['filename'])) {
			$text = self::decode((string) $data);
			if ($mime === 'text/plain') {
				$plain[] = $text;
			} elseif ($mime === 'text/html') {
				$rich[] = $text;
			}
		}
		foreach ($part['parts'] ?? [] as $child) {
			self::walk($child, $plain, $rich);
		}
	}

	/** base64url to UTF-8, an invalid byte becoming U+FFFD (Python `errors="replace"`). */
	private static function decode(string $data): string
	{
		$raw = base64_decode(strtr($data, '-_', '+/').str_repeat('=', (4 - strlen($data) % 4) % 4), false) ?: '';
		$previous = mb_substitute_character();
		mb_substitute_character(0xFFFD);
		try {
			return mb_convert_encoding($raw, 'UTF-8', 'UTF-8');
		} finally {
			mb_substitute_character($previous);
		}
	}
}
