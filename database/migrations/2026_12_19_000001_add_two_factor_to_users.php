<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two-factor sign-in for admins ([[21-security]], *Two-factor for admins*; TASK-9).
 *
 * **On `users`, Fortify's three columns** as its own migration names them, so
 * its trait and its challenge read them unchanged: the secret and the
 * recovery codes, both encrypted with the app key, and when the first code
 * confirmed the secret. A secret without that date is a setup not finished,
 * and asks for nothing at sign-in.
 *
 * **`trusted_browsers`**: a browser that gave a correct code is not asked again
 * for 30 days ([[TrustedBrowsers]]). The cookie holds a random token; this
 * table holds its SHA-256 only, so a copy of the database trusts nobody.
 */
return new class extends Migration
{
	public function up(): void
	{
		Schema::table('users', function (Blueprint $table) {
			$table->text('two_factor_secret')->nullable()->after('password');
			$table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
			$table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
		});

		Schema::create('trusted_browsers', function (Blueprint $table) {
			$table->id();
			$table->foreignId('user_id')->constrained()->cascadeOnDelete();
			$table->char('token_hash', 64)->unique();
			// What the profile shows to tell two browsers apart: the User-Agent, cut.
			$table->string('label', 255);
			// `dateTime`, not `timestamp`: production's MariaDB runs with
			// `explicit_defaults_for_timestamp=0`, where a second `timestamp NOT
			// NULL` is refused and a first one silently gets `ON UPDATE
			// CURRENT_TIMESTAMP` ([[21-security]], deploy of 2026-12-19).
			$table->dateTime('last_used_at');
			$table->dateTime('expires_at')->index();
			$table->timestamps();
		});
	}

	public function down(): void
	{
		Schema::dropIfExists('trusted_browsers');

		Schema::table('users', function (Blueprint $table) {
			$table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']);
		});
	}
};
