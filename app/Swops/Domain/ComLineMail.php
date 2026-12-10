<?php

declare(strict_types=1);

namespace App\Swops\Domain;

/**
 * Strict parser for the machine-generated ComLine mails. Port of `flow/comline_mail.py`.
 */
final class ComLineMail
{
	public const LOGISTICS = 'logistikzentrum_noreply@comline-shop.de';

	public const INVOICES = 'rechnungsausgang@comline-shop.de';

	public const NEWSLETTER = 'comline@comline-shop.de';

	public const ESD = 'ESD - Electronic Software Distribution';

	private const CONFIRMATION = '/\AIhre ComLine Bestellung vom \d{2}\.\d{2}\.(\d{2}|\d{4})\z/';

	private const STATUS = '/\ALieferstatus zu Ihrem ComLine-Auftrag (\d{8})\z/';

	private const INVOICE = '/\AIhre ComLine Rechnung (\d{8}) \| \d+ \| .+\z/';

	private const ITEM = '/^\s*(\d+)\/(ZS-[\w-]+)\/(?:([\d.,]+)\/)?(.*?)\s*\*\/\s*(\S+)\s*$/u';

	private const SHOP_NUMBER = '/^(\d{5,6})(?!\d)/';

	private const ORDER_NO = '/^Unsere Auftragsnummer lautet:\s*(\d{8})(?!\d)/';

	public static function sender(array $mail): string
	{
		return Addresses::parse($mail['from'] ?? '')[0] ?? '';
	}

	/**
	 * The mail's kind. An exact machine sender with a subject that matches no pattern is
	 * `machine_unknown` (R88): a format change at ComLine must show up, not pass as a person's mail.
	 */
	public static function classify(array $mail): string
	{
		$address = self::sender($mail);
		$subject = self::subject($mail);

		if ($address === self::LOGISTICS) {
			if (preg_match(self::CONFIRMATION, $subject)) {
				return 'confirmation';
			}
			if (preg_match(self::STATUS, $subject)) {
				return 'status';
			}

			return 'machine_unknown';
		}
		if ($address === self::INVOICES) {
			if (preg_match(self::INVOICE, $subject)) {
				return 'invoice';
			}
			if (str_starts_with($subject, 'Ihre ComLine Rechnungskorrektur')) {
				return 'invoice_correction';
			}

			return 'machine_unknown';
		}
		if ($address === self::NEWSLETTER) {
			return 'newsletter';
		}
		$at = strrpos($address, '@');
		$domain = $at === false ? $address : substr($address, $at + 1);
		if (in_array($domain, ['comline-shop.de', 'comline.de'], true)) {
			return 'supplier_other';
		}

		return 'other';
	}

	public static function parse(array $mail): ?MachineMail
	{
		$kind = self::classify($mail);
		if (! in_array($kind, ['confirmation', 'status', 'invoice'], true)) {
			return null;
		}
		$subject = self::subject($mail);
		$lines = preg_split('/\r\n|\r|\n/', (string) ($mail['body'] ?? '')) ?: [];
		$reference = self::after($lines, 'Ihre Bestellnummer:');
		if ($reference === null) {
			return null;
		}
		$shop = preg_match(self::SHOP_NUMBER, $reference, $m) ? ShopNumber::normalize($m[1]) : null;
		$orderNo = $invoiceNo = $shipping = null;
		$items = [];

		if ($kind === 'invoice') {
			preg_match(self::INVOICE, $subject, $m);
			$invoiceNo = $m[1];
		} else {
			$parsed = self::items($lines);
			if ($parsed === null || $parsed === []) {
				return null;
			}
			$items = $parsed;
			if ($kind === 'confirmation') {
				foreach ($lines as $line) {
					if (preg_match(self::ORDER_NO, $line, $m)) {
						$orderNo = $m[1];
						break;
					}
				}
				if ($orderNo === null) {
					return null;
				}
			} else {
				preg_match(self::STATUS, $subject, $m);
				$orderNo = $m[1];
				$shipping = self::after($lines, 'Versandart:');
				if ($shipping === null || $shipping === '') {
					return null;
				}
			}
		}

		return new MachineMail($kind, (string) ($mail['id'] ?? ''), $reference, $shop, $orderNo, $invoiceNo,
			$items, $shipping);
	}

	private static function subject(array $mail): string
	{
		return trim((string) ($mail['subject'] ?? ''));
	}

	/**
	 * @param  list<string>  $lines
	 */
	private static function after(array $lines, string $prefix): ?string
	{
		foreach ($lines as $line) {
			if (str_starts_with($line, $prefix)) {
				return trim(substr($line, strlen($prefix)));
			}
		}

		return null;
	}

	/**
	 * @param  list<string>  $lines
	 * @return list<MailItem>|null null when an item line is malformed; empty when there is no item block
	 */
	private static function items(array $lines): ?array
	{
		$start = null;
		foreach ($lines as $i => $line) {
			if (str_starts_with($line, 'Menge/Artikel/')) {
				$start = $i;
				break;
			}
		}
		if ($start === null) {
			return [];
		}
		$items = [];
		foreach (array_slice($lines, $start + 1) as $line) {
			if (trim($line) === '') {
				break;
			}
			if (! preg_match(self::ITEM, $line, $m)) {
				return null;
			}
			$name = trim($m[4]);
			$maker = $m[5];
			$items[] = new MailItem((int) $m[1], $m[2], $name, $maker,
				str_starts_with(mb_strtoupper($maker), 'R-') || str_contains(mb_strtolower($name), 'renewal'));
		}

		return $items;
	}
}
