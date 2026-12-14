<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * **A title and a subtitle for the licence page and *Was ist …?*** (Oliver,
 * 2026-12-14, [[14-angebote]]), as a course page has them: both editable.
 * Empty, each page keeps the title it is given now (*{Angebot} Lizenzen*,
 * *Was ist {Angebot}?*) and shows no subtitle, so nothing changes until a
 * field is filled. The Angebot page's own subtitle is `subtitle`, there since
 * 2026-10-08.
 */
return new class extends Migration
{
	public function up(): void
	{
		Schema::table('software', function (Blueprint $table) {
			$table->json('licences_title')->nullable()->after('licences_intro');
			$table->json('licences_subtitle')->nullable()->after('licences_title');
			$table->json('about_title')->nullable()->after('full_description');
			$table->json('about_subtitle')->nullable()->after('about_title');
		});
	}

	public function down(): void
	{
		Schema::table('software', fn (Blueprint $table) => $table->dropColumn(['licences_title', 'licences_subtitle', 'about_title', 'about_subtitle']));
	}
};
