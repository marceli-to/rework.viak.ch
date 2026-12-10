<?php

declare(strict_types=1);

use App\Models\LicenceVariant;
use App\Swops\Models\SwopsAction;
use App\Swops\Models\SwopsHistory;
use App\Swops\Models\SwopsLine;
use App\Swops\Models\SwopsMail;
use App\Swops\Orders\Orders;
use App\Swops\Support\AppTime;
use App\Swops\Tools\Limits;
use App\Swops\Tools\Placeholders;
use App\Swops\Tools\Recipients;
use App\Swops\Tools\RuleViolation;
use App\Swops\Tools\Session;
use App\Swops\Tools\Templates;
use App\Swops\Tools\ToolDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Swops\Support\Fixtures;

// Port of core/tests/test_tools.py for the phase-1 rule tools. `make_ctx` is `Fixtures::staging` (the
// order) plus `$ctx` (the stored MAILS and a fresh session at MOMENT); `ctx.standin.recorded` is the
// swops_actions rows in id order. Phase 1 takes no free text, so the reference's `note` and
// `personal_text` inputs are left out here and refused in 'refuses free text in phase 1'.

$ctx = function (): Session {
	foreach (Fixtures::toolMails() as $mail) {
		Fixtures::stored($mail);
	}

	return Session::start(Fixtures::moment(), 'rule:1');
};
$run = fn (Session $s, string $tool, array $args): array => (new ToolDispatcher)->dispatch($s, $tool, $args);
$code = function (Closure $call): string {
	try {
		$call();
	} catch (RuleViolation $e) {
		return $e->code;
	}

	throw new RuntimeException('no refusal');
};
$update = fn (Session $s, array $kw = []): array => (new ToolDispatcher)->dispatch($s, 'record_supplier_update',
	array_merge(['order_number' => '000008', 'outcome' => 'issued', 'source_message_id' => 'c1'], $kw));
$recorded = fn (): array => SwopsAction::orderBy('id')->get()->all();
$line = fn (string $uuid = 'l-o-1'): SwopsLine => SwopsLine::whereRelation('item', 'uuid', $uuid)->firstOrFail();
$ts = fn (?DateTimeInterface $t): ?int => $t?->getTimestamp();
$sentBody = function () use ($ctx, $run): string {
	expect($run($ctx(), 'send_supplier_order', ['order_number' => '000008']))->toBe(['status' => 'sent']);

	return SwopsAction::orderBy('id')->firstOrFail()->body;
};
$delivery = ['order_number' => '000008', 'item_uuid' => 'l-o-1'];

beforeEach(function () {
	Fixtures::manage();
});

it('supplier order unpaid refused', function () use ($ctx, $run, $code) {
	Fixtures::staging(payment: 'open');

	expect($code(fn () => $run($ctx(), 'send_supplier_order', ['order_number' => '000008'])))->toBe('not_paid');
});

it('supplier order covers all comline items', function () use ($ctx, $run, $recorded, $line, $ts) {
	Fixtures::staging([
		['l-o-1', 'CHA-1001', Fixtures::STAGING_TITLE, 1],
		['l-2', 'MAX-1', 'Cinema 4D Jahr', 2],
		['l-3', 'RHI-1', 'Rhino', 2],
	]);
	$s = $ctx();

	expect($run($s, 'send_supplier_order', ['order_number' => '000008']))->toBe(['status' => 'sent']);
	$e = $recorded()[0];
	expect($e->kind)->toBe('supplier')->and($e->to)->toBe(['wiesbaden@comline-shop.de'])
		->and($e->body)->toContain('- 1x V-Ray, Einzelpersonen, Jahresmietlizenz, Einzelplatz (named) (Art.-Nr. V-RAY-1Y)')
		->and($e->body)->toContain('- 2x Cinema 4D Jahr (Art.-Nr. C4D-1Y)')
		->and($e->body)->not->toContain('Rhino')
		->and($e->body)->not->toContain('{{')
		->and($e->subject)->toContain('000008')
		->and($e->body)->toContain('lizenz@example.test')
		->and($s->counters)->toBe(['mails' => 1, 'supplier_orders' => 1])
		->and($ts($line()->supplier_ordered_at))->toBe(Fixtures::moment()->getTimestamp());
});

