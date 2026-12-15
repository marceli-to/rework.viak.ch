<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Tests\Feature\Swops\Replay\Parity;
use Tests\Feature\Swops\Replay\TraceDriver;
use Tests\Feature\Swops\Replay\TraceSeeder;

// Acceptance set 1 (contract.md): the trace of the reference replay (`python -m flow.trace`, Task 9)
// seeds the app's tables, its events run through the intake, the inbox and the processor, and the
// outcome rows must equal the reference `expected.csv` row for row. On a difference the lines go to
// storage/app/private/swops/replay-diff.txt (git-ignored): a real trace holds customer data, so the
// assertion only names the count.

$replay = function (string $folder): array {
	TraceSeeder::seed($folder);
	$driver = new TraceDriver;
	$actual = $driver->run($folder);
	$diff = [...$driver->problems(), ...Parity::compare(Parity::expected($folder), $actual)];
	if ($diff !== []) {
		$file = storage_path('app/private/swops/replay-diff.txt');
		File::ensureDirectoryExists(dirname($file));
		File::put($file, '# '.basename($folder).': '.count($diff)." difference(s)\n".implode("\n", $diff)."\n");
	}

	return $diff;
};

it('matches the reference on the synthetic trace', function () use ($replay) {
	$diff = $replay(__DIR__.'/fixtures/trace-synthetic');

	expect(count($diff))->toBe(0, count($diff).' difference(s), see storage/app/private/swops/replay-diff.txt');
});

it('matches the reference on the real trace', function () use ($replay) {
	$diff = $replay((string) env('SWOPS_REPLAY_TRACE'));

	expect(count($diff))->toBe(0, count($diff).' difference(s), see storage/app/private/swops/replay-diff.txt');
})->skip(! env('SWOPS_REPLAY_TRACE'), 'set SWOPS_REPLAY_TRACE to a trace folder');
