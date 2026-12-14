<?php

declare(strict_types=1);

namespace App\Forms;

/**
 * *Seite «Was ist …?»* (#70, [[14-angebote]]): one text, its own page,
 * linked from the Angebot's. A form of its own since 2026-11-17 (Marcel).
 */
final class SoftwareAboutPageSchema extends Schema
{
	public function fields(): array
	{
		return [
			// Both as on a course page (Oliver, 2026-12-14); empty, the title is «Was ist {Angebot}?».
			Field::text('about_title')->label('Titel')->rules(['max:255'])
				->with(['hint' => 'Leer: «Was ist …?» mit dem Namen des Angebots.']),
			Field::text('about_subtitle')->label('Subtitel')->rules(['max:255']),
			Field::richtext('full_description')->label('Text')
				->with(['headings' => true, 'hint' => 'Leer: keine Seite und kein Link.']),
		];
	}

	public function defaults(): array
	{
		return ['about_title' => '', 'about_subtitle' => '', 'full_description' => ''];
	}
}
