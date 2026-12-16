<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Text for the head and for structured data ([[09-public-site]] *SEO and GEO*).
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
}
