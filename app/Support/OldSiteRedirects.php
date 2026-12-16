<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Where a URL of the WordPress site that was visualisierungs-akademie.ch
 * before legacy goes (2026-12-16, `.rework/09-public-site.md` *Old WordPress
 * URLs*). They answered 404 on the canonical host, and Google Ads still
 * sends people to some: `/category/bildung/` (about 1000 ads, disapproved as
 * *Destination not working*) and nine `/bildung/{course}/` pages.
 *
 * The paths come from the Wayback Machine's index of the host and from the
 * ads' final URLs (Windsor.ai, 2026-12-16). The same chains as
 * [[ShopRedirects]], the first alternative on the site wins, so a course
 * that is unpublished later sends its old URL to its Angebot instead.
 *
 * **Anything else under these first segments** goes by its words: a course
 * word to the course list, the shop's own words (and `/product`, `/shop`) to
 * the software list, the rest to *Alle Angebote*. Only these segments reach
 * this class ([[PREFIXES]]); every other unknown path stays a 404.
 */
class OldSiteRedirects
{
	/**
	 * First path segments the WordPress site used, plus WooCommerce's, which
	 * Google Ads might still hold. `public/.htaccess` lists the same ones, so
	 * `/category/bildung/` reaches Laravel with its slash: one 301, not two.
	 */
	public const PREFIXES = [
		'bildung', 'category', 'experts', 'news', 'page', 'feed',
		'about', 'team', 'kontakt', 'impressum', 'denkpinsel',
		'product', 'product-category', 'shop',
	];

	/**
	 * `/bildung/{slug}` was one course on the WordPress site; the ads hold
	 * these. Each to the course that replaced it, else its Angebot.
	 *
	 * @return array<string, string>
	 */
	private static function map(): array
	{
		$courses = 'path:'.SiteUrl::courses('de');
		$about = 'path:'.SiteUrl::about('de');
		$contact = 'path:'.SiteUrl::contact('de');

		return [
			'/category/bildung' => $courses,
			'/bildung' => $courses,
			'/bildung/aftereffects' => 'course:after-effects-ae-einstiegskurs|software:adobe-after-effects|'.$courses,
			'/bildung/architekturvisualisierung' => 'course:geheimnisse-der-architekturvisualisierung|software:architekturvisualisierung|'.$courses,
			'/bildung/blender-animation' => 'course:blender-animationskurs|software:blender|'.$courses,
			'/bildung/blender-einfuehrungskurs' => 'course:blender-einfuhrungskurs|software:blender|'.$courses,
			// The advanced course has no successor of one name; the Angebot lists modeling and rendering.
			'/bildung/blender-vertiefung' => 'software:blender|'.$courses,
			'/bildung/rhino-grasshopper-einsteiger' => 'course:rhino-grasshopper-einstiegskurs|software:rhinoceros|'.$courses,
			'/bildung/rhino-win-einsteiger' => 'course:rhino-einstiegskurs-basics-fur-praktikerinnen|software:rhinoceros|'.$courses,
			'/bildung/sketchup' => 'course:sketchup-kurs-einstieg-in-3d|software:sketchup-pro|'.$courses,
			'/bildung/vr_architektur' => 'software:architekturvisualisierung|'.$courses,
			'/bildung/vray-for-sketchup' => 'software:v-ray|'.$courses,
			'/category/experts' => $about,
			'/category/team' => $about,
			'/experts' => $about,
			'/team' => $about,
			'/about' => $about,
			'/kontakt' => $contact,
			'/impressum' => $contact,
		];
	}

	/** @return array{target: string, via: string, fallback: bool} */
	public static function resolve(string $path): array
	{
		$path = ShopRedirects::normal($path);
		$chain = self::map()[$path] ?? self::byWords($path);

		return ShopRedirects::follow($chain)
			?? ['target' => SiteUrl::offers('de'), 'via' => 'nothing in the chain', 'fallback' => true];
	}

	/** The route's pattern for `{path}`: one of [[PREFIXES]], then anything. */
	public static function pattern(): string
	{
		return '(?i:'.implode('|', array_map(fn (string $prefix) => preg_quote($prefix, '#'), self::PREFIXES)).')(?:/.*)?';
	}

	private static function byWords(string $path): string
	{
		return match (true) {
			// Under a mapped page: its feed, its page 2, a course nobody listed.
			str_starts_with($path, '/category/bildung/'), str_starts_with($path, '/bildung/') => 'path:'.SiteUrl::courses('de'),
			str_starts_with($path, '/experts/') => 'path:'.SiteUrl::about('de'),
			(bool) preg_match('/kurs|bildung|schulung|seminar|workshop|training|course/', $path) => 'path:'.SiteUrl::courses('de'),
			(bool) preg_match('#^/(product|product-category|shop)(/|$)|software|lizenz|licen|plugin|produkt#', $path) => 'path:'.SiteUrl::softwareIndex('de'),
			default => 'path:'.SiteUrl::offers('de'),
		};
	}
}
