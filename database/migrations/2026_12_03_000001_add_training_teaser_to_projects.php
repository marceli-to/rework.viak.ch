<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A Vorhaben can end with the homepage's Firmenschulung teaser and its button
 * (Oliver, 2026-12-03: "Bei Team & Unternehmen habe ich zuunterst einen Link
 * eingefügt. Ein CTA wäre jedoch schöner"). Ticked by hand on the one that
 * wants it, so nothing is set here.
 */
return new class extends Migration
{
	public function up(): void
	{
		Schema::table('projects', function (Blueprint $table): void {
			$table->boolean('training_teaser')->default(false)->after('publish');
		});
	}

	public function down(): void
	{
		Schema::table('projects', function (Blueprint $table): void {
			$table->dropColumn('training_teaser');
		});
	}
};
