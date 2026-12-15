<?php

declare(strict_types=1);

use App\Swops\Domain\Deadlines;
use Carbon\CarbonImmutable;

/** Day 0 is Monday 16.11.2026 (UTC, as in the reference test). */
function at(int $day, int $hour = 9, int $minute = 0): CarbonImmutable
{
	return CarbonImmutable::create(2026, 11, 16 + $day, $hour, $minute, 0, 'UTC');
}

it('deadline passed', function () {
	expect(Deadlines::DEFAULTS)->toBe(['paid' => ['workdays', 1], 'ordered' => ['workdays', 2],
		'confirmed' => ['days', 7], 'issued' => ['workdays', 1]])
		->and(Deadlines::NO_ANSWER)->toBe(['workdays', 2])
		->and(Deadlines::passed(at(0), at(7, 9), ['days', 7]))->toBeFalse()
		->and(Deadlines::passed(at(0), at(7, 9, 1), ['days', 7]))->toBeTrue();
	$saturday = at(5, 10);
	expect(Deadlines::passed($saturday, at(7, 23, 59), ['workdays', 1]))->toBeFalse()
		->and(Deadlines::passed($saturday, at(8, 0, 1), ['workdays', 1]))->toBeTrue()
		->and(Deadlines::passed(at(4), at(7, 9, 1), ['workdays', 1]))->toBeTrue()
		->and(Deadlines::passed(at(4), at(7, 8, 59), ['workdays', 1]))->toBeFalse();
});

it('rejects an unknown unit', function () {
	Deadlines::passed(at(0), at(1), ['weeks', 1]);
})->throws(InvalidArgumentException::class);

it('reads weekdays in the timezone of now', function () {
	// Friday 23:30 UTC is already Saturday 00:30 in Zurich: counts from Monday 00:00 Zurich.
	$since = CarbonImmutable::create(2026, 11, 20, 23, 30, 0, 'UTC');
	$zurich = fn (int $d, int $h, int $m) => CarbonImmutable::create(2026, 11, $d, $h, $m, 0, 'Europe/Zurich');
	expect(Deadlines::passed($since, $zurich(23, 23, 59), ['workdays', 1]))->toBeFalse()
		->and(Deadlines::passed($since, $zurich(24, 0, 1), ['workdays', 1]))->toBeTrue();
});