it('supplier order without article numbers is sent', function () use ($sentBody) {   // R67
	Fixtures::staging([['l-o-1', 'CHA-1002', 'V-Ray', 1]]);
	$body = $sentBody();

	expect(explode("\n", $body))->toContain('- 1x V-Ray')
		->and($body)->not->toContain('Art.-Nr.');
});

it('supplier order line format with and without article no', function () use ($sentBody) {   // R67
	Fixtures::staging([['l-o-1', 'CHA-1001', 'V-Ray', 1], ['l-2', 'CHA-1002', 'Cinema 4D', 2]]);
	$lines = array_values(array_filter(explode("\n", $sentBody()), fn (string $x) => str_starts_with($x, '- ')));

	expect($lines)->toBe(['- 1x V-Ray (Art.-Nr. V-RAY-1Y)', '- 2x Cinema 4D']);
});

it('supplier order keeps umlauts in title', function () use ($sentBody) {   // R67
	Fixtures::staging([['l-o-1', 'CHA-1002', 'Enscape für Archicad (Jahresmietlizenz, Büro)', 1]]);

	expect($sentBody())->toContain('- 1x Enscape für Archicad (Jahresmietlizenz, Büro)');
});

it('supplier order twice refused', function () use ($ctx, $run, $code) {
	Fixtures::staging();
	$s = $ctx();
	$run($s, 'send_supplier_order', ['order_number' => '000008']);

	expect($code(fn () => $run($s, 'send_supplier_order', ['order_number' => '000008'])))->toBe('already_ordered');
});

it('supplier order other refusals', function () use ($ctx, $run, $code) {
	$order = Fixtures::staging();
	$order->update(['delivery_email' => null]);
	$order->user->update(['email' => '']);   // without a delivery e-mail the app takes the account's
	expect($code(fn () => $run($ctx(), 'send_supplier_order', ['order_number' => '000008'])))->toBe('missing_account_email');

	// make_ctx again: a refusal writes nothing, so this is the reference's second order in a fresh session
	$order->update(['delivery_email' => 'lizenz@example.test']);
	$order->items->first()->update(['sku' => 'RHI-1', 'licence_variant_id' => LicenceVariant::where('sku', 'RHI-1')->value('id')]);
	expect($code(fn () => $run($ctx(), 'send_supplier_order', ['order_number' => '000008'])))->toBe('no_comline_items');
});

it('update issued sets licence', function () use ($ctx, $update, $line) {
	Fixtures::staging();
	$s = $ctx();

	$r = $update($s, ['supplier_order_no' => 'CL-1', 'licence_id' => 'LIC-9', 'licence_end' => '2027-11-10', 'licence_end_estimated' => true]);

	expect($r)->toBe(['status' => 'recorded']);
	$a = $line();
	expect($a->licence_id)->toBe('LIC-9')->and($a->supplier_order_no)->toBe('CL-1')
		->and($a->licence_end->toDateString())->toBe('2027-11-10')
		->and($a->licence_end_estimated)->toBeTrue()
		->and((new Orders)->find('000008')->history()->last()->kind)->toBe('record_supplier_update');
});

it('update date before moment refused', function () use ($ctx, $update, $code) {
	Fixtures::staging();
	$s = $ctx();

	expect($code(fn () => $update($s, ['licence_end' => '2026-11-01'])))->toBe('implausible_date')
		->and($code(fn () => $update($s, ['licence_end' => '2031-01-01'])))->toBe('implausible_date')
		->and($code(fn () => $update($s, ['licence_end' => 'morgen'])))->toBe('implausible_date')
		->and($code(fn () => $update($s, ['outcome' => 'kaputt'])))->toBe('bad_outcome')
		->and($code(fn () => $update($s, ['source_message_id' => 'zzz'])))->toBe('not_found');
});

