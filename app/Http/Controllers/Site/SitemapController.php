<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Project;
use App\Models\Software;
use App\Models\User;
use App\Support\SiteUrl;
use Illuminate\Http\Response;

/**
 * `/sitemap.xml` (`Todo.md`, *SEO*). Legacy has none: its `robots.txt` allows
 * everything and names nothing.
 *
 * Every page a guest can reach, per locale, on the canonical host, and nothing
 * else: the fixed pages, each **published** Vorhaben and course by its slug,
 * each **listed** expert. The queries are the pages' own (`published()`,
 * `publiclyListedExperts()`), so the sitemap cannot name a page that 404s.
 * Legacy's uuid course URLs are left out: they 301 to these.
 *
 * **No `lastmod`.** A course page changes when its dates do, not when the row
 * does, and the ported rows carry the port's timestamps. A wrong date is worse
 * than none, which search engines read as *unknown*.
 */
class SitemapController extends Controller
{
	public function __invoke(): Response
	{
		$urls = collect(config('site.locales'))->flatMap(fn (string $locale) => [
			SiteUrl::home($locale),
			...Project::query()->published()->ordered()->get()
				->map(fn (Project $project) => $project->getTranslation('slug', $locale, false))
				->filter()
				->map(fn (string $slug) => SiteUrl::project($slug, $locale)),
			// *Alle Angebote*, the catalogue's own page: missing here until
			// 2026-12-16 (*SEO audit*), reachable only through links.
			SiteUrl::offers($locale),
			SiteUrl::courses($locale),
			...Course::query()->published()->orderBy('order')->get()
				->map(fn (Course $course) => $course->getTranslation('slug', $locale, false))
				->filter()
				->map(fn (string $slug) => SiteUrl::course($slug, $locale)),
			SiteUrl::softwareIndex($locale),
			...Software::query()->onSite()->get()
				->map(fn (Software $software) => $software->getTranslation('slug', $locale, false))
				->filter()
				->map(fn (string $slug) => SiteUrl::software($slug, $locale)),
			// Its *Was ist …?* page, where it has the text (#70): meant as a way
			// in from Google, and missing here until 2026-12-15. The page's own
			// condition ([[SoftwareController::about]]).
			...Software::query()->onSite()->get()
				->filter(fn (Software $software) => filled($software->getTranslation('full_description', $locale, false)))
				->map(fn (Software $software) => $software->getTranslation('slug', $locale, false))
				->filter()
				->map(fn (string $slug) => SiteUrl::softwareAbout($slug, $locale)),
			// The licence page per Angebot (#71); a product is a block on it.
			...Software::query()->sellsLicences()->get()
				->map(fn (Software $software) => $software->getTranslation('slug', $locale, false))
				->filter()
				->map(fn (string $slug) => SiteUrl::licences($slug, $locale)),
			SiteUrl::about($locale),
			...User::query()->publiclyListedExperts()->get()
				->map(fn (User $expert) => SiteUrl::expert($expert, $locale)),
			SiteUrl::contact($locale),
			SiteUrl::training($locale),
		])->map(fn (string $path) => SiteUrl::canonical($path));

		return response()
			->view('site.sitemap', ['urls' => $urls])
			->header('Content-Type', 'application/xml; charset=UTF-8');
	}
}
