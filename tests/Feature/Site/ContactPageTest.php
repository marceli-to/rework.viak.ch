<?php

declare(strict_types=1);

use App\Support\SiteUrl;

/**
 * The Kontakt page ([[09-public-site]]).
 *
 * Static copy and a map, measured against production on 2026-09-24. What is
 * asserted is what the measurement cannot see: that the legal copy came across
 * whole, that its one download resolves, that the shut blocks start shut, and
 * that the map only reaches for Google when there is a key to reach with.
 */
it('renders on legacy’s url, and the nav lights Kontakt', function () {
	$response = $this->get('/de/kontakt')
		->assertOk()
		->assertSee('<title>Kontakt • Visualisierungs-Akademie</title>', false)
		->assertSee('>Kontakt</h1>', false)
		->assertSee('Get in touch');

	expect($response->getContent())->toMatch('/<a[^>]*href="\/de\/kontakt"[^>]*text-teal/s');
});

it('carries the address, and the phone and mail as links', function () {
	$this->get('/de/kontakt')
		->assertSee('Limmatstrasse 291<br>CH-8005 Zürich', false)
		->assertSee('href="tel:+41435014040"', false)
		->assertSee('href="mailto:hallo@visualisierungs-akademie.ch"', false);
});

it('opens Anreise and leaves Impressum shut, without a flash', function () {
	$html = $this->get('/de/kontakt')->getContent();

	expect($html)
		->toContain('x-data="{ open: true }"')
		->and(substr_count($html, 'x-data="{ open: false'))->toBe(1)
		// A shut block is cloaked, or it paints open for a frame first.
		->and(preg_match_all('/<div x-show="open"\s+x-cloak\s*>/', $html))->toBe(1);
});

/**
 * The policy is the last block of the page, shut, and nothing said it was
 * there (Christoph, 2026-12-18). The homepage's footer and the cookie banner
 * link to these two fragments; a browser cannot scroll to a hidden element,
 * so the block opens for them first.
 */
it('names the Datenschutz in the block that holds it, and opens it for either fragment', function () {
	$html = $this->get('/de/kontakt')->assertSee('Impressum und Datenschutz')->getContent();

	// The block itself, and the policy's card inside it.
	expect($html)->toMatch('/<section[^>]*\bid="impressum"/')
		->toMatch('/<article[^>]*\bid="datenschutz"/')
		->toContain('.includes(id)) { this.open = true;')
		->toContain('x-init="reveal()"')
		->toContain('@hashchange.window="reveal()"')
		// Only that block listens: the two above it open as they always did.
		->and(substr_count($html, 'reveal()"'))->toBe(2);

	expect(strpos($html, 'id="impressum"'))->toBeLessThan(strpos($html, 'id="datenschutz"'));
});

it('leaves Über uns to its own page', function () {
	$this->get('/de/kontakt')->assertDontSee('Seit 20 Jahren dabei und doch brandneu!');
});

/**
 * Converted from legacy's `__()`-wrapped partials by script. A dropped or
 * doubled quote there would lose a paragraph silently, so the checks sit at
 * the start, the middle and the very end of the longest one.
 */
it('carries the Impressum and the whole Datenschutzerklärung', function () {
	$this->get('/de/kontakt')
		->assertSee('MWST-Nr. CHE-110.279.761 MWST')
		->assertSee('1. Kontaktadressen')
		->assertSee('8.3 Zählpixel')
		->assertSee('Wir können diese Datenschutzerklärung jederzeit anpassen und ergänzen.');
});

/** Oliver Baumberger is Geschäftsführer, no longer Oliver Schmid (Christoph, 2026-12-19). */
it('names Oliver Baumberger as responsible, in the Impressum and the policy', function () {
	$html = $this->get('/de/kontakt')
		->assertSee('Oliver Baumberger, Geschäftsführer')
		->assertDontSee('oliver.schmid@visualisierungs-akademie.ch')
		->getContent();

	expect(substr_count($html, '<strong>Oliver Baumberger</strong>'))->toBe(2)
		->and(substr_count($html, 'mailto:baumberger@viak.ch'))->toBe(3);
});

it('links the AGB to a file that exists, at legacy’s path', function () {
	$path = '/media/downloads/Visualisierungs-Akademie_AGB_Jul24.pdf';

	$this->get('/de/kontakt')->assertSee('href="'.$path.'"', false);

	expect(public_path($path))->toBeFile();
});

it('sends legacy’s privacy PDFs to the policy on this page', function (string $file) {
	$this->get('/media/downloads/'.$file)->assertStatus(301)->assertRedirect('/de/kontakt');
})->with(['Visualisierungs-Akademie_Datenschutzerklaerung.pdf', 'Visualisierungs-Akademie_Datenschutzerklaerung_Feb23.pdf']);

it('draws the map’s box without a key, and nothing of Google’s', function () {
	config(['services.google_maps.key' => null]);

	$this->get('/de/kontakt')
		->assertSee('id="js-map"', false)
		->assertDontSee('maps.googleapis.com')
		// The button, not the words: 11.6 of the policy names them since 2026-12-19.
		->assertDontSee('onclick="loadMap()"', false);
});