it('reads licence_end as Python 3.11 date.fromisoformat does', function () use ($ctx, $update, $code, $line) {
	// The reference venv runs Python 3.11.0 (verified there): basic and week forms count, ordinal dates
	// do not, and its C parser ignores what follows a complete basic form in a 10-character string.
	Fixtures::staging();
	$s = $ctx();

	foreach ([['20271110', '2027-11-10'], ['2027-W45-3', '2027-11-10'], ['2027W453', '2027-11-10'], ['2027-W45', '2027-11-08'],
		['2027W45', '2027-11-08'], ['2026-W53-1', '2026-12-28'], ['20271111xx', '2027-11-11'], ['2027W452xx', '2027-11-09'],
		['20271112-1', '2027-11-12']] as [$given, $end]) {
		expect($update($s, ['licence_end' => $given]))->toBe(['status' => 'recorded'])
			->and($line()->licence_end->toDateString())->toBe($end)
			->and(SwopsAction::orderByDesc('id')->first()->data['licence_end'])->toBe($given);
	}
	foreach (['2027-02-30', '20270230', '2027-W54-1', '2027-W53-1', '2027-W00-1', '2027-W45-0', '2027-W45-8', '2027-314',
		'2027314', '2027-1110', '2027W45-3', '2027-W453', '2027-W45-3x', '2027-11-10 ', '2027-11-10T00', "2027W45\n",
		'2027-11', '+2027-11-10', '0000-01-01'] as $given) {
		expect($code(fn () => $update($s, ['licence_end' => $given])))->toBe('implausible_date');
	}
});

it('delivery before licence refused', function () use ($ctx, $run, $code, $delivery) {
	Fixtures::staging();

	expect($code(fn () => $run($ctx(), 'send_delivery_mail', $delivery)))->toBe('licence_not_recorded');
});

it('delivery needs an issued licence r79', function () use ($ctx, $run, $code, $delivery) {
	// R79: licence data alone is not enough (a renewal line can carry the licence it renews), and
	// neither is issued_at without licence data.
	Fixtures::staging();
	$s = $ctx();
	$a = $s->orders->find('000008')->line('l-o-1')->state();

	$a->update(['licence_end' => '2027-11-10', 'licence_id' => 'LIC-OLD']);
	expect($code(fn () => $run($s, 'send_delivery_mail', $delivery)))->toBe('licence_not_recorded');
	$a->update(['licence_end' => null, 'licence_id' => null, 'issued_at' => AppTime::of(Fixtures::moment())]);
	expect($code(fn () => $run($s, 'send_delivery_mail', $delivery)))->toBe('licence_not_recorded')
		->and(SwopsAction::count())->toBe(0);
	$a->update(['licence_id' => 'LIC-NEW']);
	expect($run($s, 'send_delivery_mail', $delivery))->toBe(['status' => 'sent']);
});

it('update keeps the first status timestamps r89', function () use ($ctx, $update, $line, $ts) {
	// R89: a repeated received or issued update does not move confirmed_at or issued_at.
	Fixtures::staging();
	$s = $ctx();
	$moment = Fixtures::moment();

	$update($s, ['outcome' => 'received']);
	$later = $moment->addHours(2);
	$s->moment = $later;
	$update($s, ['outcome' => 'received']);
	$update($s, ['outcome' => 'issued', 'licence_end' => '2027-11-10']);
	expect([$ts($line()->confirmed_at), $ts($line()->issued_at)])->toBe([$moment->getTimestamp(), $later->getTimestamp()]);

	$s->moment = $later->addHours(2);
	$update($s, ['outcome' => 'issued', 'licence_end' => '2027-11-12']);
	expect([$ts($line()->confirmed_at), $ts($line()->issued_at)])->toBe([$moment->getTimestamp(), $later->getTimestamp()])
		->and($line()->licence_end->toDateString())->toBe('2027-11-12');   // licence data is still taken
});

it('delivery and mark shipped', function () use ($ctx, $run, $code, $update, $recorded, $line, $ts, $delivery) {
	// The reference also sends personal_text "Viel Erfolg" and finds it in the body; phase 1 takes no
	// free text. In shadow the shipped mark is swops_lines.delivered_at, never the app's dispatched_at.
	Fixtures::staging();
	$s = $ctx();

	expect($code(fn () => $run($s, 'mark_line_shipped', $delivery)))->toBe('delivery_not_sent');
	$update($s, ['licence_end' => '2027-11-10']);
	expect($run($s, 'send_delivery_mail', $delivery))->toBe(['status' => 'sent']);
	$e = $recorded()[count($recorded()) - 1];
	expect($e->kind)->toBe('delivery')->and($e->to)->toBe(['lizenz@example.test'])
		->and($e->body)->not->toContain('{{')
		->and($e->body)->toEndWith("Freundliche Grüsse\n".config('swops.signature')."\n")
		->and($e->subject)->toContain('000008');
	expect($run($s, 'mark_line_shipped', $delivery))->toBe(['status' => 'recorded']);
	expect($ts($line()->delivered_at))->toBe(Fixtures::moment()->getTimestamp())
		->and($line()->item->dispatched_at)->toBeNull()
		->and($line()->item->dispatched_by)->toBeNull();
});

