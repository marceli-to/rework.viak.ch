<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/**
 * No `timestamp NOT NULL` without a default, in any table.
 *
 * Production's MariaDB 10.6 runs with `explicit_defaults_for_timestamp=0`:
 * there the first such column of a table silently becomes `DEFAULT
 * current_timestamp() ON UPDATE current_timestamp()`, so it moves with every
 * update of the row (`bookings.booked_at` until 2026-12-19), and a second one
 * is refused, which stops the deploy halfway through a migration
 * (`trusted_browsers`, the same day). The tests run MySQL 8, where neither
 * shows, so this asks the schema instead: `dateTime`, a nullable
 * `timestamp`, or one with `useCurrent()` ([[Deploy]]).
 */
it('has no timestamp column that production’s MariaDB would give an ON UPDATE or refuse', function () {
	$columns = collect(DB::select(
		'select table_name as t, column_name as c from information_schema.columns
		where table_schema = database() and data_type = ? and is_nullable = ? and column_default is null',
		['timestamp', 'NO'],
	))->map(fn (object $row) => "{$row->t}.{$row->c}");

	expect($columns->all())->toBe([]);
});
