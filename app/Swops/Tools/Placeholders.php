<?php

declare(strict_types=1);

namespace App\Swops\Tools;

use App\Swops\Orders\LineView;
use App\Swops\Orders\OrderView;
use RuntimeException;

/**
 * Fills `{{name}}` placeholders from the order, so a tool never types order values itself. Port of
 * `fill` and `_resolve` in `core/rules.py`, with the same refusal codes. Phase 1 has no prices:
 * `price.*` falls to the reference's catch-all and is `unknown_placeholder`. One name is added:
 * `signature`, the mail signature from `config('swops.signature')` (the reference templates hold it
 * verbatim).
 */
final class Placeholders
{
	private const PLACEHOLDER = '/\{\{\s*([^{}]*?)\s*\}\}/u';

	/** @param  array<string, mixed>  $extra  `item_uuid` for the `item.*` names */
	public static function fill(string $text, ?OrderView $order, array $extra = []): string
	{
		$filled = preg_replace_callback(self::PLACEHOLDER, fn (array $m) => self::resolve($m[1], $order, $extra), $text);
		if ($filled === null) {
			throw new RuntimeException('placeholder fill failed: '.preg_last_error_msg());
		}

		return $filled;
	}

	/** @param  array<string, mixed>  $extra */
	private static function resolve(string $name, ?OrderView $order, array $extra): string
	{
		switch ($name) {
			case 'signature':
				return (string) config('swops.signature');
			case 'order.number':
				return self::needOrder($order)->number();
			case 'order.invoice_number':
				$invoice = self::needOrder($order)->invoiceNumber();
				if ($invoice === null) {
					throw new RuleViolation('missing_value', 'order has no invoice');
				}

				return $invoice;
			case 'order.customer_name':
				return self::needOrder($order)->customerName();
			case 'order.delivery_email':
				$email = self::needOrder($order)->deliveryEmail();
				if ($email === null || $email === '') {
					throw new RuleViolation('missing_value', 'order has no delivery e-mail');
				}

				return $email;
			case 'item.title':
				return self::findItem(self::needOrder($order), $extra)->title();
			case 'item.quantity':
				return (string) self::findItem(self::needOrder($order), $extra)->quantity();
			case 'item.sku':
				return (string) self::findItem(self::needOrder($order), $extra)->sku();
			case 'item.licence_end':
				$end = self::findItem(self::needOrder($order), $extra)->state()->licence_end;
				if ($end === null) {
					throw new RuleViolation('missing_value', 'item has no licence end');
				}

				return $end->format('d.m.Y');
		}

		throw new RuleViolation('unknown_placeholder', 'unknown placeholder name: '.$name);
	}

	private static function needOrder(?OrderView $order): OrderView
	{
		if ($order === null) {
			throw new RuleViolation('no_order', 'this placeholder needs an order');
		}

		return $order;
	}

	/** @param  array<string, mixed>  $extra */
	private static function findItem(OrderView $order, array $extra): LineView
	{
		$uuid = $extra['item_uuid'] ?? null;
		$line = is_string($uuid) && $uuid !== '' ? $order->line($uuid) : null;
		if ($line === null) {
			throw new RuleViolation('no_item', 'item_uuid missing or not an item of this order');
		}

		return $line;
	}
}