it('label not in list refused', function () use ($ctx, $run, $code, $recorded) {
	Fixtures::staging();
	$s = $ctx();

	expect($code(fn () => $run($s, 'label_mail', ['message_id' => 'm1', 'label' => 'Agent/Foo'])))->toBe('label_not_allowed')
		->and($run($s, 'label_mail', ['message_id' => 'm1', 'label' => 'Agent/Erledigt']))->toBe(['status' => 'recorded'])
		->and($recorded()[count($recorded()) - 1]->data['label'])->toBe('Agent/Erledigt')
		->and($code(fn () => $run($s, 'label_mail', ['message_id' => 'zz', 'label' => 'Agent/Erledigt'])))->toBe('not_found');
});

it('refer to person labels', function () use ($ctx, $run, $recorded) {
	Fixtures::staging();
	$s = $ctx();

	$r = $run($s, 'refer_to_person', ['reason' => 'unklar', 'summary' => 's', 'suggested_next_step' => 'n',
		'message_id' => 'm1', 'order_number' => '000008']);

	expect($r)->toBe(['status' => 'recorded']);
	$kinds = array_map(fn (SwopsAction $e) => [$e->kind, $e->data['label'] ?? null], $recorded());
	expect($kinds)->toContain(['handover', null])->and($kinds)->toContain(['label', 'Agent/Übergabe'])
		->and($s->counters)->toBe([]);
});

it('delivery only once', function () use ($ctx, $run, $code, $update, $delivery) {
	Fixtures::staging();
	$s = $ctx();
	$update($s, ['licence_end' => '2027-11-10']);

	expect($run($s, 'send_delivery_mail', $delivery))->toBe(['status' => 'sent'])
		->and($code(fn () => $run($s, 'send_delivery_mail', $delivery)))->toBe('already_delivered')
		->and(SwopsAction::where('kind', 'delivery')->count())->toBe(1);
});

it('delivery only once, after the app dispatch tick', function () use ($ctx, $run, $code, $update, $delivery) {
	// The second make_ctx of test_delivery_only_once: a fresh database, so no delivery is recorded.
	Fixtures::staging();
	$s = $ctx();
	$update($s, ['licence_end' => '2027-11-10']);
	$s->orders->find('000008')->line('l-o-1')->item()->update(['dispatched_at' => AppTime::of(Fixtures::moment())]);

	expect($code(fn () => $run($s, 'send_delivery_mail', $delivery)))->toBe('already_delivered');
});

it('reads a thread only up to the session moment', function () use ($ctx, $update, $code) {
	// The reference's ctx.mails holds a mail once its date has come, so a thread mail dated after the
	// session's moment neither makes the source a supplier mail nor binds it to the order yet. The
	// source mail itself is looked up by its id, unbounded.
	Fixtures::staging();
	$ctx();
	Fixtures::stored(['id' => 'x1', 'date' => '2026-11-09T07:00:00+00:00', 'from' => 'ComLine <wiesbaden@comline-shop.de>',
		'to' => ['3d@example.test'], 'subject' => 'Lieferstatus', 'thread_id' => 't9', 'body' => 'Ihr Auftrag wurde ausgeliefert.']);
	Fixtures::stored(['id' => 'x2', 'date' => '2026-11-09T12:00:00+00:00', 'from' => 'Shop <3d@example.test>',
		'to' => ['wiesbaden@comline-shop.de'], 'subject' => 'AW: Lieferstatus', 'thread_id' => 't9', 'body' => 'Shop 000008']);
	$session = fn (string $at): Session => Session::start(CarbonImmutable::parse($at), 'rule:3');

	// c2 (VIAK's answer, 10:00) is a supplier source only through ComLine's c1 (09:00) in its thread
	expect($code(fn () => $update($session('2026-11-09T08:30:00+00:00'), ['source_message_id' => 'c2'])))->toBe('source_not_supplier')
		// x1 names the order only through x2, which comes later (12:00)
		->and($code(fn () => $update($session('2026-11-09T10:00:00+00:00'), ['source_message_id' => 'x1'])))->toBe('source_not_bound')
		->and(SwopsAction::count())->toBe(0)
		->and($update($session('2026-11-09T09:00:00+00:00'), ['source_message_id' => 'c2']))->toBe(['status' => 'recorded'])
		->and($update($session('2026-11-09T12:00:00+00:00'), ['source_message_id' => 'x1']))->toBe(['status' => 'recorded']);
});

