<?php

declare(strict_types=1);

namespace App\Swops\Domain;

/**
 * Order numbers. The app pads to six digits (`013101`), ComLine and older mails use five
 * (`13101`); every lookup normalises to an integer and token searches accept leading zeros.
 * The token searches replace `_token` in `flow/viak_orders.py` and `order_named_in_mails` in
 * `core/rules.py`, which match exactly five digits.
 */
final class ShopNumber
{
	public static function normalize(string|int $n): int
	{
		return (int) ltrim((string) $n, '0 ');
	}

	public static function pad(int $n): string
	{
		return str_pad((string) $n, 6, '0', STR_PAD_LEFT);
	}

	/** The number as a whole token, bounded by digits only (a letter may touch it). */
	public static function tokenIn(int $n, string $text): bool
	{
		return preg_match('/(?<!\d)0*'.$n.'(?!\d)/', $text) === 1;
	}

	/** The number as a whole token, bounded by letters or digits, case-insensitive. */
	public static function namedIn(int $n, string $text): bool
	{
		return preg_match('/(?<![A-Za-z0-9])0*'.$n.'(?![A-Za-z0-9])/i', $text) === 1;
	}
}
