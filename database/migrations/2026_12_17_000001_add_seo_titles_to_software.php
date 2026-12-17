<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * **A title and a description for search, apart from heading and
 * Einleitung** (#87, 2026-12-17, [[18-seo]] *Titles and descriptions of the
 * licence pages*):
 *
 * - `seo_title`: the Angebot page's `<title>`. Empty, the Angebot's name as
 *   before.
 * - `licences_seo_title`, `licences_seo_description`: the licence page's.
 *   Until now its `<title>` was its `h1` and its description the visible
 *   *Einleitung*, so neither could say *kaufen* or a price without the page
 *   saying it too. Empty, [[Seo::licencesTitle]] and
 *   [[Seo::licencesDescription]] write them.
 */
return new class extends Migration
{
	public function up(): void
	{
		Schema::table('software', function (Blueprint $table) {
			$table->json('seo_title')->nullable()->after('licence_note');
			$table->json('licences_seo_title')->nullable()->after('licences_quote');
			$table->json('licences_seo_description')->nullable()->after('licences_seo_title');
		});
	}

	public function down(): void
	{
		Schema::table('software', fn (Blueprint $table) => $table->dropColumn(['seo_title', 'licences_seo_title', 'licences_seo_description']));
	}
};