it('renders the ComLine order word for word', function () use ($run) {
	config(['swops.signature' => 'Team Muster']);
	Fixtures::order(payment: 'paid');

	$run(Session::start(Fixtures::at(0), 'rule:1'), 'send_supplier_order', ['order_number' => '091001']);

	$e = SwopsAction::sole();
	expect($e->subject)->toBe('Bestellung 091001')
		->and($e->to)->toBe([config('swops.supplier_address')])
		->and($e->body)->toBe(str_replace(
			['{{comline.items}}', '{{order.number}}', '{{order.delivery_email}}', '{{order.customer_name}}', '{{signature}}'],
			['- 1x MXO-1 Jahresmietlizenz (Art.-Nr. MXO-Y)', '091001', 'kunde@example.test', 'Muster AG', 'Team Muster'],
			Templates::get('comline_order'),
		))
		->and($e->body)->toEndWith("Danke & freundliche Grüsse\nTeam Muster\n")    // the signature comes from SWOPS_SIGNATURE
		->and($e->message_id)->toMatch('/\A<swops-[0-9a-f-]{36}@viak\.ch>\z/')
		->and($e->mode)->toBe('simulate')    // the session's mode (Fixtures::manage)
		->and($e->data)->toEqual(['tool' => 'send_supplier_order', 'kind' => 'supplier', 'order_number' => '091001'])
		->and(SwopsHistory::sole()->text)->toBe('supplier mail an wiesbaden@comline-shop.de: Bestellung 091001')
		->and(SwopsHistory::sole()->actor)->toBe('rule:1');
});

it('writes nothing outside Software Ops in shadow', function () use ($run, $line) {
	Mail::fake();
	Http::fake();
	Fixtures::order(payment: 'paid');
	Fixtures::stored(Fixtures::status('s1'));
	$snapshot = fn (): array => [
		DB::table('licence_orders')->get()->all(),
		DB::table('licence_order_items')->get()->all(),
		DB::table('invoices')->get()->all(),
	];
	$s = Session::start(Fixtures::at(0), 'rule:1');
	(new Orders)->find('91001');   // creates the swops rows before the snapshot
	$before = $snapshot();

	expect($run($s, 'send_supplier_order', ['order_number' => '091001']))->toBe(['status' => 'sent'])
		->and($run($s, 'record_supplier_update', ['order_number' => '091001', 'outcome' => 'issued',
			'source_message_id' => 's1', 'licence_end' => '2027-11-16']))->toBe(['status' => 'recorded'])
		->and($run($s, 'send_delivery_mail', ['order_number' => '091001', 'item_uuid' => 'u-mxo']))->toBe(['status' => 'sent'])
		->and($run($s, 'mark_line_shipped', ['order_number' => '091001', 'item_uuid' => 'u-mxo']))->toBe(['status' => 'recorded']);

	expect($line('u-mxo')->item->dispatched_at)->toBeNull()
		->and($line('u-mxo')->delivered_at)->not->toBeNull()
		->and($snapshot())->toEqual($before);
	Mail::assertNothingOutgoing();
	Http::assertNothingSent();
});

it('uploads a ComLine invoice once by number', function () use ($run) {
	Fixtures::order();
	Fixtures::stored(Fixtures::invoice('i1'));
	$s = Session::start(Fixtures::at(0), 'rule:4');

	expect($run($s, 'upload_supplier_invoice', ['message_id' => 'i1', 'invoice_no' => '38000001', 'order_number' => '091001']))
		->toBe(['status' => 'recorded'])
		->and($run($s, 'upload_supplier_invoice', ['message_id' => 'i2', 'invoice_no' => '38000001']))->toBe(['status' => 'done'])
		->and($run($s, 'upload_supplier_invoice', ['message_id' => 'i3', 'invoice_no' => '38000002']))->toBe(['status' => 'recorded']);

	[$first, $second] = SwopsAction::orderBy('id')->get()->all();
	expect(SwopsAction::count())->toBe(2)
		->and($first->kind)->toBe('invoice_upload')->and($first->key)->toBe('38000001')
		->and($first->licence_order_id)->toBe((new Orders)->find('91001')->order()->id)
		->and($first->data)->toEqual(['tool' => 'upload_supplier_invoice', 'kind' => 'invoice_upload', 'message_id' => 'i1',
			'invoice_no' => '38000001', 'order_number' => '091001'])
		->and($second->key)->toBe('38000002')->and($second->licence_order_id)->toBeNull()
		->and($second->data['order_number'])->toBeNull()
		->and(SwopsHistory::count())->toBe(0)   // the upload adds no history row of its own
		->and($s->counters)->toBe([]);
});

