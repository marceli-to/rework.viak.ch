<?php

declare(strict_types=1);

use App\Swops\Dashboard\Format;
use Carbon\CarbonImmutable;

// Dates, amounts and durations as the dashboard writes them: Swiss German, app time.

$zh = fn (string $s) => CarbonImmutable::parse($s, 'Europe/Zurich');

it('writes CHF with an apostrophe and two decimals', function () {
	expect(Format::chf('1738.00'))->toBe('1’738.00')
		->and(Format::chf('312'))->toBe('312.00')
		->and(Format::chf('1234567.5'))->toBe('1’234’567.50')
		->and(Format::chf(null))->toBe('–');
});

it('writes durations in minutes, hours and days', function () {
	expect(Format::duration(45))->toBe('45 min')
		->and(Format::duration(120))->toBe('2 h')
		->and(Format::duration(259))->toBe('4 h 19 min')
		->and(Format::duration(3780))->toBe('2 Tage 15 h')
		->and(Format::duration(2880))->toBe('2 Tage');
});

it('writes German weekdays in app time', function () use ($zh) {
	$t = CarbonImmutable::parse('2026-12-07T09:15:00Z');    // 10:15 in Zürich

	expect(Format::day($t))->toBe('Mo 07.12.')
		->and(Format::when($t))->toBe('Mo 07.12., 10:15')
		->and(Format::at($t))->toBe('Mo 07.12. um 10:15')
		->and(Format::day($zh('2026-12-02 14:25')))->toBe('Mi 02.12.');
});

it('counts working days after the start day, Monday to Friday', function () use ($zh) {
	expect(Format::workdays($zh('2026-12-02 14:25'), $zh('2026-12-07 10:15')))->toBe(3)
		->and(Format::workdays($zh('2026-12-04 16:00'), $zh('2026-12-07 08:00')))->toBe(1)
		->and(Format::workdays($zh('2026-12-07 08:00'), $zh('2026-12-07 18:00')))->toBe(0);
});

it('counts calendar days between two dates', function () use ($zh) {
	expect(Format::days($zh('2026-12-03 00:00'), $zh('2026-12-07 10:15')))->toBe(4)
		->and(Format::days($zh('2026-12-07 23:00'), $zh('2026-12-07 23:30')))->toBe(0);
});

it('names supply paths, short and long', function () {
	expect(Format::path('elis'))->toBe('eLIS (Lager)')
		->and(Format::path('elis', short: true))->toBe('eLIS')
		->and(Format::path('direct', short: true))->toBe('direkt')
		->and(Format::path('comline'))->toBe('ComLine')
		->and(Format::path(null))->toBe('ohne Bezugsweg');
});
