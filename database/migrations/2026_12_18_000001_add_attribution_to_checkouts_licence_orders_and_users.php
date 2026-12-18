<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where the visit came from ([[11-tracking]] step 3, [[Attribution]]): the
 * landing page, the referring host, `utm_*` and the click id, copied from
 * the session onto a course checkout, a licence order and a new account.
 *
 * On all three, because a licence-only purchase makes no `Checkout` and a
 * signup makes neither. Null on everything older, on what VIAK enters in the
 * dashboard, and on the shop's ported orders: nobody arrived for those.
 */
return new class extends Migration
{
	private const TABLES = ['checkouts', 'licence_orders', 'users'];

	public function up(): void
	{
		foreach (self::TABLES as $name) {
			Schema::table($name, fn (Blueprint $table) => $table->json('attribution')->nullable());
		}
	}

	public function down(): void
	{
		foreach (self::TABLES as $name) {
			Schema::table($name, fn (Blueprint $table) => $table->dropColumn('attribution'));
		}
	}
};