it('refuses free text in phase 1', function () use ($ctx, $run, $code, $update, $delivery) {
	Fixtures::staging();
	$s = $ctx();

	expect($code(fn () => $run($s, 'send_supplier_order', ['order_number' => '000008', 'note' => 'Danke'])))->toBe('free_text_not_in_phase_1')
		->and(SwopsAction::count())->toBe(0)->and($s->counters)->toBe([])
		->and($run($s, 'send_supplier_order', ['order_number' => '000008', 'note' => '']))->toBe(['status' => 'sent']);

	$update($s, ['licence_end' => '2027-11-10']);
	expect($code(fn () => $run($s, 'send_delivery_mail', [...$delivery, 'personal_text' => 'Viel Erfolg'])))->toBe('free_text_not_in_phase_1')
		->and(SwopsAction::where('kind', 'delivery')->count())->toBe(0)
		->and($run($s, 'send_delivery_mail', [...$delivery, 'personal_text' => null]))->toBe(['status' => 'sent'])
		->and(SwopsAction::where('kind', 'delivery')->sole()->body)->not->toContain('{{');
});

it('fills, checks recipients and limits with the reference codes', function () use ($code) {
	// The phase-1 parts of core/tests/test_rules.py: fill, check_recipient, check_limits, RuleViolation.
	Fixtures::staging();
	$s = Session::start(Fixtures::moment(), 'rule:1');
	$order = $s->orders->find('000008');
	$order->line('l-o-1')->state()->update(['licence_end' => '2027-11-01']);
	$item = ['item_uuid' => 'l-o-1'];

	expect(Placeholders::fill('{{order.number}}|{{order.invoice_number}}|{{order.customer_name}}|{{order.delivery_email}}|'
		.'{{item.title}}|{{item.quantity}}|{{ item.sku }}|{{item.licence_end}}', $order, $item))
		->toBe('000008|R8|Muster AG|lizenz@example.test|'.Fixtures::STAGING_TITLE.'|1|CHA-1001|01.11.2027')
		->and(Placeholders::fill('Grüsse {{signature}}', null))->toBe('Grüsse '.config('swops.signature'))    // needs no order
		->and($code(fn () => Placeholders::fill('{{order.number}}', null)))->toBe('no_order')
		->and($code(fn () => Placeholders::fill('{{item.sku}}', $order)))->toBe('no_item')
		->and($code(fn () => Placeholders::fill('{{item.sku}}', $order, ['item_uuid' => 'nope'])))->toBe('no_item')
		->and($code(fn () => Placeholders::fill('Hallo {{item.acount}}', $order, $item)))->toBe('unknown_placeholder')
		->and($code(fn () => Placeholders::fill('{{price.chf_excl}}', $order, ['price_chf_excl' => '680'])))->toBe('unknown_placeholder');
	$order->line('l-o-1')->state()->update(['licence_end' => null]);
	expect($code(fn () => Placeholders::fill('{{item.licence_end}}', $order, $item)))->toBe('missing_value');

	Recipients::check('supplier', ['wiesbaden@comline-shop.de'], $order);
	Recipients::check('delivery', ['LIZENZ@example.test'], $order);
	expect($code(fn () => Recipients::check('supplier', ['anna@example.test'], $order)))->toBe('recipient_not_allowed')
		->and($code(fn () => Recipients::check('delivery', ['kunde@example.test'], $order)))->toBe('recipient_not_allowed')
		->and($code(fn () => Recipients::check('delivery', [], $order)))->toBe('recipient_not_allowed')
		->and($code(fn () => Recipients::check('customer', ['kunde@example.test'], $order)))->toBe('recipient_not_allowed');

	$s->counters = ['mails' => 2];
	Limits::check($s, 'mail');
	$s->counters = ['mails' => 3];
	expect($code(fn () => Limits::check($s, 'mail')))->toBe('limit_mails')
		->and($code(fn () => Limits::check($s, 'supplier')))->toBe('limit_mails')
		->and($s->counters)->toBe(['mails' => 3]);   // never increments
	$s->counters = ['mails' => 1, 'supplier_orders' => 1];
	expect($code(fn () => Limits::check($s, 'supplier')))->toBe('limit_supplier_orders');
	Limits::check($s, 'mail');

	$v = new RuleViolation('x', 'why');
	expect($v->getMessage())->toBe('x: why')->and($v->code)->toBe('x')->and($v->getCode())->toBe('x')->and($v->reason)->toBe('why');
});

