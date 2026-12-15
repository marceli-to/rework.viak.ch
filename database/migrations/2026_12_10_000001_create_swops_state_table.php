<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `swops_state`: the named times Software Ops keeps (see `App\Swops\Support\State`), one row each.
 */
return new class extends Migration
{
	public function up(): void
	{
		Schema::create('swops_state', function (Blueprint $table) {
			$table->string('name', 40)->primary();
			$table->dateTime('at');
			$table->timestamps();
		});
	}

	public function down(): void
	{
		Schema::dropIfExists('swops_state');
	}
};
