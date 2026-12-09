<?php

declare(strict_types=1);

namespace App\Swops\Domain;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * VIAK's own order mails to ComLine, one detector for the engine (R85) and the replay (R82).
 * Port of `flow/viak_orders.py` and the detectors of `builder/orders_at.py`.
 *
 * A VIAK order mail is a mail sent from a VIAK domain to a ComLine address whose subject names
 * the shop number as a whole token, in any wording ("Bestellung13042", "12851 Enscape"). Digits
 * only bound the token (R82a). A mail dated before the order was created cannot be about it (R89).
 */
final class ViakOrderMail
{
	public const VIAK_DOMAINS = ['viak.ch', 'visualisierungs-akademie.ch', '3d-software.ch'];

	public const COMLINE_DOMAINS = ['comline-shop.de', 'comline.de'];

	private const COMLINE_ORDER_ADDRESS = 'wiesbaden@comline-shop.de';

	public static function isViakSent(array $mail): bool
	{
		foreach (Addresses::parse($mail['from'] ?? null) as $address) {
			if (self::endsWithDomain($address, self::VIAK_DOMAINS)) {
				return true;
			}
		}

		return false;
	}

	public static function fromComline(array $mail): bool
	{
		foreach (Addresses::parse($mail['from'] ?? null) as $address) {
			if (self::isComline($address)) {
				return true;
			}
		}

		return false;
	}

	public static function isComline(string $address): bool
	{
		return $address === self::COMLINE_ORDER_ADDRESS || self::endsWithDomain($address, self::COMLINE_DOMAINS);
	}

	/**
	 * @return list<string>
	 */
	public static function recipients(array $mail): array
	{
		return [...Addresses::parse($mail['to'] ?? null), ...Addresses::parse($mail['cc'] ?? null)];
	}

	/** The mail is VIAK's order mail to ComLine for shop order `$number`, created at `$orderDate`. */
	public static function matches(array $mail, int $number, ?CarbonImmutable $orderDate): bool
	{
		return ShopNumber::tokenIn($number, (string) ($mail['subject'] ?? ''))
			&& self::isViakSent($mail)
			&& array_filter(self::recipients($mail), self::isComline(...)) !== []
			&& self::notBefore($mail, $orderDate);
	}

	private static function notBefore(array $mail, ?CarbonImmutable $orderDate): bool
	{
		if ($orderDate === null) {
			return true;
		}
		$raw = trim((string) ($mail['date'] ?? ''));
		if (! preg_match('/^\d{4}-\d{2}-\d{2}/', $raw)) {
			return true;    // no readable date: it counts, a hand-on is the safe side
		}
		try {
			$sent = CarbonImmutable::parse($raw, (string) config('app.timezone'));    // a date without offset is app time
		} catch (Throwable) {
			return true;
		}

		return $sent->greaterThanOrEqualTo($orderDate);
	}

	/**
	 * @param  list<string>  $domains
	 */
	private static function endsWithDomain(string $address, array $domains): bool
	{
		foreach ($domains as $domain) {
			if (str_ends_with($address, '@'.$domain)) {
				return true;
			}
		}

		return false;
	}
}
