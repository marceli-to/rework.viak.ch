<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RAV addresses (Oliver, 2026-12-08, answered 2026-12-14): a Zusatzzeile
 * (*Postfach 2533*, *Scancenter*) and an e-mail that is printed under the
 * address on the invoice. The street becomes optional in the forms; the
 * column was nullable already. See [[08-accounts]].
 */
return new class extends Migration
{
	public function up(): void
	{
		Schema::table('user_addresses', function (Blueprint $table) {
			$table->string('extra_line')->nullable()->after('company');
			$table->string('email')->nullable()->after('country_code');
		});
	}

	public function down(): void
	{
		Schema::table('user_addresses', function (Blueprint $table) {
			$table->dropColumn(['extra_line', 'email']);
		});
	}
};
