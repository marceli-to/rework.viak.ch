<?php

declare(strict_types=1);

namespace Tests\Feature\Swops\Replay;

use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Compares the outcome rows of the Laravel run with the reference rows of a trace's `expected.csv`
 * (`_event_rows` of `flow/replay.py`, `EVENT_KEYS`). Order numbers and the digits after `pay:` and
 * `person_*:` lose their leading zeros (the app pads to six digits), times are compared to the second
 * in Europe/Zurich. Rows are grouped by time and event type, because the order of the outcomes of
 * one moment is not part of the contract, and sorted within a group; `detail` is free text and is
 * not compared.
 */
final class Parity
{
	/** The compared fields, after `time`. */
	public const FIELDS = ['event_type', 'rule', 'kind', 'reason', 'route', 'order_number', 'event_id'];

	private const ZONE = 'Europe/Zurich';

	/**
	 * One line per difference, plus a count line when the totals differ; empty when the rows match.
	 *
	 * @param  list<array<string, mixed>>  $expectedRows
	 * @param  list<array<string, mixed>>  $actualRows
	 * @return list<string>
	 */
	public static function compare(array $expectedRows, array $actualRows): array
	{
		$expected = self::groups($expectedRows);
		$actual = self::groups($actualRows);
		$keys = array_keys($expected + $actual);
		sort($keys);
		$lines = [];
		foreach ($keys as $key) {
			$want = $expected[$key] ?? [];
			$got = $actual[$key] ?? [];
			for ($i = 0, $n = max(count($want), count($got)); $i < $n; $i++) {
				$e = $want[$i] ?? null;
				$a = $got[$i] ?? null;
				if ($e !== null && $a !== null && $e !== $a) {
					$lines[] = "~ {$e['time']} {$e['event_type']}: expected ".self::show($e).' | actual '.self::show($a);
				} elseif ($a === null) {
					$lines[] = "- {$e['time']} {$e['event_type']}: expected ".self::show($e).', missing';
				} elseif ($e === null) {
					$lines[] = "+ {$a['time']} {$a['event_type']}: unexpected ".self::show($a);
				}
			}
		}
		if (count($expectedRows) !== count($actualRows)) {
			$lines[] = '# rows: expected '.count($expectedRows).', actual '.count($actualRows);
		}

		return $lines;
	}

	/**
	 * The rows of `{$folder}/expected.csv` (Python's `csv.writer`: doubled quotes, no escape character).
	 *
	 * @return list<array<string, string>>
	 */
	public static function expected(string $folder): array
	{
		$handle = fopen("{$folder}/expected.csv", 'r') ?: throw new RuntimeException("cannot read {$folder}/expected.csv");
		try {
			$header = fgetcsv($handle, null, ',', '"', '');
			$rows = [];
			while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
				if ($values === [null]) {
					continue;    // an empty line
				}
				$rows[] = array_combine($header, $values);
			}
		} finally {
			fclose($handle);
		}

		return $rows;
	}

	/**
	 * Normalised rows by `time|event_type`, each group sorted by event id, order number, kind and reason.
	 *
	 * @param  list<array<string, mixed>>  $rows
	 * @return array<string, list<array<string, string>>>
	 */
	private static function groups(array $rows): array
	{
		$groups = [];
		foreach ($rows as $row) {
			$n = self::normal($row);
			$groups[CarbonImmutable::parse($n['time'])->getTimestamp().'|'.$n['time'].'|'.$n['event_type']][] = $n;
		}
		foreach ($groups as &$group) {
			usort($group, function (array $a, array $b): int {
				foreach (['event_id', 'order_number', 'kind', 'reason'] as $field) {
					$c = strcmp($a[$field], $b[$field]);
					if ($c !== 0) {
						return $c;
					}
				}

				return 0;
			});
		}
		unset($group);

		return $groups;
	}

	/**
	 * @param  array<string, mixed>  $row
	 * @return array<string, string>
	 */
	private static function normal(array $row): array
	{
		$n = ['time' => CarbonImmutable::parse((string) $row['time'])->setTimezone(self::ZONE)->format('Y-m-d\TH:i:sP')];
		foreach (self::FIELDS as $field) {
			$n[$field] = (string) ($row[$field] ?? '');
		}
		$n['order_number'] = (string) preg_replace('/^0+(?=\d)/', '', $n['order_number']);
		$n['event_id'] = (string) preg_replace('/^(pay|person_[a-z]+):0+(?=\d)/', '$1:', $n['event_id']);

		return $n;
	}

	/** @param  array<string, string>  $row */
	private static function show(array $row): string
	{
		return "rule={$row['rule']} kind={$row['kind']} reason={$row['reason']} route={$row['route']} order={$row['order_number']} id={$row['event_id']}";
	}
}
