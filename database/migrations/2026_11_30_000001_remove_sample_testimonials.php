<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * **The eight sample testimonials go** (Marcel, 2026-11-30, [[04-content]]):
 * the made-up quotes of 2026-09-24 to 2026-10-09 (Sandra Keller, Thomas
 * Brunner, Andrea Keller, …), entered to show the cards before VIAK had real
 * ones. Testimonials reach production with `content:export` from staging, so
 * removing them on staging is what keeps them off the live site.
 *
 * By uuid, so a database without them (production before the import, a
 * fresh one) is untouched. Their placements on the Startseite, Firmenschulung
 * and course pages go with them; those sections stay empty until VIAK picks
 * real quotes. Not reversible: there is nothing to bring back.
 */
return new class extends Migration
{
	private const UUIDS = [
		'2047f3a7-3c38-4104-9eef-fe5fd7807b1c', // Marcel Stadelmann
		'8bcf9f11-03f7-492c-a165-d3d8a610121b', // Sandra Keller
		'8100b07c-e317-4c07-baa0-7ce18cf6aeb0', // Thomas Brunner
		'b453f2c3-2f1f-45d6-9cb9-1855dbfb714d', // Lea Meier
		'64c5c4c3-6250-43a5-bf4c-3922cc082cdd', // Marco Rossi, Studio Rossi
		'edacd1a7-c335-464c-be1c-640c27209f3f', // Nadia Huber
		'b11734af-2c6b-4cde-8fe9-aac7bf34bcb2', // Andrea Keller
		'7e0c4f81-0fe1-436a-be8a-ce715b13db21', // Marco Rossi, Architekt
	];

	public function up(): void
	{
		$ids = DB::table('testimonials')->whereIn('uuid', self::UUIDS)->pluck('id');

		DB::table('testimonial_placements')->whereIn('testimonial_id', $ids)->delete();
		DB::table('testimonials')->whereIn('id', $ids)->delete();
	}

	public function down(): void {}
};
