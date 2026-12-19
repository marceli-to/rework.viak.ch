<?php

declare(strict_types=1);

use App\Models\LicenceOrder;
use App\Models\User;
use App\Swops\Models\SwopsLine;
use App\Swops\Models\SwopsOrder;
use App\Swops\Support\AppTime;
use Tests\Feature\Swops\Support\Fixtures;

// The order list: Offen and Erledigt, filters inside Offen, a search over both, sortable columns
// and pages in Erledigt. Everything sits in the address.

$at = Fixtures::at(...);

beforeEach(function () {
	Fixtures::manage();
	config(['swops.mode' => 'shadow']);
	$this->actingAs(User::factory()->admin()->create(['email_verified_at' => now()]));
});

/** An order with its own customer and line; paid unless `$paid` is false, delivered at `$deliveredDay` if given. */
$make = function (string $number, string $company, string $city = 'Zürich', int $qty = 1, bool $paid = true, ?int $deliveredDay = null): LicenceOrder {
	$order = Fixtures::order($number, [["u-{$number}", 'MXO-1', 'MXO-Y', $qty]]);
	$order->forceFill(['invoice_address' => ['company' => $company, 'city' => $city]])->save();
	if ($paid) {
		Fixtures::paid($order);
	}
	if ($deliveredDay !== null) {
		$order->items[0]->forceFill(['dispatched_at' => AppTime::of(Fixtures::at($deliveredDay))])->save();
	}

	return $order->refresh();
};

/** The order numbers in the order the page shows them. */
$numbers = function (string $html): array {
	preg_match_all('#/software-ops/bestellung/(\d{6})"#', $html, $m);

	return $m[1];
};

it('marks the parts a live search replaces, and the search alone gives the same results', function () use ($make, $numbers) {
	$make('91001', 'Atelier Brunner AG');
	$make('91002', 'Studio Keller GmbH');

	$html = $this->get('/software-ops?suche=Keller')->assertOk()->getContent();

	foreach (['tabs', 'filter', 'sort', 'results'] as $part) {
		expect(substr_count($html, "data-live=\"{$part}\""))->toBe(1);
	}
	expect($html)->toContain('id="suche"')
		->and($numbers($html))->toBe(['091002']);
});

it('splits Offen and Erledigt with counts', function () use ($make, $numbers) {
	$make('91001', 'Atelier Brunner AG', paid: false);
	$make('91002', 'Studio Keller');
	$make('91003', 'Weber Studio', deliveredDay: 1);

	$offen = $this->get('/software-ops')->assertOk();
	$offen->assertSee('Offen<span class="n">2</span>', false)->assertSee('Erledigt<span class="n">1</span>', false)
		->assertSee('<span class="chip team">Team</span><span class="txt">Bei ComLine bestellen</span>', false)
		->assertSee('<span class="txt">Zahlung offen, fällig', false);
	expect($numbers($offen->getContent()))->toEqualCanonicalizing(['091001', '091002']);

	$erledigt = $this->get('/software-ops?liste=erledigt')->assertOk();
	expect($numbers($erledigt->getContent()))->toBe(['091003']);
});

it('filters Offen by Hängt', function () use ($make, $numbers, $at) {
	$order = $make('91001', 'Bachmann Bau AG', paid: false);
	$order->invoice->forceFill(['due_at' => '2026-11-16'])->save();
	$make('91002', 'Studio Keller');
	$this->travelTo($at(4));

	$page = $this->get('/software-ops?zeigen=haengt')->assertOk();

	expect($numbers($page->getContent()))->toBe(['091001']);
	$page->assertSee('Zahlung 4 Tage überfällig');
});

it('keeps the active filter when searching', function () use ($make) {
	$make('91001', 'Studio Keller');
	$searchForm = fn (string $html) => preg_match('#<form class="search".*?</form>#s', $html, $m) ? $m[0] : '';

	expect($searchForm($this->get('/software-ops?zeigen=haengt')->getContent()))->toContain('<input type="hidden" name="zeigen" value="haengt">')
		->and($searchForm($this->get('/software-ops')->getContent()))->not->toContain('name="zeigen"');
});

it('searches number, customer and product across both lists', function () use ($make, $numbers) {
	$make('91001', 'Bachmann Bau AG', 'Chur');
	$make('91002', 'Studio Keller', 'Bern', deliveredDay: 1);

	expect($numbers($this->get('/software-ops?suche=91001')->getContent()))->toBe(['091001'])
		->and($numbers($this->get('/software-ops?suche=chur')->getContent()))->toBe(['091001'])
		->and($numbers($this->get('/software-ops?liste=erledigt&suche=keller')->getContent()))->toBe(['091002']);
	$this->get('/software-ops?suche=mxo')->assertSee('Offen<span class="n">1</span>', false)->assertSee('Erledigt<span class="n">1</span>', false);
});

