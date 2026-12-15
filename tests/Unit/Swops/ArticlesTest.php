<?php

declare(strict_types=1);

use App\Swops\Domain\Articles;
use App\Swops\Domain\LicenceEnd;
use App\Swops\Domain\MailItem;
use Carbon\CarbonImmutable;

function comlineOrderLines(): array
{
	return [
		['uuid' => 'u-mxo', 'article' => 'MXO-Y', 'quantity' => 1],
		['uuid' => 'u-chaos', 'article' => 'CS00PRANSCL001', 'quantity' => 2],
	];
}

function mailItem(string $article, int $qty = 1): MailItem
{
	return new MailItem($qty, 'ZS-1', 'n', $article, false);
}

function day(string $d): CarbonImmutable
{
	return CarbonImmutable::parse($d, 'Europe/Zurich')->startOfDay();
}

it('article key', function () {
	expect(Articles::key(' r-mxo-y '))->toBe('MXO-Y');
});

it('match lines', function () {
	$lines = comlineOrderLines();
	$r = Articles::matchLines($lines, [mailItem('R-MXO-Y'), mailItem('CS00PRANSCL001', 2)]);
	expect($r->reason)->toBeNull()->and($r->lines)->toBe(['u-mxo' => 1, 'u-chaos' => 2]);
	$r = Articles::matchLines($lines, [mailItem('R-MXO-Y')]);
	expect($r->reason)->toBeNull()->and($r->lines)->toBe(['u-mxo' => 1]);
	$r = Articles::matchLines($lines, [mailItem('NOPE')]);
	expect($r->reason)->toBe('article_unknown')->and($r->detail)->toBe('NOPE')->and($r->lines)->toBe([]);
	expect(Articles::matchLines($lines, [mailItem('CS00PRANSCL001'), mailItem('CS00PRANSCL001')])->lines)
		->toBe(['u-chaos' => 2]);
	$r = Articles::matchLines($lines, [mailItem('CS00PRANSCL001'), mailItem('CS00PRANSCL001', 2)]);
	expect($r->reason)->toBe('quantity_mismatch')->and($r->lines)->toBe([]);
});

it('ambiguous and no lines', function () {
	$lines = comlineOrderLines();
	$lines[1]['article'] = 'R-MXO-Y';
	expect(Articles::matchLines($lines, [mailItem('MXO-Y')])->reason)->toBe('lines_ambiguous')
		->and(Articles::matchLines([], [mailItem('MXO-Y')])->reason)->toBe('no_lines');
});

it('licence end for', function () {
	$same = fn (array $r, string $end, bool $renewal) => $r[0]->equalTo(day($end)) && $r[1] === $renewal;
	expect($same(LicenceEnd::endFor(day('2026-03-17'), true, day('2026-03-18')), '2027-03-18', false))->toBeTrue()
		->and($same(LicenceEnd::endFor(day('2026-03-17'), true, null), '2027-03-17', true))->toBeTrue()
		->and($same(LicenceEnd::endFor(day('2024-02-29'), false, null), '2025-02-28', false))->toBeTrue()
		->and(LicenceEnd::addMonths(day('2026-01-31'), 1)->equalTo(day('2026-02-28')))->toBeTrue();
});
