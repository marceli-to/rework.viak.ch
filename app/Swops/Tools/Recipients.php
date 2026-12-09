<?php

declare(strict_types=1);

namespace App\Swops\Tools;

use App\Swops\Orders\OrderView;

/**
 * Who a mail of a kind may go to: a supplier mail only to ComLine's order address, a delivery mail
 * only to the order's delivery e-mail. Port of `check_recipient` in `core/rules.py` for the kinds
 * of phase 1 (`customer` comes with the AI phase and is an unknown kind here).
 */
final class Recipients
{
	/** @param  list<string>  $to */
	public static function check(string $kind, array $to, ?OrderView $order): void
	{
		if ($to === []) {
			throw new RuleViolation('recipient_not_allowed', 'no recipient');
		}
		$allowed = match ($kind) {
			'supplier' => [(string) config('swops.supplier_address')],
			'delivery' => $order !== null && filled($order->deliveryEmail()) ? [mb_strtolower((string) $order->deliveryEmail())] : [],
			default => throw new RuleViolation('recipient_not_allowed', 'unknown mail kind'),
		};
		foreach ($to as $address) {
			if (! in_array(mb_strtolower(trim($address)), $allowed, true)) {
				throw new RuleViolation('recipient_not_allowed', "recipient not allowed for {$kind} mail");
			}
		}
	}
}
