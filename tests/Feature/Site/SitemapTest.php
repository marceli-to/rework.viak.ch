<?php

declare(strict_types=1);

use App\Models\Course;
use App\Models\ExpertProfile;
use App\Models\LicenceProduct;
use App\Models\LicenceVariant;
use App\Models\Project;
use App\Models\Software;
use App\Models\User;

/**
 * `/sitemap.xml` (`Todo.md`, *SEO*): every public page on the canonical host,
 * nothing a guest cannot open, and each URL the one its page calls canonical.
 */
function sitemapUrls(): array
{
	$response = test()->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

	return array_map('strval', simplexml_load_string($response->getContent())->xpath('//*[local-name()="loc"]'));
}

beforeEach(function () {
	$this->course = Course::factory()->create(['title' => ['de' => 'Rhino Einstiegskurs'], 'slug' => ['de' => 'rhino-einstiegskurs']]);
	Course::factory()->unpublished()->create(['title' => ['de' => 'Entwurf'], 'slug' => ['de' => 'entwurf']]);
	Project::factory()->create(['slug' => ['de' => 'raeume-visualisieren']]);
	Project::factory()->create(['slug' => ['de' => 'vorhaben-entwurf'], 'publish' => false]);

	// A software with a licence to order has a page, and so does the licence;
	// one with neither a licence nor a course has none.
	// Rhino has the text for a *Was ist …?* page; SketchUp has not.
	$rhino = Software::create(['title' => ['de' => 'Rhinoceros'], 'publish' => true, 'full_description' => ['de' => '<p>Rhino ist ein CAD-Programm.</p>']]);
	LicenceVariant::factory()->create(['licence_product_id' => LicenceProduct::factory()->create(['software_id' => $rhino->id, 'slug' => ['de' => 'rhinoceros-8']])->id]);
	Software::create(['title' => ['de' => 'SketchUp'], 'publish' => true]);

	$this->expert = User::factory()->expert()->create(['first_name' => 'Remo', 'last_name' => 'Kast']);
	ExpertProfile::factory()->for($this->expert)->create();
	$hidden = User::factory()->expert()->create(['first_name' => 'Nicht', 'last_name' => 'Sichtbar']);
	ExpertProfile::factory()->for($hidden)->create(['visible' => false]);
});

it('names the fixed pages, the published Vorhaben, courses and software and the listed experts, on the canonical host', function () {
	$host = 'https://'.config('site.canonical_host');

	expect(sitemapUrls())->toEqualCanonicalizing([
		"{$host}/de",
		"{$host}/de/vorhaben/raeume-visualisieren",
		"{$host}/de/angebote",
		"{$host}/de/angebote/kurse",
		"{$host}/de/angebote/kurse/rhino-einstiegskurs",
		"{$host}/de/angebote/software",
		"{$host}/de/angebote/rhinoceros",
		"{$host}/de/angebote/rhinoceros/was-ist-rhinoceros",
		"{$host}/de/angebote/software/rhinoceros",
		"{$host}/de/ueber-uns",
		"{$host}/de/experte/remo-kast/{$this->expert->uuid}",
		"{$host}/de/kontakt",
		"{$host}/de/firmenschulung",
	]);
});

it('names only pages that open, each under the URL it calls canonical', function () {
	foreach (sitemapUrls() as $url) {
		$path = parse_url($url, PHP_URL_PATH);

		$this->get($path)->assertOk()->assertSee('<link rel="canonical" href="'.$url.'">', false);
	}
});

it('gives every page in it structured data that parses, naming the school', function () {
	foreach (sitemapUrls() as $url) {
		$html = $this->get(parse_url($url, PHP_URL_PATH))->getContent();

		expect(preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match))->toBe(1, $url);

		$graph = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR)['@graph'];

		expect(collect($graph)->pluck('@id'))->toContain('https://'.config('site.canonical_host').'/#organization');
	}
});

/**
 * A free *Demoversion* is a variant like the rest and costs 0. As an offer it
 * was the lowest on the page, the one Google shows as the price ([[18-seo]],
 * *Titles and descriptions of the licence pages*, 2026-12-17).
 */
it('offers a licence at its price and leaves the free demo out of the offers', function () {
	$software = Software::create(['title' => ['de' => 'Enscape'], 'publish' => true]);
	$product = LicenceProduct::factory()->create(['software_id' => $software->id, 'slug' => ['de' => 'enscape']]);
	LicenceVariant::factory()->create(['licence_product_id' => $product->id, 'price' => '520.00']);
	LicenceVariant::factory()->demo()->create(['licence_product_id' => $product->id]);

	// Only a demo to order: a page, but nothing for sale on it.
	$demoOnly = Software::create(['title' => ['de' => 'Karamba3D'], 'publish' => true]);
	LicenceVariant::factory()->demo()->create(['licence_product_id' => LicenceProduct::factory()->create(['software_id' => $demoOnly->id])->id]);

	$products = fn (string $path) => collect(json_decode(
		str($this->get($path)->assertOk()->getContent())->betweenFirst('<script type="application/ld+json">', '</script>')->toString(),
		true,
		flags: JSON_THROW_ON_ERROR,
	)['@graph'])->where('@type', 'Product')->values();

	$enscape = $products('/de/angebote/software/enscape');

	expect($enscape)->toHaveCount(1)
		->and(collect($enscape[0]['offers'])->pluck('price')->all())->toBe(['520.00'])
		->and($products('/de/angebote/software/karamba3d'))->toBeEmpty();
});

it('is named in robots.txt in production, where everything may be crawled', function () {
	app()->detectEnvironment(fn () => 'production');

	$this->get('/robots.txt')
		->assertOk()
		->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
		->assertSee("Disallow:\n\nSitemap: https://visualisierungs-akademie.ch/sitemap.xml", false);
});

it('disallows everything in robots.txt outside production', function () {
	$this->get('/robots.txt')
		->assertOk()
		->assertSee("User-agent: *\nDisallow: /\n", false)
		->assertDontSee('Sitemap');
});
