<?php

declare(strict_types=1);

namespace App\Swops\Tools;

/**
 * At most three mails and one supplier order per session. Port of `check_limits` in `core/rules.py`.
 */
final class Limits
{
	public const MAX_MAILS = 3;

	public const MAX_SUPPLIER_ORDERS = 1;

	/** `$kind` is `mail` or `supplier`. */
	public static function check(Session $s, string $kind): void
	{
		$c = $s->counters;
		if (! in_array($kind, ['mail', 'supplier'], true)) {
			throw new RuleViolation('limit_mails', 'unknown limit kind');
		}
		if (($c['mails'] ?? 0) >= self::MAX_MAILS) {
			throw new RuleViolation('limit_mails', 'at most '.self::MAX_MAILS.' mails per session');
		}
		if ($kind === 'supplier' && ($c['supplier_orders'] ?? 0) >= self::MAX_SUPPLIER_ORDERS) {
			throw new RuleViolation('limit_supplier_orders', 'at most '.self::MAX_SUPPLIER_ORDERS.' supplier order per session');
		}
	}
}
