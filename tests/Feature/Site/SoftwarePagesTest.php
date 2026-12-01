<?php

declare(strict_types=1);

use App\Enums\LicenceAccess;
use App\Enums\LicenceType;
use App\Models\Category;
use App\Models\Course;
use App\Models\LicenceProduct;
use App\Models\LicenceVariant;
use App\Models\Manufacturer;
use App\Models\Software;

/**
 * The software list and a software's page ([[05-licences]]), drawn as the
 * course pages are. What the server owes the browser: only software with
 * something to order, the filter's facets read off the listed licences, the
 * first paint already filtered, and each product with its listed licences.
 */
function shopSoftware(string $title, array $variants = [[]], bool $publish = true): Software
{
	$software = Software::create(['title' => ['de' => $title], 'publish' => $publish]);
	$product = LicenceProduct::factory()->create(['software_id' => $software->id, 'title' => ['de' => "{$title} Pro"]]);

	foreach ($variants as $variant) {
		LicenceVariant::factory()->create(['licence_product_id' => $product->id, ...$variant]);
	}

	return $software;
}

it('lists only the licence products a visitor can order', function () {
	shopSoftware('Rhinoceros');
	shopSoftware('Versteckt', [['listed' => false]]);
	shopSoftware('Entwurf', publish: false);
	Software::create(['title' => ['de' => 'SketchUp'], 'publish' => true]);

	$this->get('/de/angebote/software')
		->assertOk()
		->assertSee('Rhinoceros')
		->assertDontSee('Versteckt')
		->assertDontSee('Entwurf')
		->assertDontSee('SketchUp');

	$this->get('/de/angebote/versteckt')->assertNotFound();
	$this->get('/de/angebote/sketchup')->assertNotFound();
});

it('filters by what the licences say, a both-ways licence counting as both', function () {
	$network = shopSoftware('V-Ray', [['access' => LicenceAccess::Floating, 'licence_type' => LicenceType::Subscription]]);
	$either = shopSoftware('Rhinoceros', [['access' => LicenceAccess::Either, 'licence_type' => LicenceType::Perpetual, 'platforms' => ['windows']]]);
	$single = shopSoftware('Enscape', [['access' => LicenceAccess::Named]]);

	$page = $this->get('/de/angebote/software?access=floating')->assertOk();
	$facets = $page->viewData('filter')->facets();

	[$network, $either] = [$network->products()->first(), $either->products()->first()];

	expect($facets[$either->uuid]['access'])->toBe(['named', 'floating'])
		->and($facets[$either->uuid]['platform'])->toBe(['windows'])
		->and($page->viewData('filter')->matching())->toEqualCanonicalizing([$network->uuid, $either->uuid]);

	expect($this->get('/de/angebote/software?licence_type=perpetual')->viewData('filter')->matching())->toBe([$either->uuid]);
});

it('filters by Software or Plugin, the tile’s own tag', function () {
	$rhino = shopSoftware('Rhinoceros')->products()->first();
	$bongo = shopSoftware('Bongo');
	$bongo->update(['plugin' => true]);
	$bongo = $bongo->products()->first();

	$page = $this->get('/de/angebote/software?kind=plugin')
		->assertOk()
		->assertSee('Software oder Plugin');

	expect($page->viewData('filter')->matching())->toBe([$bongo->uuid])
		->and($page->viewData('filter')->options()['kind'])->toBe(['software' => 'Software', 'plugin' => 'Plugin'])
		->and($this->get('/de/angebote/software?kind=software')->viewData('filter')->matching())->toBe([$rhino->uuid]);
});

it('filters by Produkt, the software a product belongs to', function () {
	$vray = shopSoftware('V-Ray');
	$phoenix = LicenceProduct::factory()->create(['software_id' => $vray->id, 'title' => ['de' => 'Chaos Phoenix']]);
	LicenceVariant::factory()->create(['licence_product_id' => $phoenix->id]);
	$rhino = shopSoftware('Rhinoceros');

	$page = $this->get('/de/angebote/software?software='.$vray->uuid)
		->assertOk()
		->assertSee('Produkt');

	expect($page->viewData('filter')->matching())->toEqualCanonicalizing([$vray->products()->first()->uuid, $phoenix->uuid])
		->and($page->viewData('filter')->options()['software'])->toBe([$rhino->uuid => 'Rhinoceros', $vray->uuid => 'V-Ray']);
});

it('offers a maker and a category only where some product carries it', function () {
	$rhino = shopSoftware('Rhinoceros');
	$category = Category::create(['title' => ['de' => 'Architektur'], 'order' => 1, 'publish' => true]);
	Category::create(['title' => ['de' => 'Animation'], 'order' => 2, 'publish' => true]);
	$rhino->products()->first()->categories()->attach($category);
	$hidden = LicenceProduct::factory()->create(['software_id' => $rhino->id, 'manufacturer_id' => Manufacturer::create(['title' => ['de' => 'Gemvision']])->id]);
	LicenceVariant::factory()->hidden()->create(['licence_product_id' => $hidden->id]);

	$options = $this->get('/de/angebote/software')->viewData('filter')->options();

	expect($options['category'])->toBe([$category->uuid => 'Architektur'])
		->and($options['manufacturer'])->not->toContain('Gemvision');
});

it('lists every product as a row leading to its own page, and a course without a date as its name', function () {
	$rhino = shopSoftware('Rhinoceros', [
		['title' => ['de' => 'Vollversion'], 'licence_type' => LicenceType::Perpetual, 'access' => LicenceAccess::Either, 'price' => '940.00'],
		['title' => ['de' => 'EDU'], 'listed' => false, 'price' => '90.00'],
	]);
	$plugin = LicenceProduct::factory()->create(['software_id' => $rhino->id, 'title' => ['de' => 'Bongo 2'], 'slug' => ['de' => 'bongo-2']]);
	LicenceVariant::factory()->demo()->create(['licence_product_id' => $plugin->id]);
	$course = Course::factory()->create(['title' => ['de' => 'Rhino Einstiegskurs'], 'slug' => ['de' => 'rhino-einstiegskurs'], 'fee' => '549.00']);
	$course->software()->attach($rhino);

	$this->get('/de/angebote/rhinoceros')
		->assertOk()
		->assertSee('Rhinoceros Pro')
		->assertSee('ab CHF 940.00')
		->assertDontSee('CHF 90.00')
		->assertSee('href="/de/angebote/software/rhinoceros#bongo-2"', false)
		->assertSee('Lizenz kaufen')
		->assertDontSee('In den Warenkorb')
		// No date ahead: its name, linked, and what its own page says.
		->assertSee('Rhino Einstiegskurs')
		->assertSee('Neues Kursdatum folgt in Kürze')
		->assertSee('href="/de/angebote/kurse/rhino-einstiegskurs"', false);
});

it('keeps a renamed software on its URL', function () {
	$software = shopSoftware('V-Ray');
	$software->update(['title' => ['de' => 'V-Ray 7']]);

	$this->get('/de/angebote/v-ray')->assertOk()->assertSee('V-Ray 7');
});

it('strikes a Streichpreis through beside the price', function () {
	shopSoftware('Rhinoceros', [['title' => ['de' => 'Upgrade (Promo)'], 'price' => '360.00', 'compare_price' => '550.00'], ['price' => '930.00']]);
	$page = $this->get('/de/angebote/software/rhinoceros')->assertOk();

	$page->assertSee('CHF 360.00', false)
		->assertSee('<s class="text-gray-600"><span class="sr-only">statt </span>CHF 550.00</s>', false);
	expect(substr_count($page->getContent(), '<s class="text-gray-600">'))->toBe(1);
});
