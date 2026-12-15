<?php

declare(strict_types=1);

use Tests\Feature\Swops\Replay\Parity;

// The parity gate of acceptance set 1 must fail on a real difference: `Parity::compare` over small
// hand-built rows. Only the empty result counts as equal.

$rows = fn (): array => [
	['time' => '2026-11-16T09:00:00+00:00', 'event_type' => 'paid', 'rule' => '1', 'kind' => 'act', 'reason' => '',
		'route' => '', 'order_number' => '91001', 'event_id' => 'pay:91001', 'detail' => 'eins'],
	['time' => '2026-11-16T10:00:00+00:00', 'event_type' => 'mail', 'rule' => '2', 'kind' => 'hand_on', 'reason' => 'order_not_found',
		'route' => 'ai', 'order_number' => '', 'event_id' => 'c1', 'detail' => 'zwei'],
];

it('finds no difference in identical rows', function () use ($rows) {
	expect(Parity::compare($rows(), $rows()))->toBe([]);
});

it('reports a missing and an extra row with a count line', function () use ($rows) {
	[$paid, $mail] = $rows();

	$missing = Parity::compare([$paid, $mail], [$paid]);
	expect($missing)->toHaveCount(2)
		->and($missing[0])->toStartWith('- ')->toContain('missing')
		->and($missing[1])->toBe('# rows: expected 2, actual 1');

	$extra = Parity::compare([$paid], [$paid, $mail]);
	expect($extra)->toHaveCount(2)
		->and($extra[0])->toStartWith('+ ')->toContain('unexpected')
		->and($extra[1])->toBe('# rows: expected 1, actual 2');
});

it('reports a changed route or kind', function () use ($rows) {
	$route = $rows();
	$route[1]['route'] = 'person';
	$kind = $rows();
	$kind[0]['kind'] = 'hand_on';

	foreach ([$route, $kind] as $actual) {
		$diff = Parity::compare($rows(), $actual);
		expect($diff)->toHaveCount(1)->and($diff[0])->toStartWith('~ ');
	}
});

it('reads five- and six-digit order numbers and UTC or Zurich times as equal', function () use ($rows) {
	$app = $rows();
	$app[0] = [...$app[0], 'order_number' => '091001', 'event_id' => 'pay:091001', 'time' => '2026-11-16T10:00:00+01:00'];
	$app[1]['detail'] = 'anders';    // free text, not compared

	expect(Parity::compare($rows(), $app))->toBe([]);
});
