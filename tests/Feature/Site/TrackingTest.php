<?php

declare(strict_types=1);

use App\Models\Course;
use App\Models\Event;
use App\Models\LicenceProduct;
use App\Models\LicenceVariant;
use App\Models\Software;
use App\Support\PurchaseEvent;

/**
 * GTM and consent, step 1 of [[11-tracking]]: Consent Mode v2 on every site
 * page, the container in production only and only when configured.
 */
it('defaults all four consent signals to denied, before anything else loads', function () {
	$this->get('/de')
		->assertOk()
		->assertSeeInOrder(["gtag('consent', 'default'", 'ad_storage', 'ad_user_data', 'ad_personalization', 'analytics_storage'], false);
});

it('loads no container outside production, even with an id', function () {
	config(['services.gtm.id' => 'GTM-M3L7WVP']);

	$this->get('/de')->assertOk()->assertDontSee('googletagmanager.com', false);
});

it('loads the configured container in production, with its noscript', function () {
	config(['services.gtm.id' => 'GTM-M3L7WVP']);
	app()->detectEnvironment(fn () => 'production');

	$this->get('/de')->assertOk()
		->assertSee('googletagmanager.com/gtm.js', false)
		->assertSee("'GTM-M3L7WVP'", false)
		->assertSee('ns.html?id=GTM-M3L7WVP', false);

	app()->detectEnvironment(fn () => 'testing');
});

it('loads nothing in production without an id', function () {
	config(['services.gtm.id' => '']);
	app()->detectEnvironment(fn () => 'production');

	$this->get('/de')->assertOk()->assertDontSee('googletagmanager.com', false);

	app()->detectEnvironment(fn () => 'testing');
});

it('offers the cookie settings again in the privacy policy', function () {
	$this->get('/de/kontakt')->assertOk()->assertSee('Cookie-Einstellungen ändern');
});

/**
 * A returning visitor's choice is in force before the page pushes anything
 * ([[19-conversion-tracking]]): the banner's own script runs after the
 * inline pushes, and a Meta tag that waits for `ad_storage` would miss them.
 */
it('restores a saved choice in the head, after the defaults and before any event', function () {
	$this->get('/de')->assertOk()->assertSeeInOrder([
		"gtag('consent', 'default'",
		'viak_cookie_consent',
		"gtag('consent', 'update'",
		"ad_storage: state('marketing')",
	], false);
});

/** `view_item` ([[AnalyticsItem]]): a course page offers its bookable dates. */
it('states a course page’s dates as view_item, without the ones that take no booking', function () {
	$course = Course::factory()->create(['slug' => ['de' => 'rhino-grundkurs'], 'title' => ['de' => 'Rhino Grundkurs'], 'fee' => '890.00']);
	$open = Event::factory()->for($course)->create();
	Event::factory()->for($course)->in(\App\Enums\EventState::Cancelled)->create(['date' => now()->addMonths(2)->toDateString()]);

	$page = $this->get('/de/angebote/kurse/rhino-grundkurs')->assertOk();
	$view = $page->viewData('viewItem');

	expect($view['event'])->toBe('view_item')
		->and($view['ecommerce']['currency'])->toBe('CHF')
		->and($view['ecommerce']['items'])->toBe([[
			'item_id' => $open->number(),
			'item_name' => 'Rhino Grundkurs',
			'item_category' => 'Kurs',
			'price' => 890.0,
			'quantity' => 1,
		]]);

	$page->assertSee('"event":"view_item"', false);
});

it('states nothing for a course with no date to book', function () {
	Course::factory()->create(['slug' => ['de' => 'ohne-termin']]);

	$this->get('/de/angebote/kurse/ohne-termin')->assertOk()->assertDontSee('view_item', false);
});

it('states the listed licences as view_item, on the licence page and the Angebot', function () {
	$software = Software::create(['title' => ['de' => 'Rhinoceros'], 'slug' => ['de' => 'rhinoceros'], 'publish' => true]);
	$product = LicenceProduct::factory()->create(['software_id' => $software->id, 'title' => ['de' => 'Rhino 8']]);
	LicenceVariant::factory()->create(['licence_product_id' => $product->id, 'sku' => 'RH8-EDU', 'title' => ['de' => 'Education'], 'price' => '195.00']);
	LicenceVariant::factory()->hidden()->create(['licence_product_id' => $product->id, 'sku' => 'RH8-HIDDEN']);

	$expected = [[
		'item_id' => 'RH8-EDU',
		'item_name' => 'Rhino 8 Education',
		'item_category' => 'Lizenz',
		'price' => 195.0,
		'quantity' => 1,
	]];

	// The licence page, and the Angebot, which sells them too.
	foreach (['/de/angebote/software/rhinoceros', '/de/angebote/rhinoceros'] as $url) {
		expect($this->get($url)->assertOk()->viewData('viewItem')['ecommerce']['items'])->toBe($expected);
	}
});

/** `add_to_cart` and `begin_checkout` take their items from the priced basket. */
it('prices each basket line with its analytics items', function () {
	$event = Event::factory()->for(Course::factory()->create(['fee' => '499.00']))->create(['rentals_available' => 2]);

	$line = $this->postJson('/api/basket/price', ['items' => [['event' => $event->uuid, 'rental' => true]]])
		->assertOk()
		->json('data.items.0.analytics');

	expect(array_column($line, 'item_id'))->toBe([$event->number(), 'laptop'])
		->and($line[0]['price'])->toEqual(499);
});

/** Enhanced conversions: normalised as Google does before hashing. */
it('hashes the buyer’s address as Google normalises it', function () {
	expect(PurchaseEvent::hashEmail('  Anna.Muster@Example.CH '))->toBe(hash('sha256', 'anna.muster@example.ch'))
		->and(PurchaseEvent::hashEmail('anna.muster@gmail.com'))->toBe(hash('sha256', 'annamuster@gmail.com'))
		->and(PurchaseEvent::hashEmail('kein-at'))->toBeNull();
});
