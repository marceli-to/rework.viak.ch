<?php

declare(strict_types=1);

namespace App\Swops\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * An instant in app time (`config('app.timezone')`), for writing to the database. Eloquent writes a
 * Carbon's wall clock without converting it, and the database stores app time, so an instant in UTC
 * written as-is would read back off by the offset. No Python counterpart: the reference keeps
 * aware datetimes in memory.
 */
final class AppTime
{
	public static function of(CarbonInterface $t): CarbonImmutable
	{
		return CarbonImmutable::instance($t)->setTimezone(config('app.timezone'));
	}
}
