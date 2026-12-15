<?php

declare(strict_types=1);

use App\Models\LicenceOrder;
use App\Models\User;
use App\Swops\Engine\Outcome;
use App\Swops\Engine\OutcomeLog;
use App\Swops\Models\SwopsAction;
use App\Swops\Models\SwopsLine;
use App\Swops\Models\SwopsOutcome;
use App\Swops\Support\AppTime;
use Carbon\CarbonImmutable;
use Tests\Feature\Swops\Support\Fixtures;

// Software Ops' decisions open on a click on the order page: on the step they belong to, or under
// "Weitere Entscheidungen" when they have no step. Shadow entries are marked and start "Hätte".

$at = Fixtures::at(...);

beforeEach(function () {
	Fixtures::manage();
	config(['swops.mode' => 'shadow']);
	$this->actingAs(User::factory()->admin()->create(['email_verified_at' => now()]));
});

/** Writes an outcome as the processor does, so that its `swops_outcomes` row exists. */
$write = fn (Outcome $o, string $type, CarbonImmutable $time) => OutcomeLog::write($o, $type, $time, null);

$paid = function () use ($at, $write): LicenceOrder {
	$order = Fixtures::order();
	Fixtures::paid($order);
	$write(Fixtures::engine()->onPaid('91001', 'pay:91001', $at(0, 10)), 'paid', $at(0, 10));

	return $order;
};

/** An outcome row written by hand: no item, no step unless the rule gives one. */
$outcome = fn (array $o) => SwopsOutcome::create(array_merge([
	'swops_event_id' => null, 'time' => AppTime::of(Fixtures::at(1, 8)), 'event_type' => 'mail', 'rule' => null, 'kind' => 'act',
	'reason' => null, 'route' => null, 'order_number' => '091001', 'event_id' => 'm-1', 'detail' => null, 'item_uuids' => [], 'mode' => 'shadow',
], $o));

it('puts rule 1 on Bestellt as a button that opens the overlay', function () use ($paid) {
	$paid();

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('popovertarget="d-0-ordered"', false)
		->assertSee('id="d-0-ordered" popover role="dialog"', false)
		->assertSee('Entscheidungen zu «Bestellt»')
		->assertSee('Hätte bei ComLine bestellt.')
		->assertSee('<span class="tag">Schatten</span>', false)
		->assertSee('Das Team hat noch nicht bestellt.')
		->assertSee('Mail ansehen');
});

it('compares with the real order and folds already-done decisions away', function () use ($at, $write, $paid) {
	$paid();
	$engine = Fixtures::engine();
	$write($engine->onPerson('person_ordered', '91001', null, 'person_ordered:91001', $at(0, 14)), 'person_ordered', $at(0, 14));
	$write($engine->onPaid('91001', 'pay2:91001', $at(1)), 'paid', $at(1));

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('4 h vor der Bestellung von Hand.')
		->assertSee('<details class="folded">', false)
		->assertSee('schon erledigt, nichts zu tun');
});

it('makes no comparison when the order was placed without a time of its own', function () use ($at, $paid) {
	$order = $paid();
	// ComLine confirmed an order nobody recorded: Bestellt is done, but has no time
	SwopsLine::where('licence_order_item_id', $order->items[0]->id)->update(['confirmed_at' => AppTime::of($at(1)), 'supplier_order_no' => 'ZS-1']);

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Hätte bei ComLine bestellt.')
		->assertDontSee('Das Team hat noch nicht bestellt.');
});

it('leaves out the person facts', function () use ($at, $write, $paid) {
	$paid();
	$write(Fixtures::engine()->onPerson('person_ordered', '91001', null, 'person_ordered:91001', $at(0, 14)), 'person_ordered', $at(0, 14));

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('<span class="declink">1 Entscheidung</span>', false);
});

it('puts the other supply path hand-over on the line done by hand', function () use ($at, $write) {
	Fixtures::product('McNeel', 'RH-8', null);
	$order = Fixtures::order('91001', [Fixtures::MXO, ['u-rh', 'RH-8', null, 1]]);
	Fixtures::paid($order);
	$write(Fixtures::engine()->onPaid('91001', 'pay:91001', $at(0, 10)), 'paid', $at(0, 10));

	$page = $this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('<button type="button" class="step manual" popovertarget="d-1-manual">', false)
		->assertSee('Entscheidungen zu «Bestellt bis Lizenz»')
		->assertSee('Grund: Position mit anderem Bezugsweg (other_supply_path)')
		->assertDontSee('popovertarget="d-weitere"', false);
	// the ComLine line's Bestellt keeps rule 1's would-be order only
	expect(substr_count($page->getContent(), 'anderem Bezugsweg'))->toBe(1);
});

it('leaves out a Versendet taken back, which is a person fact too', function () use ($outcome) {
	Fixtures::order();
	$outcome(['event_type' => 'person_undelivered', 'event_id' => 'person_undelivered:091001:u-mxo:1', 'item_uuids' => ['u-mxo'], 'mode' => null]);

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertDontSee('popovertarget="d-weitere"', false);
});

it('collects entries without a step under Weitere Entscheidungen', function () use ($outcome) {
	Fixtures::order();
	$outcome(['rule' => 4]);

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('popovertarget="d-weitere"', false)
		->assertSee('1 weitere Entscheidung')
		->assertSee('Regel 4, Rechnung');
});

it('keeps a human mail handed to Claude', function () use ($outcome) {
	Fixtures::order();
	$outcome(['kind' => 'ai', 'reason' => 'human_mail', 'route' => 'ai']);

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Posteingang')
		->assertSee('Hätte an Claude übergeben.')
		->assertSee('Grund: Eine Mail, die ein Mensch geschrieben hat (human_mail)');
});

it('escapes mail content', function () use ($outcome) {
	$order = Fixtures::order();
	$outcome(['rule' => 4]);
	SwopsAction::create(['kind' => 'invoice_upload', 'key' => 'inv-1', 'licence_order_id' => $order->id, 'to' => ['rma@example.test'],
		'subject' => 'Rechnung <b>1</b>', 'body' => '<script>x</script>', 'data' => [], 'mode' => 'shadow', 'occurred_at' => AppTime::of(Fixtures::at(1, 8))]);

	$this->get('/software-ops/bestellung/091001')->assertOk()
		->assertSee('Hätte die Rechnung in RMA hochgeladen.')
		->assertDontSee('<script>x', false)
		->assertSee('&lt;script&gt;x', false);
});
