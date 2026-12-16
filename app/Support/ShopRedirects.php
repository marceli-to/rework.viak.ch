<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Course;
use App\Models\LicenceProduct;
use App\Models\LicenceVariant;
use App\Models\Software;
use Illuminate\Database\Eloquent\Builder;

/**
 * Where an old 3d-software.ch URL goes ([[05-licences]] *This replaces
 * 3d-software.ch*; the client's page tree of 2026-11-12, `.rework/Deploy.md`).
 *
 * `database/data/shop-redirects.json` maps each old path (lower case, no
 * trailing slash) to a chain of targets, the first that is on the site wins:
 *
 * - `sku:RHN-1003`: the licence page of the product holding that article
 *   number. Resolved now, not when the map was written, so a product VIAK
 *   adds later (Rhino 9) catches its old URL by itself, and a renamed slug
 *   does not break it;
 * - `licence:drakon`: a licence page by slug;
 * - `software:rhinoceros`: an Angebot page;
 * - `course:blender-animationskurs`: a published course's page (2026-12-16,
 *   for the old WordPress site's `/bildung/…`, [[OldSiteRedirects]]);
 * - `path:/de/kontakt`: a fixed page.
 *
 * **A product path the map does not name goes by its article number**
 * (2026-12-15, `.rework/09-public-site.md` *SEO and GEO*). Shopware serves
 * one product under every name it ever had, `/public/{name}/{article}`, and
 * Google holds some of the other names: four that rank were missing from the
 * map, among them `Enscape-ArchDesign-Collection-…/ENC-1012` where the map
 * has `enscape-collection-…/enc-1012`. So an unknown path whose last segment
 * is an article number takes the chain of a mapped path with the same
 * number, and failing that `sku:` it directly.
 *
 * **Anything else the map does not name, or whose chain finds nothing, goes
 * to the software list**: the old shop's place on the new site. Maxwell's
 * pages are not in the map (the client: deactivate Maxwell, ignore it for
 * the redirects), so they land there too.
 */
class ShopRedirects
{
	/** @var array<string, string>|null */
	private static ?array $map = null;

	/**
	 * `via` is the alternative that hit; `fallback` when it was not the first.
	 *
	 * @return array{target: string, via: string, fallback: bool}
	 */
	public static function resolve(string $path): array
	{
		$chain = self::map()[self::normal($path)] ?? self::byArticle($path);

		if ($chain === null) {
			return ['target' => SiteUrl::softwareIndex('de'), 'via' => 'unmapped', 'fallback' => true];
		}

		return self::follow($chain)
			?? ['target' => SiteUrl::softwareIndex('de'), 'via' => 'nothing in the chain', 'fallback' => true];
	}

	/**
	 * The first alternative of a chain that is on the site, or null. Shared
	 * with the old WordPress site's map ([[OldSiteRedirects]]).
	 *
	 * @return array{target: string, via: string, fallback: bool}|null
	 */
	public static function follow(string $chain): ?array
	{
		foreach (explode('|', $chain) as $position => $alternative) {
			if ($target = self::target($alternative)) {
				return ['target' => $target, 'via' => $alternative, 'fallback' => $position > 0];
			}
		}

		return null;
	}

	/** @return array<string, string> */
	public static function map(): array
	{
		return self::$map ??= json_decode(
			(string) file_get_contents(database_path('data/shop-redirects.json')),
			true,
			flags: JSON_THROW_ON_ERROR,
		);
	}

	/**
	 * The chain for an unmapped path that ends in an article number: a mapped
	 * path's with the same number, else the number itself. Shopware's are
	 * three characters and four or five digits (`RHN-1121`, `C4D-1101`,
	 * `LUM-10260`) or its own `SW10267`.
	 */
	private static function byArticle(string $path): ?string
	{
		$article = basename(self::normal($path));

		if (! preg_match('/^(?:[a-z0-9]{3}-\d{4,5}|sw\d{5})$/', $article)) {
			return null;
		}

		foreach (self::map() as $mapped => $chain) {
			if (str_ends_with($mapped, '/'.$article)) {
				return $chain;
			}
		}

		return 'sku:'.mb_strtoupper($article);
	}

	public static function normal(string $path): string
	{
		$path = rtrim(mb_strtolower('/'.ltrim($path, '/')), '/');

		return $path === '' ? '/' : $path;
	}

	private static function target(string $alternative): ?string
	{
		[$kind, $value] = explode(':', $alternative, 2);

		return match ($kind) {
			'sku' => self::bySku($value),
			'licence' => self::licence(self::products()->where('slug->de', $value)->first()),
			'software' => Software::query()->onSite()->where('slug->de', $value)->exists() ? SiteUrl::software($value, 'de') : null,
			'course' => Course::query()->published()->where('slug->de', $value)->exists() ? SiteUrl::course($value, 'de') : null,
			'path' => $value,
			default => throw new \UnexpectedValueException("Unknown target «{$alternative}»."),
		};
	}

	private static function bySku(string $sku): ?string
	{
		$variant = LicenceVariant::query()
			->where('sku', $sku)
			->whereHas('product', fn (Builder $product) => $product->listed()->whereHas('software', fn (Builder $software) => $software->published()))
			->with('product')
			->first();

		return self::licence($variant?->product);
	}

	/** @return Builder<LicenceProduct> as the licence page finds them ([[LicenceController::onSite]]) */
	private static function products(): Builder
	{
		return LicenceProduct::query()->listed()->whereHas('software', fn (Builder $software) => $software->published());
	}

	private static function licence(?LicenceProduct $product): ?string
	{
		return $product ? SiteUrl::licence($product, 'de') : null;
	}
}
