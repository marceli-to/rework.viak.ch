<?php

declare(strict_types=1);

namespace App\Forms;

/**
 * *Seite «Lizenzen»* (#71, [[14-angebote]]): the Angebot's licence page. A
 * form of its own since 2026-11-17 (Marcel); its row in the *Software* list
 * shows only while the software has licence products.
 */
final class SoftwareLicencesPageSchema extends Schema
{
	public function fields(): array
	{
		return [
			// Both as on a course page (Oliver, 2026-12-14); empty, the title is «{Angebot} Lizenzen».
			Field::text('licences_title')->label('Titel')->rules(['max:255'])
				->with(['hint' => 'Leer: «… Lizenzen» mit dem Namen des Angebots.']),
			Field::text('licences_subtitle')->label('Subtitel')->rules(['max:255']),
			Field::textarea('licences_lead')->label('Einleitung')->rules(['max:1000'])
				->with(['rows' => 2, 'hint' => 'Neben dem Titel, z.B. «Corona Lizenzen für Einzelpersonen und Teams».']),
			Field::richtext('requirements')->label('Systemvoraussetzungen')
				->with(['headings' => true, 'hint' => 'Einmal für alle Lizenzen dieses Angebots.']),
			Field::textarea('licences_quote')->label('Zitatbox')->rules(['max:1000'])->with(['rows' => 2]),

			// For search alone, apart from Titel and Einleitung (#87, [[Seo::licencesTitle]]).
			Field::section('Metatags + SEO', [
				Field::text('licences_seo_title')->label('SEO - Titel')->rules(['max:255'])
					->with(['hint' => 'Der Titel im Google-Resultat. Leer: der Titel oben, und wenn auch der leer ist «… kaufen: Lizenzen & Preise» mit dem Namen des Angebots.']),
				Field::textarea('licences_seo_description')->label('SEO - Beschreibung')->rules(['max:1000'])
					->with(['rows' => 2, 'hint' => 'Der Text im Google-Resultat, höchstens 155 Zeichen. Leer: die Einleitung und dahinter «Ab CHF … exkl. MWST» mit dem tiefsten Preis.']),
			]),
		];
	}

	public function defaults(): array
	{
		return ['licences_title' => '', 'licences_subtitle' => '', 'licences_lead' => '', 'requirements' => '', 'licences_quote' => '', 'licences_seo_title' => '', 'licences_seo_description' => ''];
	}
}
