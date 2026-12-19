<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `bookings.booked_at` and `checkouts.completed_at` stop moving with every
 * update of their row.
 *
 * Both were made `timestamp NOT NULL`, the only such column in their table.
 * Production's MariaDB 10.6 runs with `explicit_defaults_for_timestamp=0`,
 * which gives that column `DEFAULT current_timestamp() ON UPDATE
 * current_timestamp()` without a word, so marking an attendance rewrote the
 * booking's date (three bookings by 2026-12-19, put back by hand from legacy:
 * `Deploy.md`). Local MySQL 8 does not, which is why no test saw it.
 *
 * `dateTime` has no such default. The values the app reads stay as they are:
 * the connection's session runs in UTC and the app writes local time into it,
 * so a `timestamp` holds exactly the string the app wrote, and the change
 * copies that string.
 */
return new class extends Migration
{
	public function up(): void
	{
		Schema::table('bookings', function (Blueprint $table) {
			$table->dateTime('booked_at')->change();
		});

		Schema::table('checkouts', function (Blueprint $table) {
			$table->dateTime('completed_at')->change();
		});
	}

	public function down(): void
	{
		Schema::table('bookings', function (Blueprint $table) {
			$table->timestamp('booked_at')->change();
		});

		Schema::table('checkouts', function (Blueprint $table) {
			$table->timestamp('completed_at')->change();
		});
	}
};