it('refuses an unknown tool', function () use ($ctx, $run, $code) {
	expect($code(fn () => $run($ctx(), 'nope', [])))->toBe('unknown_tool');
});

it('derives the mail columns once', function () {
	$mail = Fixtures::stored(Fixtures::confirmation('k1'));

	expect($mail->wasRecentlyCreated)->toBeTrue()
		->and($mail->kind)->toBe('confirmation')->and($mail->shop_number)->toBe(91001)
		->and($mail->comline_order_no)->toBe('57000001')->and($mail->invoice_no)->toBeNull()
		->and($mail->from_comline)->toBeTrue()->and($mail->viak_sent)->toBeFalse()
		->and($mail->to_comline)->toBeFalse()->and($mail->own)->toBeFalse();

	$again = Fixtures::stored([...Fixtures::confirmation('k1'), 'subject' => 'Anders', 'body' => 'Anders']);
	expect($again->wasRecentlyCreated)->toBeFalse()->and($again->id)->toBe($mail->id)
		->and($again->kind)->toBe('confirmation')->and($again->subject)->toBe($mail->subject)
		->and(SwopsMail::count())->toBe(1);

	$viak = Fixtures::stored(Fixtures::viakMail('v1', 'Bestellung 91001'));
	$invoice = Fixtures::stored(Fixtures::invoice('i1'));
	expect($viak->kind)->toBe('other')->and($viak->viak_sent)->toBeTrue()->and($viak->to_comline)->toBeTrue()
		->and($viak->from_comline)->toBeFalse()->and($viak->shop_number)->toBeNull()
		->and($invoice->kind)->toBe('invoice')->and($invoice->invoice_no)->toBe('38000001')->and($invoice->shop_number)->toBe(91001);
});

it('gives a stored mail back in the domain shape', function () {
	$m1 = Fixtures::toolMails()['m1'];
	$mail = Fixtures::stored([...$m1, 'message_id' => '<m1@example.test>', 'dkim' => 'none']);

	expect($mail->toMailArray())->toBe([
		'id' => 'm1', 'message_id' => '<m1@example.test>', 'thread_id' => 't1', 'date' => '2026-11-09T08:00:00+00:00',
		'from' => 'Anna <anna@example.test>', 'to' => 'hallo@example.test', 'cc' => null, 'reply_to' => null,
		'subject' => 'Frage', 'body' => $m1['body'], 'dkim' => 'none',
	])->and(DB::table('swops_mails')->value('sent_at'))->toBe('2026-11-09 09:00:00');   // stored in app time
});

it('marks a mail Software Ops sent as its own', function () use ($run) {
	Fixtures::order(payment: 'paid');
	$run(Session::start(Fixtures::at(0), 'rule:1'), 'send_supplier_order', ['order_number' => '091001']);
	$sent = SwopsAction::sole();

	$own = Fixtures::stored([...Fixtures::viakMail('v1', $sent->subject), 'message_id' => $sent->message_id]);
	$other = Fixtures::stored([...Fixtures::viakMail('v2', $sent->subject), 'message_id' => '<v2@example.test>']);

	expect($own->own)->toBeTrue()->and($other->own)->toBeFalse();
});

it('writes instants in app time', function () use ($run, $line) {
	Fixtures::staging();
	$run(Session::start(Fixtures::moment(), 'rule:1'), 'send_supplier_order', ['order_number' => '000008']);   // 09:00 UTC

	expect(DB::table('swops_lines')->where('id', $line()->id)->value('supplier_ordered_at'))->toBe('2026-11-10 10:00:00')
		->and(DB::table('swops_history')->value('occurred_at'))->toBe('2026-11-10 10:00:00');
});