it('shows who ordered and the company below, also from the account, and finds both', function () use ($numbers) {
	$order = Fixtures::order('91001');
	$order->user->update(['first_name' => 'Armand', 'last_name' => 'Fuerst', 'company' => 'Fürst Laffranchi']);
	Fixtures::paid($order);

	$this->get('/software-ops')->assertOk()
		->assertSee('<span>Armand Fuerst</span><span class="sub">Fürst Laffranchi</span>', false);
	expect($numbers($this->get('/software-ops?suche=laffranchi')->getContent()))->toBe(['091001'])
		->and($numbers($this->get('/software-ops?suche=armand')->getContent()))->toBe(['091001']);
	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('<p class="who">Armand Fuerst, Fürst Laffranchi</p>', false);
});

it('sorts by customer and turns round', function () use ($make, $numbers) {
	$make('91001', 'Zeta AG', deliveredDay: 1);
	$make('91002', 'Alpha AG', deliveredDay: 1);
	$make('91003', 'Müller AG', deliveredDay: 1);

	$up = $this->get('/software-ops?liste=erledigt&sort=kunde')->assertOk();
	expect($numbers($up->getContent()))->toBe(['091002', '091003', '091001']);
	$up->assertSee('aria-sort="ascending"', false);

	$down = $this->get('/software-ops?liste=erledigt&sort=kunde&umgekehrt=1')->assertOk();
	expect($numbers($down->getContent()))->toBe(['091001', '091003', '091002']);
	$down->assertSee('aria-sort="descending"', false);
});

it('sorts Erledigt by delivery, newest first, by default', function () use ($make, $numbers) {
	$make('91001', 'A', deliveredDay: 3);
	$make('91002', 'B', deliveredDay: 1);
	$make('91003', 'C', deliveredDay: 2);

	expect($numbers($this->get('/software-ops?liste=erledigt')->getContent()))->toBe(['091001', '091003', '091002']);
});

it('turns the default sort round from its column head', function () use ($make, $numbers) {
	$make('91001', 'A', deliveredDay: 3);
	$make('91002', 'B', deliveredDay: 1);
	$make('91003', 'C', deliveredDay: 2);
	$make('91004', 'D');    // an open one, so Offen has its column heads
	$active = fn (string $html) => html_entity_decode(preg_match('#class="sort on" href="([^"]+)"#', $html, $m) ? $m[1] : '');

	$link = $active($this->get('/software-ops?liste=erledigt')->getContent());
	$turned = $this->get($link)->assertOk();

	expect($numbers($turned->getContent()))->toBe(['091002', '091003', '091001']);
	$turned->assertSee('aria-sort="ascending"', false)->assertSee('▲');
	expect($active($this->get('/software-ops')->getContent()))->toContain('umgekehrt=1');
});

it('marks the list up as a table with rows and cells', function () use ($make) {
	$make('91001', 'Studio Keller');

	$this->get('/software-ops')->assertOk()
		->assertSee('role="table"', false)
		->assertSee('<div class="row" role="row">', false)
		->assertSee('role="cell"', false);
});

it('labels the delivery date and the amount for narrow screens', function () use ($make) {
	$make('91001', 'Studio Keller', deliveredDay: 1);

	$this->get('/software-ops?liste=erledigt')->assertOk()
		->assertSee('<span class="nl">Geliefert am </span>', false)
		->assertSee('<span class="nl">CHF </span>', false);
});

it('pages Erledigt by 25 and clamps the page', function () use ($make, $numbers) {
	foreach (range(1, 27) as $i) {
		$make((string) (91000 + $i), "Kunde {$i}", deliveredDay: 1);
	}

	$page2 = $this->get('/software-ops?liste=erledigt&seite=2')->assertOk();
	expect($numbers($page2->getContent()))->toHaveCount(2);
	$page2->assertSee('26–27 von 27');

	$this->get('/software-ops?liste=erledigt&seite=99')->assertOk()->assertSee('26–27 von 27');
	expect($numbers($this->get('/software-ops?liste=erledigt')->getContent()))->toHaveCount(25);
});

it('survives junk parameters', function () use ($make) {
	$make('91001', 'Studio Keller');

	$this->get('/software-ops?liste=x&zeigen=y&sort=z&seite=-3&suche='.str_repeat('a', 500))->assertOk()
		->assertSee('value="'.str_repeat('a', 100).'"', false)
		->assertSee('Keine Bestellung passt zur Suche');
	$this->get('/software-ops?seite[]=2&liste[]=erledigt&suche[]=x')->assertOk()->assertSee('/software-ops/bestellung/091001', false);
});

it('says so when Software Ops manages nothing yet', function () {
	config(['swops.managed_since' => null]);

	$this->get('/software-ops')->assertOk()->assertSee('Software Ops führt noch keine Bestellungen.');
});

it('writes nothing on a page load', function () use ($make) {
	Fixtures::product('McNeel', 'RH-8', null);
	$make('91001', 'Studio Keller');
	Fixtures::paid(Fixtures::order('91002', [['u-rh', 'RH-8', null, 1], ['u-mxo-2', 'MXO-1', 'MXO-Y', 1]]));

	$this->get('/software-ops')->assertOk();
	$this->get('/software-ops?liste=erledigt')->assertOk();

	expect(SwopsOrder::count())->toBe(0)->and(SwopsLine::count())->toBe(0);
});

it('shows the time of the last mail fetch and daily check', function () {
	$this->get('/software-ops')->assertOk()->assertSee('Mails geholt noch nie, Tagesprüfung noch nie.');
});
