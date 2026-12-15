<?php

declare(strict_types=1);

use App\Enums\InvoiceStatus;
use App\Models\User;
use App\Swops\Models\SwopsLine;
use App\Swops\Models\SwopsOrder;
use App\Swops\Support\AppTime;
use Carbon\CarbonImmutable;
use Tests\Feature\Swops\Support\Fixtures;

// One order's page: facts, next step, the large track per line and a history built from the steps.

$at = Fixtures::at(...);

beforeEach(function () {
	Fixtures::manage();
	config(['swops.mode' => 'shadow']);
	$this->actingAs(User::factory()->admin()->create(['email_verified_at' => now()]));
});

$lineState = function ($item, array $values): void {
	SwopsLine::updateOrCreate(['licence_order_item_id' => $item->id],
		array_map(fn ($v) => $v instanceof CarbonImmutable ? AppTime::of($v) : $v, $values));
};

it('shows an order with its facts, next step and track', function () use ($at) {
	$order = Fixtures::order();
	Fixtures::paid($order);
	Fixtures::engine()->onPaid('91001', 'pay:91001', $at(0));
	$this->travelTo($at(0, 10));

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('<h1>Bestellung 091001</h1>', false)
		->assertSee('Muster AG')
		->assertSee('Nächster Schritt')
		->assertSee('Bei ComLine bestellen')
		->assertSee('Bezahlt am Mo 16.11. um 10:00.')
		->assertSee('Dran: Team')
		->assertSee('R91001, CHF 450.00')
		->assertSee('QR-Rechnung, bezahlt am Mo 16.11.');
});

it('shows a cancelled order without anybody on turn', function () {
	$order = Fixtures::order();
	$order->forceFill(['cancelled_at' => now()])->save();

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Keiner, die Bestellung ist storniert.')
		->assertDontSee('Dran:');
});

it('builds the history from the steps', function () use ($at, $lineState) {
	$order = Fixtures::order();
	Fixtures::paid($order);
	Fixtures::engine()->onPaid('91001', 'pay:91001', $at(0));
	$lineState($order->items[0], ['supplier_ordered_at' => $at(0, 10), 'confirmed_at' => $at(0, 11), 'supplier_order_no' => 'ZS-1']);

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Bestellung eingegangen: 1 × MXO-1 Jahresmietlizenz. Lizenzen an kunde@example.test.')
		->assertSee('Zahlung CHF 450.00 in RMA verbucht.')
		->assertSee('Bei ComLine bestellt.')
		->assertSee('Bestätigung von ComLine, ComLine-Auftrag ZS-1.')
		->assertSeeInOrder(['Bestellung eingegangen', 'Zahlung CHF', 'Bei ComLine bestellt.', 'Bestätigung von ComLine']);
});

it('prefixes history rows with the product when there are several lines', function () use ($at, $lineState) {
	$order = Fixtures::order('91001', [Fixtures::MXO, Fixtures::CHAOS]);
	$lineState($order->items[0], ['supplier_ordered_at' => $at(0, 10)]);

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('MXO-1 Jahresmietlizenz: Bei ComLine bestellt.');
});

it('links to the order in the VIAK dashboard', function () {
	$order = Fixtures::order();

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('/dashboard/bestellung/'.$order->uuid, false);
});

it('leads back to the list, never to the order seen before', function () {
	Fixtures::order('91001');
	Fixtures::order('91002', [['u-mxo-2', 'MXO-1', 'MXO-Y', 1]]);

	$this->from('/software-ops/bestellung/091002')->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('<a class="back" href="'.route('swops.dashboard').'">', false);
	$this->from('/software-ops?liste=erledigt&seite=2')->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('<a class="back" href="'.route('swops.dashboard').'?liste=erledigt&amp;seite=2">', false);
});

it('ends the next step with one full stop', function () {
	$order = Fixtures::order();
	$order->invoice->forceFill(['due_at' => '2027-01-06'])->save();

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Zahlung offen, fällig 06.01.')
		->assertDontSee('06.01..');
});

it('has no licence row in the history for a line only ticked Versendet', function () use ($at) {
	$order = Fixtures::order();
	Fixtures::paid($order);
	Fixtures::engine()->onPaid('91001', 'pay:91001', $at(0));
	Fixtures::engine()->onPerson('person_delivered', '91001', 'u-mxo', 'pd:91001', $at(1, 9));

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('«Versendet» gesetzt.')
		->assertDontSee('Lizenz verbucht');
});

it('does not call a cancelled invoice overdue in the facts', function () use ($at) {
	$order = Fixtures::order();
	$order->invoice->forceFill(['status' => InvoiceStatus::Cancelled, 'due_at' => '2026-11-16'])->save();
	$this->travelTo($at(4));

	$this->get('/software-ops/bestellung/091001')->assertOk()->assertDontSee('überfällig');
});

it('writes nothing on a page load', function () {
	Fixtures::order();

	$this->get('/software-ops/bestellung/091001')->assertOk();

	expect(SwopsOrder::count())->toBe(0)->and(SwopsLine::count())->toBe(0);
});