/**
 * Until 2026-12-18 the script tag was in the page, so every visit to Kontakt
 * went to Google whatever the cookie banner had been told.
 */
it('asks Google for the map on a click, not with the page', function () {
	config(['services.google_maps.key' => 'test-key']);

	$html = $this->get('/de/kontakt')
		->assertSee('Karte laden')
		->assertSee('Die Karte kommt von Google Maps.')
		->assertSee('onclick="loadMap()"', false)
		->getContent();

	// No tag a browser would fetch: the address is a string in `loadMap()`.
	expect($html)->not->toMatch('/<script[^>]+src="[^"]*maps\.googleapis\.com/')
		->not->toMatch('/<(link|img|iframe)[^>]+(googleapis|gstatic|google\.com\/maps)/')
		->toContain("script.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(")
		->toContain('test-key');
});

/** Invisible Turnstile requires the privacy policy to cite Cloudflare's addendum. */
it('names Cloudflare Turnstile in the Datenschutzerklärung, with its privacy addendum', function () {
	$this->get('/de/kontakt')
		->assertSee('Cloudflare Turnstile:')
		->assertSee('href="https://www.cloudflare.com/en-gb/turnstile-privacy-policy/"', false);
});

it('gives Oliver’s directions: the tram to Löwenbräu, the Parkhaus KVZ', function () {
	$this->get('/de/kontakt')
		->assertSee('Bis Tramhaltestelle «Löwenbräu»')
		->assertSee('Die nächste Möglichkeit ist das kostenpflichtige Parkhaus KVZ.')
		->assertDontSee('Escher-Wyss-Platz');
});

/**
 * The cookie banner's *Datenschutzerklärung* landed at the top of Kontakt
 * until 2026-12-18. Its address is a string in JavaScript, so nothing but
 * this holds it to [[SiteUrl::privacy]]; and `public/build` is committed, so
 * the bundle the site serves has to have been rebuilt with it.
 */
it('sends the cookie banner’s link to the policy itself, in the bundle that is served too', function () {
	$privacy = SiteUrl::privacy('de');

	expect($privacy)->toBe('/de/kontakt#datenschutz')
		->and(file_get_contents(resource_path('js/site/components/cookie-consent.js')))->toContain("const privacy = '{$privacy}';");

	$manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);

	expect(file_get_contents(public_path('build/'.$manifest['resources/js/site/site.js']['file'])))->toContain($privacy);
});

/**
 * The bar promised that tracking runs only with consent, which advanced
 * Consent Mode does not keep: Google's tags ping cookieless before a choice.
 * The sentence decided 2026-12-18 speaks of cookies, which holds either way
 * ([[19-conversion-tracking]], *The banner promises more than the site does*).
 */
it('says on the cookie banner what consent decides, in the bundle that is served too', function () {
	$sentence = 'Cookies für Analyse und Werbung setzen wir nur mit deiner Zustimmung.';
	$manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
	$bundle = file_get_contents(public_path('build/'.$manifest['resources/js/site/site.js']['file']));

	expect(file_get_contents(resource_path('js/site/components/cookie-consent.js')))
		->toContain($sentence)
		->not->toContain('nur aktiviert, wenn du ausdrücklich zustimmst');

	expect($bundle)->toContain($sentence)
		->not->toContain('nur aktiviert, wenn du ausdrücklich zustimmst');
});

/**
 * The round of changes of 2026-12-19 ([[19-conversion-tracking]]): enhanced
 * conversions on Kauf are switched on only once this text is online, so the
 * policy has to say it first.
 */
it('names what the tracking sends: the hashed address, where a visit came from, Meta by its name', function () {
	$this->get('/de/kontakt')
		->assertSee('8.4 Herkunft von Besuchen')
		->assertSee('(gclid, gbraid und wbraid von Google, fbclid von Meta, msclkid von Microsoft)')
		->assertSee('(«erweiterte Conversions»)', false)
		->assertSee('Meta-Werbung (Facebook und Instagram):')
		->assertSee('Die Karte auf unserer Kontaktseite wird erst geladen')
		->assertSee('«Google Consent Mode»', false)
		->assertDontSee('Facebook-Werbung (Facebook Ads)')
		->assertDontSee('Instagram Ads:')
		->assertDontSee('LinkedIn Ads')
		->assertDontSee('LinkedIn Insight Tag');
});

it('names Adobe Fonts and the hashed address on the cookie banner, in the bundle that is served too', function () {
	$sentences = [
		'Die Schriften der Website laden wir von Adobe Fonts; dabei erhält Adobe deine IP-Adresse.',
		'Bei einem Kauf erhält Google dazu deine E-Mail-Adresse als Hashwert, nie im Klartext.',
	];
	$manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
	$bundle = file_get_contents(public_path('build/'.$manifest['resources/js/site/site.js']['file']));

	foreach ($sentences as $sentence) {
		expect(file_get_contents(resource_path('js/site/components/cookie-consent.js')))->toContain($sentence)
			->and($bundle)->toContain($sentence);
	}
});
