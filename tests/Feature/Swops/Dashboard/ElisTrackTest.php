<?php

declare(strict_types=1);

use App\Models\User;
use App\Swops\Elis\Deliverer;
use App\Swops\Elis\ElisClient;
use App\Swops\Elis\FakeElisClient;
use App\Swops\Elis\Stock;
use App\Swops\Models\SwopsOrder;
use App\Swops\Orders\Orders;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Swops\Support\Fixtures;

// The eLIS line on the dashboard: the hatched block «von Hand» becomes the step «Freigabe», with the button on the order page.

beforeEach(function () {
	Mail::fake();
	Fixtures::manage();
	config(['swops.mode' => 'shadow', 'swops.elis.key' => 'test-key']);
	$this->fake = new FakeElisClient;
	app()->instance(ElisClient::class, $this->fake);
	$this->admin = User::factory()->admin()->create(['email_verified_at' => now(), 'first_name' => 'Petra', 'last_name' => 'Team']);
	$this->actingAs($this->admin);
	$this->paid = function (): void {
		(new Orders)->find('91001')->state()->update(['paid_at' => Fixtures::at(0)]);
	};
});

it('keeps the block done by hand while the eLIS path is off', function () {
	config(['swops.elis.key' => null]);    // no key: the eLIS path is off
	Fixtures::rhinoOrder();

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Bestellt bis Lizenz')->assertSee('Von Hand über eLIS (Lager)')
		->assertDontSee('Freigabe')->assertDontSee('Über eLIS liefern</button>', false);
});

it('shows the step Freigabe with the button and the stock on a paid order', function () {
	Fixtures::rhinoOrder();
	($this->paid)();
	$this->travelTo(Fixtures::at(0, 10));

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Freigabe')->assertSee('wartet')->assertSee('Dran: Team')
		->assertSee('2× R90U · an Lager 30')
		->assertSee('Über eLIS liefern</button>', false)
		->assertSee('2× R90U an kunde@example.test liefern?')
		->assertSee('action="'.route('swops.dashboard.elis', '091001').'"', false)
		->assertDontSee('Bestellt bis Lizenz')
		->assertSee('Freigabe auf dieser Seite');
});

it('offers the button on an unpaid order, which Software Ops never delivers alone', function () {
	Fixtures::rhinoOrder('91001', [Fixtures::RHINO_UPGRADE], 'open');

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Zahlung offen')->assertSee('Über eLIS liefern</button>', false)
		->assertSee('Die Bestellung ist nicht bezahlt');
});

it('says why Software Ops waits for a person', function () {
	config(['swops.mode' => 'live']);    // Software Ops live: eLIS on its own
	Fixtures::rhinoOrder('91001', [['u-r90u', 'RHN-1013', null, 11]]);
	($this->paid)();

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Mehr als 10 Lizenzen')->assertSee('Über eLIS liefern</button>', false);
});

it('disables the button and hangs when the stock is short', function () {
	$this->fake->stock['R90U'] = 0;
	Fixtures::rhinoOrder();
	($this->paid)();

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Kein Lager: R90U (0)')->assertSee('hängt')
		->assertSee('disabled>Über eLIS liefern</button>', false)
		->assertDontSee('Jetzt liefern');
});

it('disables the button for a Lab licence and says why', function () {
	Fixtures::rhinoOrder('91001', [Fixtures::RHINO_LAB]);
	($this->paid)();

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Für diesen Artikel ist kein eLIS-Produkt hinterlegt')->assertSee('RHN-1093')
		->assertSee('disabled>Über eLIS liefern</button>', false);
});

it('puts the button on the first eLIS line only', function () {
	Fixtures::rhinoOrder('91001', [Fixtures::RHINO_UPGRADE, Fixtures::RHINO_FULL]);
	($this->paid)();

	$html = $this->get('/software-ops/bestellung/091001')->assertOk()->assertSee('1× R90, 2× R90U')->getContent();

	expect(substr_count($html, 'Jetzt liefern</button>'))->toBe(1)->and(substr_count($html, 'Wird zusammen mit'))->toBe(1);
});

it('shows a delivery approved by a person', function () {
	Fixtures::rhinoOrder();
	($this->paid)();
	app(Deliverer::class)->deliver('91001', $this->admin, Fixtures::at(0, 10));

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Freigabe')->assertSee('Petra Team, Mo 16.11., 11:00')
		->assertSee('eLIS-Lieferung 1')->assertSee('Mail an Kunde ✓')
		->assertDontSee('Über eLIS liefern</button>', false)
		->assertSee('Lieferung über eLIS freigegeben.')
		->assertSee('Hinweis-Mail an kunde@example.test gesendet.')
		->assertSee('Keiner, geliefert am Mo 16.11. um 11:00.');
});

it('shows a delivery Software Ops made on its own', function () {
	config(['swops.mode' => 'live']);    // Software Ops live: eLIS on its own
	Fixtures::rhinoOrder();
	($this->paid)();
	app(Deliverer::class)->deliver('91001', null, Fixtures::at(0, 10));

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Software Ops, Mo 16.11., 11:00')->assertSee('Über eLIS geliefert, ohne Freigabe.');
});

it('offers to send our mail when it did not go out', function () {
	Fixtures::rhinoOrder();
	($this->paid)();
	app(Deliverer::class)->deliver('91001', $this->admin, Fixtures::at(0, 10));
	SwopsOrder::query()->update(['elis_mail_at' => null]);

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Mail an Kunde fehlt')->assertSee('Mail an Kunde senden</button>', false);
});

it('shows a line a person ticked by hand as done, with nobody named', function () {
	$order = Fixtures::rhinoOrder();
	($this->paid)();
	$order->items[0]->forceFill(['dispatched_at' => Fixtures::at(0, 10)])->save();

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Freigabe')->assertSee('erledigt')->assertDontSee('Über eLIS liefern</button>', false)->assertDontSee('eLIS-Lieferung');
});

it('links the decisions of the step', function () {
	Fixtures::rhinoOrder();
	app(Deliverer::class)->deliver('91001', $this->admin, Fixtures::at(0, 10));

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Entscheidungen zu «Freigabe»')->assertSee('Über eLIS geliefert.')->assertSee('Regel 6, eLIS');
});

it('never shows the button in the list', function () {
	Fixtures::rhinoOrder();
	($this->paid)();
	$this->travelTo(Fixtures::at(0, 10));

	$this->get('/software-ops')->assertOk()->assertSee('091001')->assertSee('Freigabe: wartet, dran: Team')
		->assertDontSee('Über eLIS liefern</button>', false)->assertDontSee('Jetzt liefern')->assertDontSee('/elis"', false);
});

it('writes no order row on a page load and survives an eLIS that does not answer', function () {
	Fixtures::rhinoOrder();
	$this->fake->failNext = 'error_security_invalid_api_key';

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Lager unbekannt')->assertSee('Über eLIS liefern</button>', false)->assertDontSee('error_security');

	expect(SwopsOrder::count())->toBe(0);
});

it('shows the low stock in the list from the last read, without calling eLIS', function () {
	config(['swops.elis.low_stock' => ['R90U' => 10]]);
	Fixtures::rhinoOrder();
	$this->fake->stock['R90U'] = 8;
	app(Stock::class)->refresh();
	$this->fake->failNext = 'unreachable';    // a call would consume it

	$this->get('/software-ops')->assertOk()->assertSee('Lager knapp: R90U 8');

	expect($this->fake->failNext)->toBe('unreachable');
});
