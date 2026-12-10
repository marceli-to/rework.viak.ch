<?php

declare(strict_types=1);

namespace App\Swops\Domain;

/**
 * Lower-cased addresses of a mail header value. Port of `addresses` in `builder/sources.py`
 * (Python `email.utils.getaddresses`).
 */
final class Addresses
{
	/**
	 * @param  string|array<int, mixed>|null  $value  e.g. `Name <a@x>, b@y`
	 * @return list<string>
	 */
	public static function parse(string|array|null $value): array
	{
		if ($value === null || $value === '' || $value === []) {
			return [];
		}

		$out = [];
		foreach (is_array($value) ? $value : [$value] as $header) {
			foreach (self::split((string) $header) as $part) {
				$address = self::address($part);
				if ($address !== '') {
					$out[] = strtolower($address);
				}
			}
		}

		return $out;
	}

	/**
	 * @return list<string>
	 */
	private static function split(string $header): array
	{
		$parts = [];
		$current = '';
		$quoted = false;
		$angle = false;
		$length = strlen($header);

		for ($i = 0; $i < $length; $i++) {
			$char = $header[$i];
			if ($quoted) {
				if ($char === '\\' && $i + 1 < $length) {
					$current .= $char.$header[++$i];

					continue;
				}
				$quoted = $char !== '"';
			} elseif ($char === '"') {
				$quoted = true;
			} elseif ($char === '<') {
				$angle = true;
			} elseif ($char === '>') {
				$angle = false;
			} elseif ($char === ',' && ! $angle) {
				$parts[] = $current;
				$current = '';

				continue;
			}
			$current .= $char;
		}
		$parts[] = $current;

		return $parts;
	}

	private static function address(string $part): string
	{
		$part = (string) preg_replace('/"(?:[^"\\\\]|\\\\.)*"/', '', $part);
		$part = (string) preg_replace('/\([^)]*\)/', '', $part);
		if (preg_match('/<([^>]*)>/', $part, $m)) {
			$part = $m[1];
		}

		return (string) preg_replace('/\s+/', '', $part);
	}
}
