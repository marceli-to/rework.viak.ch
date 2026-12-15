<?php

declare(strict_types=1);

namespace App\Swops\Domain;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Deadline arithmetic. Port of `DEADLINES`, `NO_ANSWER`, `_local` and `deadline_passed` in
 * `flow/engine.py`.
 */
final class Deadlines
{
	public const DEFAULTS = [
		'paid' => ['workdays', 1],
		'ordered' => ['workdays', 2],
		'confirmed' => ['days', 7],
		'issued' => ['workdays', 1],
	];

	public const NO_ANSWER = ['workdays', 2];

	/**
	 * `days`: calendar days. `workdays`: Mon-Fri, no holidays; a weekend start counts from
	 * Monday 00:00. Passed means strictly after the deadline. Weekdays and dates are read in the
	 * timezone of `$now`.
	 *
	 * @param  array{0: string, 1: int}  $spec
	 */
	public static function passed(CarbonImmutable $since, CarbonImmutable $now, array $spec): bool
	{
		[$unit, $n] = $spec;
		$due = $since->setTimezone($now->getTimezone());
		if ($unit === 'days') {
			$due = $due->addDays($n);
		} elseif ($unit === 'workdays') {
			if ($due->dayOfWeekIso >= 6) {
				$due = $due->addDays(8 - $due->dayOfWeekIso)->startOfDay();
			}
			while ($n > 0) {
				$due = $due->addDay();
				if ($due->dayOfWeekIso < 6) {
					$n--;
				}
			}
		} else {
			throw new InvalidArgumentException("unknown deadline unit: {$unit}");
		}

		return $now->greaterThan($due);
	}
}
