<?php

declare(strict_types=1);

namespace App\Swops\Domain;

use Carbon\CarbonImmutable;

/**
 * Licence end dates. Port of `add_months` and `licence_end_for` in `flow/articles.py`.
 */
final class LicenceEnd
{
	/** The day is clamped to the end of the target month (31 Jan + 1 month = 28 Feb). */
	public static function addMonths(CarbonImmutable $d, int $months): CarbonImmutable
	{
		return $d->addMonthsNoOverflow($months);
	}

	/**
	 * @return array{0: CarbonImmutable, 1: bool} the end date and whether the licence counts as a renewal
	 */
	public static function endFor(CarbonImmutable $issuedOn, bool $renewal, ?CarbonImmutable $previousEnd): array
	{
		if ($renewal && $previousEnd !== null) {
			return [self::addMonths($previousEnd, 12), false];
		}

		return [self::addMonths($issuedOn, 12), $renewal];
	}
}
