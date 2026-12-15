<?php

declare(strict_types=1);

namespace App\Swops\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The named times Software Ops keeps: when the last successful mail fetch started, and when the
 * daily check last ran. No Python counterpart.
 */
final class State
{
	public const MAIL_FETCH = 'mail_fetch';

	public const DAILY_CHECK = 'daily_check';

	/** The stored time, in app time, or null when it was never set. */
	public static function get(string $name): ?CarbonImmutable
	{
		$at = DB::table('swops_state')->where('name', $name)->value('at');

		return $at === null ? null : CarbonImmutable::parse((string) $at, config('app.timezone'));
	}

	public static function put(string $name, CarbonInterface $at): void
	{
		DB::table('swops_state')->updateOrInsert(['name' => $name], ['at' => AppTime::of($at), 'updated_at' => now(), 'created_at' => now()]);
	}
}
