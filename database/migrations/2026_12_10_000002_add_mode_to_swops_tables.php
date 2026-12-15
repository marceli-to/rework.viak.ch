<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shadow run follows reality: each mode keeps its own rows (see `Session::movesStatus`).
 *
 * - **`swops_actions`**: `occurred_at`, the moment of the decision; a key is unique per mode.
 * - **`swops_history`**: `mode`, null for a real fact, else the mode of Software Ops' own row.
 * - **`swops_outcomes`**: `mode`.
 * - **`swops_alerts`**: `mode`; an alert is unique per mode.
 *
 * Each new unique index is added before the old one is dropped: on `swops_alerts` the old one
 * serves the foreign key on `licence_order_item_id`, and MySQL refuses to drop it first.
 */
return new class extends Migration
{
	public function up(): void
	{
		Schema::table('swops_actions', function (Blueprint $table): void {
			$table->dateTime('occurred_at')->nullable();
			$table->unique(['kind', 'key', 'mode']);
			$table->dropUnique(['kind', 'key']);
		});

		Schema::table('swops_history', function (Blueprint $table): void {
			$table->string('mode', 10)->nullable();
		});

		Schema::table('swops_outcomes', function (Blueprint $table): void {
			$table->string('mode', 10)->nullable();
		});

		Schema::table('swops_alerts', function (Blueprint $table): void {
			$table->string('mode', 10)->default('shadow');
			$table->unique(['licence_order_item_id', 'status', 'stage', 'mode']);
			$table->dropUnique(['licence_order_item_id', 'status', 'stage']);
		});
	}

	public function down(): void
	{
		Schema::table('swops_alerts', function (Blueprint $table): void {
			$table->unique(['licence_order_item_id', 'status', 'stage']);
			$table->dropUnique(['licence_order_item_id', 'status', 'stage', 'mode']);
			$table->dropColumn('mode');
		});

		Schema::table('swops_outcomes', function (Blueprint $table): void {
			$table->dropColumn('mode');
		});

		Schema::table('swops_history', function (Blueprint $table): void {
			$table->dropColumn('mode');
		});

		Schema::table('swops_actions', function (Blueprint $table): void {
			$table->unique(['kind', 'key']);
			$table->dropUnique(['kind', 'key', 'mode']);
			$table->dropColumn('occurred_at');
		});
	}
};
