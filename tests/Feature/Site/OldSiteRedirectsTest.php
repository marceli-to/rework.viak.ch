<?php

declare(strict_types=1);

use App\Models\Course;
use App\Models\Software;
use App\Support\OldSiteRedirects;
use App\Support\Slug;

/**
 * The WordPress site that was visualisierungs-akademie.ch before legacy
 * ([[OldSiteRedirects]], 2026-12-16): Google Ads disapproved about 1000 ads
 * on `/category/bildung/` because it answered 404.
 */
function canonicalUrl(string $path): string
{
	return 'https://'.config('site.canonical_host').$path;
}

it('sends /category/bildung to the course list, with or without its slash', function (string $url) {
	$this->get($url)->assertStatus(301)->assertRedirect(canonicalUrl('/de/angebote/kurse'));
})->with(['/category/bildung/', '/category/bildung', '/Category/Bildung/', '/category/bildung/page/2/', '/category/bildung/feed/', '/bildung/']);

it('keeps the query string, so a Google Ads click is still counted', function () {
	$this->get('/category/bildung/?gclid=Cj0KCQ&utm_source=google')
		->assertStatus(301)
		->assertRedirect(canonicalUrl('/de/angebote/kurse?gclid=Cj0KCQ&utm_source=google'));
});

it('sends an old course page to its course, else to its Angebot, else to the list', function () {
	// The Angebot is on the site through another of its courses.
	$blender = Software::create(['title' => ['de' => 'Blender'], 'slug' => Slug::forTitles('Blender'), 'order' => 0, 'publish' => true]);
	Course::factory()->create(['slug' => ['de' => 'blender-modelingkurs'], 'publish' => true])->software()->attach($blender);

	$this->get('/bildung/blender-animation/')->assertRedirect(canonicalUrl('/de/angebote/blender'));

	$course = Course::factory()->create(['slug' => ['de' => 'blender-animationskurs'], 'publish' => true]);
	$this->get('/bildung/blender-animation/')->assertRedirect(canonicalUrl('/de/angebote/kurse/blender-animationskurs'));

	$course->update(['publish' => false]);
	$blender->update(['publish' => false]);
	$this->get('/bildung/blender-animation/')->assertRedirect(canonicalUrl('/de/angebote/kurse'));

	// A course the map does not name.
	$this->get('/bildung/social-media-marketing-fuer-kreative/')->assertRedirect(canonicalUrl('/de/angebote/kurse'));
});

it('takes the fixed pages, and the rest by its words', function (string $from, string $to) {
	$this->get($from)->assertStatus(301)->assertRedirect(canonicalUrl($to));
})->with([
	['/category/experts/', '/de/ueber-uns'],
	['/experts/peter-erni/', '/de/ueber-uns'],
	['/team/', '/de/ueber-uns'],
	['/kontakt/', '/de/kontakt'],
	['/impressum/', '/de/kontakt'],
	['/product-category/kurse/', '/de/angebote/kurse'],
	['/product/rhino-8/', '/de/angebote/software'],
	['/shop/', '/de/angebote/software'],
	['/category/fullservice/', '/de/angebote'],
	['/news/hello-world/', '/de/angebote'],
]);

it('leaves every other unknown path a 404', function () {
	$this->get('/nie-gesehen')->assertNotFound();
	$this->get('/bildungsreise')->assertNotFound();
	$this->get('/de/kontakt')->assertOk();
});

it('lists the same first segments in public/.htaccess', function () {
	preg_match('#!\^/\(([^)]+)\)\(/\|\$\)#', (string) file_get_contents(public_path('.htaccess')), $match);

	expect(explode('|', $match[1] ?? ''))->toEqualCanonicalizing(OldSiteRedirects::PREFIXES);
});
