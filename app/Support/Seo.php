<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Software;
use Illuminate\Support\Str;

/**
 * Text for the head and for structured data ([[18-seo]] *SEO and GEO*).
 */
final class Seo
{
	/**
	 * A rich-text field as one line of plain text, cut at `$limit`: a meta
	 * description, or a `description` in JSON-LD.
	 *
	 * **Entities are decoded** before Blade escapes the result again. The
	 * editor stores `&amp;`, and stripping the tags alone left it in, so the
	 * *Was ist Rhinoceros?* page told Google about *McNeel &amp;amp;
	 * Associates* (found 2026-12-11).
	 *
	 * **Cut at a word, with one `…`**: the layout runs every page's
	 * description through here since the audit of 2026-12-16, and the
	 * editors' `seo_description` carried line breaks and ran to 315
	 * characters. Google shows about 155.
	 */
	public static function excerpt(?string $html, int $limit = 155): string
	{
		$text = strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>', '</h2>', '</h3>'], ' ', (string) $html));
		$text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));

		return Str::limit($text, $limit, '…', preserveWords: true);
	}

	/**
	 * **The licence page's `<title>`** (#87, 2026-12-17, [[18-seo]] *Titles
	 * and descriptions of the licence pages*): VIAK's *SEO - Titel*; without
	 * one the heading VIAK wrote; without that either *{Angebot} kaufen:
	 * Lizenzen & Preise*.
	 *
	 * Until then all 23 pages said *{Angebot} Lizenzen*, the default heading,
	 * and none said that this is where to buy. The heading itself stays
	 * *{Angebot} Lizenzen* (`site/licences/show.blade.php`).
	 *
	 * **Only with a price to show**: an Angebot whose licences are all *Preis
	 * auf Anfrage*, or a demo alone, keeps *{Angebot} Lizenzen*.
	 */
	public static function licencesTitle(Software $software, ?string $locale = null): string
	{
		$locale ??= app()->getLocale();
		$angebot = $software->getTranslation('title', $locale);

		return self::text($software, 'licences_seo_title', $locale)
			?: self::text($software, 'licences_title', $locale)
			?: ($software->licenceFrom() !== null ? "{$angebot} kaufen: Lizenzen & Preise" : "{$angebot} Lizenzen");
	}

	/**
	 * **The licence page's description** (#87): VIAK's *SEO - Beschreibung*;
	 * without one the *Einleitung* and after it *Ab CHF … exkl. MWST*, the
	 * lowest price as the page's tiles say it ([[Software::licenceFrom]]: no
	 * demo, an Ausbildungslizenz only where there is nothing else). 13 of the
	 * 23 leads were under 70 characters and none named a price.
	 *
	 * **The lead is cut to leave the price its room**: the layout cuts every
	 * description at 160, and V-Ray's lead alone is 161. Without a lead the
	 * heading stands in for it; without a price the lead alone, as before.
	 */
	public static function licencesDescription(Software $software, ?string $locale = null): ?string
	{
		$locale ??= app()->getLocale();

		if (($own = self::text($software, 'licences_seo_description', $locale)) !== '') {
			return $own;
		}

		$lead = self::text($software, 'licences_lead', $locale);
		$from = $software->licenceFrom();

		if ($from === null) {
			return $lead ?: null;
		}

		$price = 'Ab CHF '.number_format((float) $from, 2, '.', "'").' exkl. '.config('invoice.vat_label').'.';
		$lead = $lead ?: (self::text($software, 'licences_title', $locale) ?: $software->getTranslation('title', $locale).' Lizenzen');
		// 160, less the price, the space before it and the `…` or `.` the lead may gain.
		$lead = self::excerpt($lead, 158 - mb_strlen($price));

		return $lead.(preg_match('/[.!?…:]$/u', $lead) ? '' : '.').' '.$price;
	}

	/** One of a software's plain texts, trimmed; empty when it has none. */
	private static function text(Software $software, string $field, string $locale): string
	{
		return trim((string) $software->getTranslation($field, $locale, false));
	}
}
