<?php

declare(strict_types=1);

use App\Models\LicenceOrderItem;
use App\Swops\Domain\ComLineMail;
use App\Swops\Domain\MailItem;
use App\Swops\Domain\Routing;
use App\Swops\Engine\Engine;
use App\Swops\Engine\Outcome;
use App\Swops\Engine\OutcomeLog;
use App\Swops\Models\SwopsAction;
use App\Swops\Models\SwopsHistory;
use App\Swops\Models\SwopsLine;
use App\Swops\Models\SwopsMail;
use App\Swops\Models\SwopsOutcome;
use App\Swops\Orders\LineStatus;
use App\Swops\Orders\Orders;
use App\Swops\Orders\OrderView;
use App\Swops\Support\AppTime;
use App\Swops\Tools\RuleViolation;
use App\Swops\Tools\Session;
use App\Swops\Tools\ToolDispatcher;
use Carbon\CarbonImmutable;
use Tests\Feature\Swops\Support\Fixtures;
use Tests\Unit\Swops\Fixtures\ComLineBodies;

// Port of flow/tests/test_engine.py from test_happy_path through
// test_licence_data_without_issued_at_is_ordered_and_delivered, without test_routing (Task 2) and
// test_duplicate_events (Task 7, the inbox drops repeats). How the reference maps:
// - `ctx.standin.recorded` is the swops_actions rows in id order; orders are read fresh through
//   `new Orders`, and a line's `dispatched_at` is `LineView::dispatchedAt()` (the app's tick, else
//   Software Ops' shipped mark).
// - The app is paid before a payment event, so an open order gets `Fixtures::paid` before `onPaid`.
// - A second `setup()` inside one test is `Fixtures::fresh()`.
// - A line's supply path and article no follow its product: elis is a McNeel line, direct a formZ
//   line, epic an Epic Games line, a line without a path a free line; a line without an article no
//   is a product without a supplier article. ENS-1 is a Chaos product here (see the no_template test).

$at = Fixtures::at(...);
$triple = fn (Outcome $o): array => [$o->rule, $o->kind, $o->reason];
$recorded = fn (): array => SwopsAction::orderBy('id')->get()->toArray();
$kinds = fn (): array => SwopsAction::orderBy('id')->pluck('kind')->all();
$view = fn (string $n = '91001'): OrderView => (new Orders)->find($n);
$status = function (string $uuid, string $n = '91001'): string {
	$view = (new Orders)->find($n);

	return LineStatus::of($view, $view->line($uuid));
};
$state = fn (string $uuid): SwopsLine => SwopsLine::firstOrCreate(['licence_order_item_id' => LicenceOrderItem::where('uuid', $uuid)->value('id')]);
$ts = fn (?DateTimeInterface $t): ?int => $t?->getTimestamp();
$dispatched = fn (string $uuid, string $n = '91001'): ?int => (new Orders)->find($n)->line($uuid)->dispatchedAt()?->getTimestamp();
$history = fn (string $n = '91001'): array => (new Orders)->find($n)->history()->all();
$ruleTexts = fn (string $n = '91001'): array => (new Orders)->find($n)->history()->where('kind', 'rule')->pluck('text')->values()->all();
$uploads = fn (): array => SwopsAction::where('kind', 'invoice_upload')->orderBy('id')->get()->map(fn (SwopsAction $a) => $a->data)->all();
$itemsOf = fn (string ...$kinds): array => SwopsAction::whereIn('kind', $kinds)->orderBy('id')->get()->map(fn (SwopsAction $a) => $a->data['item_uuid'])->all();
$code = function (Closure $call): string {
	try {
		$call();
	} catch (RuleViolation $e) {
		return $e->code;
	}

	throw new RuntimeException('no refusal');
};
$ens = ['u-ens', 'ENS-1', 'ENS-1Y', 1];
$fourLines = function (): array {
	Fixtures::product('Chaos', 'CHA-3', 'CHAOS-3');
	Fixtures::product('Chaos', 'CHA-4', 'CHAOS-4');

	return [Fixtures::MXO, Fixtures::CHAOS, ['u-3', 'CHA-3', 'CHAOS-3', 1], ['u-4', 'CHA-4', 'CHAOS-4', 1]];
};
$fourItems = [Fixtures::MXO_STATUS, Fixtures::CHAOS_STATUS, '1/ZS-3/Chaos Drei */CHAOS-3', '1/ZS-4/Chaos Vier */CHAOS-4'];

beforeEach(function () {
	Fixtures::manage();
});

// --- the path through all rules ---------------------------------------------

it('happy path', function () use ($at, $triple, $kinds, $view, $status, $state, $ts, $dispatched, $history) {
	$order = Fixtures::order();
	$engine = Fixtures::engine();

	Fixtures::paid($order);
	$r = $engine->onPaid('91001', 'pay:91001', $at(0));
	expect($triple($r))->toBe([1, 'act', null])->and($r->orderNumber)->toBe('091001')->and($r->itemUuids)->toBe(['u-mxo'])
		->and($view()->payment())->toBe('paid')->and($ts($view()->state()->paid_at))->toBe($at(0)->getTimestamp())
		->and($kinds())->toBe(['supplier'])->and($status('u-mxo'))->toBe('ordered');

	$r = $engine->onMail(Fixtures::stored(Fixtures::confirmation('c1')), $at(1));
	expect($triple($r))->toBe([2, 'act', null])->and($r->orderNumber)->toBe('091001')->and($r->itemUuids)->toBe(['u-mxo'])
		->and($status('u-mxo'))->toBe('confirmed')->and($state('u-mxo')->supplier_order_no)->toBe('57000001');

	$r = $engine->onMail(Fixtures::stored(Fixtures::status('s1')), $at(2));
	expect($triple($r))->toBe([3, 'act', null])
		->and(array_count_values($kinds())['delivery'])->toBe(1)
		->and($kinds())->toBe(['supplier', 'update', 'update', 'delivery', 'shipped'])
		// R86: the issued update repeats no ComLine order no. the line already has
		->and(SwopsAction::where('kind', 'update')->orderBy('id')->get()->map(fn (SwopsAction $a) => $a->data['supplier_order_no'])->all())
		->toBe(['57000001', null])
		->and($status('u-mxo'))->toBe('delivered')->and($dispatched('u-mxo'))->toBe($at(2)->getTimestamp())
		// a renewal (R-MXO-Y) without a previous end: 12 months from issue, estimated
		->and($state('u-mxo')->licence_end->toDateString())->toBe('2027-11-18')->and($state('u-mxo')->licence_end_estimated)->toBeTrue();
	$rules = array_values(array_map(fn (SwopsHistory $e) => [$e->actor, $e->text], array_filter($history(), fn (SwopsHistory $e) => $e->kind === 'rule')));
	expect($rules)->toBe([['rule:1', 'act:'], ['rule:2', 'act:'], ['rule:3', 'act:']]);
});

it('split order', function () use ($at, $triple, $status, $state, $itemsOf) {
	// Review Focus 2: ComLine splits the shop order; each mail moves only its own line.
	$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order(lines: [Fixtures::MXO, Fixtures::CHAOS]));
	$st = fn (): array => [$status('u-mxo'), $status('u-chaos')];

	$r = $engine->onMail(Fixtures::stored(Fixtures::confirmation('c1', items: [Fixtures::MXO_CONF])), $at(1));
	expect($triple($r))->toBe([2, 'act', null])->and($r->itemUuids)->toBe(['u-mxo'])->and($st())->toBe(['confirmed', 'ordered']);
	$r = $engine->onMail(Fixtures::stored(Fixtures::confirmation('c2', orderNo: '57000002', items: [Fixtures::CHAOS_CONF])), $at(1, 10));
	expect($triple($r))->toBe([2, 'act', null])->and($r->itemUuids)->toBe(['u-chaos'])->and($st())->toBe(['confirmed', 'confirmed'])
		->and([$state('u-mxo')->supplier_order_no, $state('u-chaos')->supplier_order_no])->toBe(['57000001', '57000002']);
	$r = $engine->onMail(Fixtures::stored(Fixtures::status('s1', items: [Fixtures::MXO_STATUS])), $at(2));
	expect($triple($r))->toBe([3, 'act', null])->and($st())->toBe(['delivered', 'confirmed']);
	$r = $engine->onMail(Fixtures::stored(Fixtures::status('s2', orderNo: '57000002', items: [Fixtures::CHAOS_STATUS])), $at(2, 10));
	expect($triple($r))->toBe([3, 'act', null])->and($st())->toBe(['delivered', 'delivered'])
		->and($itemsOf('delivery'))->toBe(['u-mxo', 'u-chaos']);
});

it('human issued first then status is done', function () use ($at, $triple, $recorded, $view, $state, $dispatched) {
	// Review Focus 3: a person delivered before the Lieferstatus arrived.
	$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());
	$engine->onMail(Fixtures::stored(Fixtures::confirmation('c1')), $at(1));
	$state('u-mxo')->update(['issued_at' => AppTime::of($at(2, 8))]);
	$view()->line('u-mxo')->item()->update(['dispatched_at' => AppTime::of($at(2, 8))]);   // the person's "Versendet" tick
	$before = $recorded();
	$r = $engine->onMail(Fixtures::stored(Fixtures::status('s1')), $at(2, 10));
	expect($triple($r))->toBe([3, 'done', null])->and($recorded())->toBe($before);

	// issued but not yet delivered (the delivery waits on a person): left alone as well
	Fixtures::fresh();
	$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());
	$state('u-mxo')->update(['issued_at' => AppTime::of($at(1, 8))]);
	$before = $recorded();
	expect($triple($engine->onMail(Fixtures::stored(Fixtures::status('s1')), $at(1, 10))))->toBe([3, 'done', null])
		->and($recorded())->toBe($before)->and($dispatched('u-mxo'))->toBeNull();
});

it('later payment keeps paid_at', function () use ($at, $view, $ts) {
	// R80: a later payment event (another id) does not move paid_at and so not the paid deadline.
	Fixtures::product('McNeel', 'RH-8', null);
	$first = Fixtures::order(lines: [Fixtures::MXO]);
	$second = Fixtures::order('91002', [['u-2', 'RH-8', null, 1]]);   // the reference's line u-2 with path elis
	$engine = Fixtures::engine();

	Fixtures::paid($first);
	expect($engine->onPaid('91001', 'pay:91001', $at(0))->kind)->toBe('act')
		->and($engine->onPaid('91001', 'pay:91001-2', $at(1, 11))->kind)->toBe('done')
		->and($ts($view()->state()->paid_at))->toBe($at(0)->getTimestamp());
	// an order without ComLine progress keeps its first paid_at as well
	Fixtures::paid($second);
	expect($engine->onPaid('91002', 'pay:91002', $at(0))->kind)->toBe('skip')
		->and($engine->onPaid('91002', 'pay:91002-2', $at(2))->kind)->toBe('skip')
		->and($ts($view('91002')->state()->paid_at))->toBe($at(0)->getTimestamp());
});

it('frozen hands on', function () use ($at, $triple, $recorded, $view, $status) {
	// Review Focus 5: refund after ordering.
	$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());
	$view()->state()->update(['frozen' => true]);
	$before = $recorded();
	expect($triple($engine->onMail(Fixtures::stored(Fixtures::confirmation('c1')), $at(1))))->toBe([2, 'hand_on', 'frozen'])
		->and($triple($engine->onMail(Fixtures::stored(Fixtures::status('s1')), $at(2))))->toBe([3, 'hand_on', 'frozen'])
		->and($triple($engine->onPaid('91001', 'pay:again', $at(2))))->toBe([1, 'hand_on', 'frozen'])
		->and($recorded())->toBe($before)->and($status('u-mxo'))->toBe('ordered');

	// a payment signal does not turn a cancelled payment (frozen) into a paid one
	Fixtures::fresh();
	Fixtures::order(payment: 'cancelled');
	$engine = Fixtures::engine();
	expect($triple($engine->onPaid('91001', 'pay:91001', $at(0))))->toBe([1, 'hand_on', 'frozen'])
		->and($view()->payment())->toBe('cancelled')->and($view()->state()->paid_at)->toBeNull()->and($recorded())->toBe([]);
});

// --- hand-on reasons ----------------------------------------------------------

// Each case builds its world and returns the event to fire (the reference's `_<case>` functions).
$cases = [
	'_no_shop_number' => function () use ($at): Closure {
		$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());
		$m = Fixtures::confirmation('c1');
		$m['body'] = str_replace('91001 / Muster AG', 'Muster AG', $m['body']);

		return fn () => $engine->onMail(Fixtures::stored($m), $at(1));
	},
	'_order_not_found' => function () use ($at): Closure {
		$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());

		return fn () => $engine->onMail(Fixtures::stored(Fixtures::confirmation('c1', shop: '99999')), $at(1));
	},
	'_article_unknown' => function () use ($at): Closure {
		$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());

		return fn () => $engine->onMail(Fixtures::stored(Fixtures::confirmation('c1', items: [Fixtures::CHAOS_CONF])), $at(1));
	},
	'_not_ordered' => function () use ($at): Closure {
		Fixtures::order(payment: 'paid');
		$engine = Fixtures::engine();

		return fn () => $engine->onMail(Fixtures::stored(Fixtures::confirmation('c1')), $at(1));
	},
	'_not_esd' => function () use ($at): Closure {
		$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());
		$m = Fixtures::status('s1');
		$m['body'] = str_replace('ESD - Electronic Software Distribution', 'Paketdienst', $m['body']);

		return fn () => $engine->onMail(Fixtures::stored($m), $at(1));
	},
	'_no_delivery_address' => function () use ($at): Closure {
		$order = Fixtures::order();
		Fixtures::noDeliveryAddress($order);
		Fixtures::paid($order);
		$engine = Fixtures::engine();

		return fn () => $engine->onPaid('91001', 'pay:91001', $at(0));
	},
	'_article_no_missing' => function () use ($at): Closure {
		Fixtures::product('Maxon', 'MXO-2', null);    // the reference's MXO line with supplier_article_no None
		Fixtures::paid(Fixtures::order(lines: [['u-mxo', 'MXO-2', null, 1]]));
		$engine = Fixtures::engine();

		return fn () => $engine->onPaid('91001', 'pay:91001', $at(0));
	},
	'_above_limit' => function () use ($at): Closure {
		$order = Fixtures::order();
		$order->invoice->update(['grand_total' => '735.08']);    // the reference's staging invoice
		Fixtures::paid($order);
		$engine = Fixtures::engine(maxOrderChf: '500.00');

		return fn () => $engine->onPaid('91001', 'pay:91001', $at(0));
	},
	'_invoice_correction' => function () use ($at): Closure {
		$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());
		$m = Fixtures::mk('r1', 'Ihre ComLine Rechnungskorrektur 38000002 | 15000001 | 91001', ComLineBodies::INVOICE_BODY, ComLineMail::INVOICES);

		return fn () => $engine->onMail(Fixtures::stored($m), $at(1));
	},
	'_not_machine_readable' => function () use ($at): Closure {
		$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());
		$m = Fixtures::confirmation('c1', items: [str_replace('*/', '', Fixtures::MXO_CONF)]);

		return fn () => $engine->onMail(Fixtures::stored($m), $at(1));
	},
	'_sender_not_authenticated' => function () use ($at): Closure {
		$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());    // R89: the engine requires DKIM by default
		$m = Fixtures::confirmation('c1');
		$m['dkim'] = 'fail';

		return fn () => $engine->onMail(Fixtures::stored($m), $at(1));
	},
	'_dkim_missing' => function () use ($at): Closure {
		$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());
		$m = Fixtures::confirmation('c1');
		unset($m['dkim']);

		return fn () => $engine->onMail(Fixtures::stored($m), $at(1));
	},
	'_already_ordered' => function () use ($at, $state): Closure {
		// One line ordered by hand, the other not: rule 1 must not order the first one again.
		$order = Fixtures::order(lines: [Fixtures::MXO, Fixtures::CHAOS]);
		$state('u-mxo')->update(['supplier_order_no' => '57000001']);
		Fixtures::paid($order);
		$engine = Fixtures::engine();

		return fn () => $engine->onPaid('91001', 'pay:91001', $at(0));
	},
	'_supplier_already_has_order' => function () use ($at): Closure {
		// R81: a Lieferstatus naming the order is already in the mailbox (ordered outside the system).
		$order = Fixtures::order();
		Fixtures::stored(Fixtures::status('s0'));
		Fixtures::paid($order);
		$engine = Fixtures::engine();

		return fn () => $engine->onPaid('91001', 'pay:91001', $at(1));
	},
	'_viak_already_ordered' => function () use ($at): Closure {
		// R85: VIAK's own mail to ComLine names the shop number, in any wording.
		$order = Fixtures::order();
		Fixtures::stored(Fixtures::viakMail('v0', 'Bestellung91001 / Maxon One'));
		Fixtures::paid($order);
		$engine = Fixtures::engine();

		return fn () => $engine->onPaid('91001', 'pay:91001', $at(1));
	},
	'_limit_mails' => function () use ($at, $fourLines, $fourItems): Closure {
		$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order(lines: $fourLines()));

		return fn () => $engine->onMail(Fixtures::stored(Fixtures::status('s1', items: $fourItems)), $at(1));
	},
	'_rule3_no_delivery_address' => function () use ($at): Closure {
		$order = Fixtures::order();
		$engine = Fixtures::ordered(Fixtures::engine(), $order);
		Fixtures::noDeliveryAddress($order);

		return fn () => $engine->onMail(Fixtures::stored(Fixtures::status('s1')), $at(1));
	},
	'_implausible_date' => function () use ($at, $state): Closure {
		// A renewal of a licence that lapsed long ago: the computed end is already past.
		$order = Fixtures::order();
		$state('u-mxo')->update(['renews_end' => '2024-01-10']);
		$engine = Fixtures::ordered(Fixtures::engine(), $order);

		return fn () => $engine->onMail(Fixtures::stored(Fixtures::status('s1')), $at(1));
	},
	'_renewal_mismatch' => function () use ($at, $state): Closure {
		// R87: the shop knows the line as a renewal, the Lieferstatus delivers a new licence.
		$order = Fixtures::order();
		$state('u-mxo')->update(['renews_end' => '2026-03-18']);
		$engine = Fixtures::ordered(Fixtures::engine(), $order);

		return fn () => $engine->onMail(Fixtures::stored(Fixtures::status('s1', items: ['1/ZS-653192/Maxon One (NFL) (1Y) */MXO-Y'])), $at(1));
	},
	'_unknown_logistics_subject' => function () use ($at): Closure {
		// R88: the logistics sender with a subject that matches no pattern.
		$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());

		return fn () => $engine->onMail(Fixtures::stored(Fixtures::mk('u1', 'Ihre ComLine Lieferavis 57000001', ComLineBodies::STATUS_BODY)), $at(1));
	},
	'_unknown_invoice_subject' => function () use ($at): Closure {
		// R88: the invoice sender with a subject that matches no pattern (e.g. a credit note).
		$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());
		$m = Fixtures::mk('u2', 'Ihre ComLine Gutschrift 38000003 | 15000001 | 91001', ComLineBodies::INVOICE_BODY, ComLineMail::INVOICES);

		return fn () => $engine->onMail(Fixtures::stored($m), $at(1));
	},
];

it('hand on reasons', function (string $reason, int $rule, string $case) use ($cases, $triple, $recorded) {
	$fire = $cases[$case]();
	$before = $recorded();
	$out = $fire();

	expect($triple($out))->toBe([$rule, 'hand_on', $reason])->and($recorded())->toBe($before);
})->with([
	['no_shop_number', 2, '_no_shop_number'],
	['order_not_found', 2, '_order_not_found'],
	['article_unknown', 2, '_article_unknown'],
	['not_ordered', 2, '_not_ordered'],
	['not_esd', 3, '_not_esd'],
	['no_delivery_address', 1, '_no_delivery_address'],
	['article_no_missing', 1, '_article_no_missing'],
	['above_limit', 1, '_above_limit'],
	['invoice_correction', 4, '_invoice_correction'],
	['not_machine_readable', 2, '_not_machine_readable'],
	['sender_not_authenticated', 2, '_sender_not_authenticated'],
	['sender_not_authenticated', 2, '_dkim_missing'],
	// checks the engine can see before its first dispatch (no half-done steps); no_template has its own test
	['already_ordered', 1, '_already_ordered'],
	['supplier_already_has_order', 1, '_supplier_already_has_order'],
	['viak_already_ordered', 1, '_viak_already_ordered'],
	['limit_mails', 3, '_limit_mails'],
	['no_delivery_address', 3, '_rule3_no_delivery_address'],
	['implausible_date', 3, '_implausible_date'],
	['renewal_mismatch', 3, '_renewal_mismatch'],
	['not_machine_readable', 2, '_unknown_logistics_subject'],
	['not_machine_readable', 4, '_unknown_invoice_subject'],
]);

/*
 * The `no_template` case of `test_hand_on_reasons`. The reference orders an ENS-1 line made by
 * "Enscape" on the ComLine path, and rule 3 hands on `no_template`. Here the supply path and the
 * delivery template both follow the manufacturer, so every ComLine line (Chaos, Maxon) has a
 * template and `no_template` is unreachable from the engine. The refusal is checked on the delivery
 * tool itself, for an Act-3D line (supply path avangate) with a recorded issued licence.
 */
it('hand on reasons, no_template is the delivery tool refusal', function () use ($at, $state, $code, $recorded) {
	Fixtures::product('Act-3D', 'LUM-1', null);
	Fixtures::order(lines: [['u-lum', 'LUM-1', null, 1]], payment: 'paid');
	$state('u-lum')->update(['issued_at' => AppTime::of($at(1)), 'licence_end' => '2027-11-17']);
	$before = $recorded();

	expect((new Orders)->find('91001')->comlineLines())->toBe([])
		->and($code(fn () => (new ToolDispatcher)->dispatch(Session::start($at(1), 'rule:3'), 'send_delivery_mail',
			['order_number' => '091001', 'item_uuid' => 'u-lum'])))->toBe('no_template')
		->and($recorded())->toBe($before);
});

it('dkim is checked before the machine mail hand ons', function () use ($at, $triple, $recorded) {
	// I3: for the two machine senders DKIM comes first, so a forged mail in an odd format is
	// sender_not_authenticated (a person), not not_machine_readable (the AI).
	$engine = Fixtures::ordered(Fixtures::engine(requireDkim: true), Fixtures::order());
	$before = $recorded();
	$unknown = Fixtures::mk('u1', 'Ihre ComLine Lieferavis 57000001', ComLineBodies::STATUS_BODY);    // unknown subject
	unset($unknown['dkim']);
	expect($triple($engine->onMail(Fixtures::stored($unknown), $at(1))))->toBe([2, 'hand_on', 'sender_not_authenticated']);
	$broken = Fixtures::confirmation('c1', items: [str_replace('*/', '', Fixtures::MXO_CONF)]);    // body does not parse
	$broken['dkim'] = 'fail';
	expect($triple($engine->onMail(Fixtures::stored($broken), $at(1, 10))))->toBe([2, 'hand_on', 'sender_not_authenticated']);
	$credit = Fixtures::mk('u2', 'Ihre ComLine Gutschrift 38000003 | 15000001 | 91001', ComLineBodies::INVOICE_BODY, ComLineMail::INVOICES);
	unset($credit['dkim']);
	expect($triple($engine->onMail(Fixtures::stored($credit), $at(1, 11))))->toBe([4, 'hand_on', 'sender_not_authenticated'])
		->and($recorded())->toBe($before);
	// with DKIM the same mails are not machine-readable; rule 3's goes to the AI too (R111)
	foreach ([['u1b', $unknown], ['c1b', $broken]] as [$mid, $m]) {
		$r = $engine->onMail(Fixtures::stored([...$m, 'id' => $mid, 'dkim' => 'pass']), $at(2));
		expect($triple($r))->toBe([2, 'hand_on', 'not_machine_readable'])->and(Routing::route($r->rule, $r->reason))->toBe('ai');
	}
	$lieferstatus = Fixtures::status('s1', items: [str_replace('*/', '', Fixtures::MXO_STATUS)]);
	$r = $engine->onMail(Fixtures::stored($lieferstatus), $at(2, 10));
	expect($triple($r))->toBe([3, 'hand_on', 'not_machine_readable'])->and(Routing::route($r->rule, $r->reason))->toBe('ai');
	// without require_dkim (the replay) nothing changes
	Fixtures::fresh();
	$engine = Fixtures::ordered(Fixtures::engine(requireDkim: false), Fixtures::order());
	expect($triple($engine->onMail(Fixtures::stored($unknown), $at(1))))->toBe([2, 'hand_on', 'not_machine_readable']);
});

it('confirmation before payment blocks a second order', function () use ($at, $triple, $recorded, $kinds, $status, $history) {
	// R81, the shape of replay order 12958: VIAK ordered outside the system, ComLine's confirmation
	// arrives before the payment, so rule 2 hands on; the payment must not order again.
	$order = Fixtures::order();
	$engine = Fixtures::engine();
	expect($triple($engine->onMail(Fixtures::stored(Fixtures::confirmation('c1')), $at(0, 10))))->toBe([2, 'hand_on', 'not_ordered']);
	$before = $recorded();
	$hist = count($history());
	Fixtures::paid($order);
	$r = $engine->onPaid('91001', 'pay:91001', $at(1));
	expect($triple($r))->toBe([1, 'hand_on', 'supplier_already_has_order'])->and($r->detail)->toBe('c1')
		->and($recorded())->toBe($before)->and($kinds())->not->toContain('supplier')
		->and($status('u-mxo'))->toBe('paid')
		->and(array_map(fn (SwopsHistory $e) => $e->text, array_slice($history(), $hist)))->toBe(['hand_on: supplier_already_has_order (to person)']);
});

it('supplier mails of other orders or kinds do not block', function () use ($at, $triple) {
	// Only a confirmation or Lieferstatus with this order's shop number blocks rule 1.
	$order = Fixtures::order();
	Fixtures::order('91002', [['u-mxo-2', 'MXO-1', 'MXO-Y', 1]]);
	$engine = Fixtures::engine();
	Fixtures::stored(Fixtures::confirmation('c2', shop: '91002'));
	Fixtures::stored(Fixtures::mk('i1', ComLineBodies::INVOICE_SUBJECT, ComLineBodies::INVOICE_BODY, ComLineMail::INVOICES));    // invoice for 91001
	Fixtures::stored(Fixtures::mk('n1', 'News', '91001', ComLineMail::NEWSLETTER));
	Fixtures::paid($order);

	expect($triple($engine->onPaid('91001', 'pay:91001', $at(1))))->toBe([1, 'act', null]);
});

it('viak order mail blocks a second order', function () use ($at, $triple, $recorded, $status, $history) {
	// R85: live has no injected state, so rule 1 itself looks for VIAK's order mail to ComLine.
	$order = Fixtures::order();
	$engine = Fixtures::engine();
	Fixtures::stored(Fixtures::viakMail('v0', 'AW: 91001 Maxon One', to: 'Info <info@comline.de>'));    // the reference's `to` is this one-element list
	$hist = count($history());
	Fixtures::paid($order);
	$r = $engine->onPaid('91001', 'pay:91001', $at(1));

	expect($triple($r))->toBe([1, 'hand_on', 'viak_already_ordered'])->and($r->detail)->toBe('v0')
		->and($recorded())->toBe([])->and($status('u-mxo'))->toBe('paid')
		->and(array_map(fn (SwopsHistory $e) => $e->text, array_slice($history(), $hist)))->toBe(['hand_on: viak_already_ordered (to person)']);
});

it('viak mails that do not order do not block', function () use ($at, $triple) {
	// Only a VIAK-sent mail to a ComLine address naming the number as a whole token blocks rule 1.
	$order = Fixtures::order();
	$engine = Fixtures::engine();
	foreach ([
		Fixtures::viakMail('a', 'Bestellung 91001', to: 'kunde@example.test'),                       // not to ComLine
		Fixtures::viakMail('b', 'Auftrag 191001 / 910010'),                                         // no whole token
		Fixtures::viakMail('c', 'Bestellung 91001', sender: 'ComLine <'.ComLineMail::LOGISTICS.'>'),  // not VIAK's
		Fixtures::viakMail('d', 'Bestellung 91002'),                                                // another order
		// R89: dated before the order (10:15 UTC on 01.11.2026), so it cannot be about it
		Fixtures::viakMail('e', 'Bestellung 91001', when: CarbonImmutable::create(2026, 11, 1, 10, 0, 0, 'UTC')),
	] as $m) {
		Fixtures::stored($m);
	}
	Fixtures::paid($order);

	expect($triple($engine->onPaid('91001', 'pay:91001', $at(1))))->toBe([1, 'act', null]);
});

it('second comline order for a line hands on', function () use ($at, $triple, $recorded, $state) {
	// R86, the shape of 12972 and 13017: another ComLine order no. for a line is not "done".
	$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());
	expect($engine->onMail(Fixtures::stored(Fixtures::confirmation('c1')), $at(1))->kind)->toBe('act');
	$before = $recorded();
	$r = $engine->onMail(Fixtures::stored(Fixtures::confirmation('c2', orderNo: '57000002')), $at(1, 10));
	expect($triple($r))->toBe([2, 'hand_on', 'comline_order_conflict'])
		->and($r->detail)->toContain('57000001')->and($r->detail)->toContain('57000002');
	$r = $engine->onMail(Fixtures::stored(Fixtures::status('s2', orderNo: '57000002')), $at(2));
	expect($triple($r))->toBe([3, 'hand_on', 'comline_order_conflict'])
		->and($r->detail)->toContain('57000001')->and($r->detail)->toContain('57000002')
		->and($recorded())->toBe($before)->and($state('u-mxo')->supplier_order_no)->toBe('57000001');
	// the first ComLine order goes on; after the delivery a second confirmation still hands on
	expect($triple($engine->onMail(Fixtures::stored(Fixtures::status('s1')), $at(2, 10))))->toBe([3, 'act', null]);
	$before = $recorded();
	expect($triple($engine->onMail(Fixtures::stored(Fixtures::confirmation('c3', orderNo: '57000003')), $at(10))))
		->toBe([2, 'hand_on', 'comline_order_conflict'])
		->and($triple($engine->onMail(Fixtures::stored(Fixtures::status('s1b')), $at(10, 10))))->toBe([3, 'done', null])    // the same order again
		->and($recorded())->toBe($before);
});

it('lieferstatus records the comline order no', function () use ($at, $triple, $state) {
	// R86: without a confirmation, rule 3 records the ComLine order no. from the Lieferstatus subject.
	$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());

	expect($triple($engine->onMail(Fixtures::stored(Fixtures::status('s1', orderNo: '57000007')), $at(1))))->toBe([3, 'act', null])
		->and($state('u-mxo')->supplier_order_no)->toBe('57000007')
		->and(SwopsAction::where('kind', 'update')->orderBy('id')->get()->map(fn (SwopsAction $a) => $a->data['supplier_order_no'])->all())
		->toBe(['57000007']);
});

it('invoice repeat', function () use ($at, $triple, $uploads) {
	// R86 as a follow-up (spec 1b a): a split order with two ComLine orders takes two invoices; the
	// third is uploaded too, then handed to a person as invoice_repeat.
	$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order(lines: [Fixtures::MXO, Fixtures::CHAOS]));
	$engine->onMail(Fixtures::stored(Fixtures::confirmation('c1', items: [Fixtures::MXO_CONF])), $at(1));
	$engine->onMail(Fixtures::stored(Fixtures::confirmation('c2', orderNo: '57000002', items: [Fixtures::CHAOS_CONF])), $at(1, 10));
	foreach ([['i1', '38000001', $at(2)], ['i2', '38000002', $at(2, 10)]] as [$mid, $no, $when]) {
		$r = $engine->onMail(Fixtures::stored(Fixtures::invoice($mid, $no)), $when);
		expect($triple($r))->toBe([4, 'act', null])->and($r->followUp)->toBeNull();
	}
	$r = $engine->onMail(Fixtures::stored(Fixtures::invoice('i3', '38000003')), $at(3));

	expect($triple($r))->toBe([4, 'act', null])->and($r->followUp)->toBe('invoice_repeat')
		->and($r->detail)->toBe('3 uploaded, 2 ComLine order(s)')
		->and(array_column($uploads(), 'invoice_no'))->toBe(['38000001', '38000002', '38000003']);
});

// --- rule 4: invoices by invoice number (spec 1b a) --------------------------------

it('rule4 uploads by invoice number without shop number', function () use ($at, $triple, $uploads, $history) {
	$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());
	$hist = count($history());
	$r = $engine->onMail(Fixtures::stored(Fixtures::invoice('i1', shop: 'Projekt Muster')), $at(1));
	expect($triple($r))->toBe([4, 'act', null])->and($r->orderNumber)->toBeNull()->and($r->followUp)->toBeNull();
	expect($uploads())->toHaveCount(1)->and($uploads()[0])->toEqual(['tool' => 'upload_supplier_invoice', 'kind' => 'invoice_upload',
		'message_id' => 'i1', 'invoice_no' => '38000001', 'order_number' => null]);
	// a reference that names no known shop order: uploaded without an order as well
	$r = $engine->onMail(Fixtures::stored(Fixtures::invoice('i2', '38000002', shop: '99999')), $at(1, 10));
	expect($triple($r))->toBe([4, 'act', null])->and($r->orderNumber)->toBeNull()
		->and(array_map(fn (array $e) => [$e['invoice_no'], $e['order_number']], $uploads()))->toBe([['38000001', null], ['38000002', null]])
		->and(count($history()))->toBe($hist);
});

it('rule4 same invoice number twice is done', function () use ($at, $triple, $uploads) {
	// Review Focus 1: a resend of the same ComLine invoice, under another reference, is done.
	$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());
	expect($triple($engine->onMail(Fixtures::stored(Fixtures::invoice('i1')), $at(1))))->toBe([4, 'act', null]);
	$r = $engine->onMail(Fixtures::stored(Fixtures::invoice('i2', shop: 'Projekt Muster')), $at(2));
	expect($triple($r))->toBe([4, 'done', null])->and($r->followUp)->toBeNull();
	$r = $engine->onMail(Fixtures::stored(Fixtures::invoice('i3')), $at(3));    // and once more with the shop number
	expect($triple($r))->toBe([4, 'done', null])->and($r->orderNumber)->toBe('091001')->and($r->followUp)->toBeNull()
		->and(array_column($uploads(), 'message_id'))->toBe(['i1']);
});

it('rule4 more invoices than comline orders uploads then follow up', function () use ($at, $triple, $uploads, $ruleTexts) {
	$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());
	expect($engine->onMail(Fixtures::stored(Fixtures::confirmation('c1')), $at(1))->kind)->toBe('act');    // one ComLine order no.
	$r = $engine->onMail(Fixtures::stored(Fixtures::invoice('i1')), $at(2));
	expect($triple($r))->toBe([4, 'act', null])->and($r->followUp)->toBeNull();
	$r = $engine->onMail(Fixtures::stored(Fixtures::invoice('i2', '38000002')), $at(3));

	expect($triple($r))->toBe([4, 'act', null])->and($r->followUp)->toBe('invoice_repeat')
		->and($r->orderNumber)->toBe('091001')->and($r->detail)->toBe('2 uploaded, 1 ComLine order(s)')
		->and(array_column($uploads(), 'invoice_no'))->toBe(['38000001', '38000002'])
		->and(array_slice($ruleTexts(), -2))->toBe(['act:', 'act: (follow-up invoice_repeat, to person)']);
});

it('rule4 frozen order uploads then follow up frozen', function () use ($at, $triple, $uploads, $view, $ruleTexts) {
	$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());
	$view()->state()->update(['frozen' => true]);
	$r = $engine->onMail(Fixtures::stored(Fixtures::invoice('i1')), $at(1));
	expect($triple($r))->toBe([4, 'act', null])->and($r->followUp)->toBe('frozen')->and($r->orderNumber)->toBe('091001');
	// frozen is named before invoice_repeat
	$r = $engine->onMail(Fixtures::stored(Fixtures::invoice('i2', '38000002')), $at(2));

	expect($triple($r))->toBe([4, 'act', null])->and($r->followUp)->toBe('frozen')
		->and(array_column($uploads(), 'invoice_no'))->toBe(['38000001', '38000002'])
		->and(array_slice($ruleTexts(), -1))->toBe(['act: (follow-up frozen, to person)']);
});

it('rule4 correction and dkim fail still hand on', function () use ($at, $triple, $uploads) {
	$engine = Fixtures::ordered(Fixtures::engine(requireDkim: true), Fixtures::order());
	$corr = Fixtures::mk('r1', 'Ihre ComLine Rechnungskorrektur 38000002 | 15000001 | 91001', ComLineBodies::INVOICE_BODY, ComLineMail::INVOICES);
	expect($triple($engine->onMail(Fixtures::stored($corr), $at(1))))->toBe([4, 'hand_on', 'invoice_correction']);
	$m = Fixtures::invoice('i1');
	unset($m['dkim']);
	expect($triple($engine->onMail(Fixtures::stored($m), $at(1, 10))))->toBe([4, 'hand_on', 'sender_not_authenticated'])
		->and($uploads())->toBe([])
		// the same invoice with DKIM passes later; the refused mail did not count as uploaded
		->and($triple($engine->onMail(Fixtures::stored(Fixtures::invoice('i1b')), $at(2))))->toBe([4, 'act', null]);
});

// --- rule 3 unpaid, rule 1 delivers on payment (spec 1b b) --------------------------

it('rule3 unpaid records issued and waits', function () use ($at, $triple, $kinds, $view, $status, $state, $dispatched, $ens) {
	$order = Fixtures::order();
	Fixtures::boughtAhead($order);
	$engine = Fixtures::engine();
	$r = $engine->onMail(Fixtures::stored(Fixtures::status('s1')), $at(1));
	expect($triple($r))->toBe([3, 'act', null])->and($r->detail)->toBe('waiting for payment')
		->and($r->itemUuids)->toBe(['u-mxo'])->and($r->followUp)->toBeNull()
		->and($kinds())->toBe(['update']);
	$u = SwopsAction::sole()->data;
	expect([$u['tool'], $u['outcome'], $u['item_uuid'], $u['supplier_order_no']])->toBe(['record_supplier_update', 'issued', 'u-mxo', '57000001'])
		->and([$u['licence_end'], $u['licence_end_estimated']])->toBe(['2027-11-17', true])
		->and($status('u-mxo'))->toBe('issued')->and($dispatched('u-mxo'))->toBeNull()->and($view()->payment())->toBe('open');

	// only the date check runs while unpaid: no delivery address and no template do not stop it
	// (ENS-1 is a Chaos product here, so only the missing address is exercised; see the no_template test)
	Fixtures::fresh();
	$order = Fixtures::order(lines: [$ens]);
	Fixtures::noDeliveryAddress($order);
	Fixtures::boughtAhead($order);
	$engine = Fixtures::engine();
	$r = $engine->onMail(Fixtures::stored(Fixtures::status('s1', items: ['1/ZS-2/Enscape Annual */ENS-1Y'])), $at(1));
	expect($triple($r))->toBe([3, 'act', null])->and($kinds())->toBe(['update']);

	// a renewal whose computed end is already past still hands on
	Fixtures::fresh();
	$order = Fixtures::order();
	$state('u-mxo')->update(['renews_end' => '2024-01-10']);
	Fixtures::boughtAhead($order);
	$engine = Fixtures::engine();
	expect($triple($engine->onMail(Fixtures::stored(Fixtures::status('s1')), $at(1))))->toBe([3, 'hand_on', 'implausible_date'])
		->and(SwopsAction::count())->toBe(0);
});

it('rule1 payment delivers issued lines', function () use ($at, $triple, $kinds, $view, $status, $ts, $dispatched, $itemsOf) {
	$order = Fixtures::order(lines: [Fixtures::MXO, Fixtures::CHAOS]);
	Fixtures::boughtAhead($order);
	$engine = Fixtures::engine();
	expect($engine->onMail(Fixtures::stored(Fixtures::status('s1', items: [Fixtures::MXO_STATUS])), $at(1))->detail)->toBe('waiting for payment');
	Fixtures::paid($order);
	$r = $engine->onPaid('91001', 'pay:91001', $at(2));
	expect($triple($r))->toBe([1, 'act', null])->and($r->itemUuids)->toBe(['u-mxo'])
		->and($r->detail)->toBe('delivered on payment')
		->and($kinds())->toBe(['update', 'delivery', 'shipped'])->and($kinds())->not->toContain('supplier')
		->and($itemsOf('delivery', 'shipped'))->toBe(['u-mxo', 'u-mxo'])
		->and($status('u-mxo'))->toBe('delivered')->and($dispatched('u-mxo'))->toBe($at(2)->getTimestamp())
		->and($status('u-chaos'))->toBe('ordered')->and($ts($view()->state()->paid_at))->toBe($at(2)->getTimestamp());
	// the other line's Lieferstatus arrives after the payment: rule 3 delivers it as usual
	$r = $engine->onMail(Fixtures::stored(Fixtures::status('s2', orderNo: '57000002', items: [Fixtures::CHAOS_STATUS])), $at(3));

	expect($triple($r))->toBe([3, 'act', null])->and($r->detail)->toBe('')
		->and($status('u-chaos'))->toBe('delivered')->and($kinds())->not->toContain('supplier');
});

/*
 * Rule 1 checks what it can see of the delivery steps before dispatching (like rule 3). The first
 * part of the reference (an ENS-1 line of "Enscape" hands on `no_template` at the payment) is checked
 * on the delivery tool for an Act-3D line: path and template both follow the manufacturer, so the
 * engine cannot reach `no_template` (see 'hand on reasons, no_template ...').
 */
it('rule1 payment delivery checks before the first dispatch', function () use ($at, $triple, $recorded, $state, $code, $fourLines, $fourItems) {
	Fixtures::product('Act-3D', 'LUM-1', null);
	$order = Fixtures::order(lines: [['u-lum', 'LUM-1', null, 1]]);
	Fixtures::boughtAhead($order);
	$state('u-lum')->update(['issued_at' => AppTime::of($at(1)), 'licence_end' => '2027-11-17']);    // the reference's rule 3 records it
	Fixtures::paid($order);
	$before = $recorded();
	expect($code(fn () => (new ToolDispatcher)->dispatch(Session::start($at(2), 'rule:1'), 'send_delivery_mail',
		['order_number' => '091001', 'item_uuid' => 'u-lum'])))->toBe('no_template')
		->and($recorded())->toBe($before);

	Fixtures::fresh();
	$order = Fixtures::order();
	Fixtures::boughtAhead($order);
	$engine = Fixtures::engine();
	$engine->onMail(Fixtures::stored(Fixtures::status('s1')), $at(1));
	Fixtures::noDeliveryAddress($order);
	$before = $recorded();
	Fixtures::paid($order);
	$r = $engine->onPaid('91001', 'pay:91001', $at(2));
	expect($triple($r))->toBe([1, 'hand_on', 'no_delivery_address'])->and($recorded())->toBe($before);

	Fixtures::fresh();
	$order = Fixtures::order(lines: $fourLines());
	Fixtures::boughtAhead($order);
	$engine = Fixtures::engine();
	expect($engine->onMail(Fixtures::stored(Fixtures::status('s1', items: $fourItems)), $at(1))->kind)->toBe('act');
	$before = $recorded();
	Fixtures::paid($order);
	$r = $engine->onPaid('91001', 'pay:91001', $at(2));
	expect($triple($r))->toBe([1, 'hand_on', 'limit_mails'])->and($recorded())->toBe($before);
});

it('rule1 payment licence data missing hands on', function () use ($at, $triple, $recorded, $status, $state, $dispatched) {
	// R98: every line rule 1 would deliver needs licence data (R79), checked before the first
	// dispatch; a line issued without it (e.g. by hand) stops the whole delivery.
	$order = Fixtures::order(lines: [Fixtures::MXO, Fixtures::CHAOS]);
	Fixtures::boughtAhead($order);
	$engine = Fixtures::engine();
	expect($engine->onMail(Fixtures::stored(Fixtures::status('s1', items: [Fixtures::MXO_STATUS])), $at(1))->detail)->toBe('waiting for payment');
	$state('u-chaos')->update(['issued_at' => AppTime::of($at(1, 12))]);    // issued, no licence_id and no licence_end
	$before = $recorded();
	Fixtures::paid($order);
	$r = $engine->onPaid('91001', 'pay:91001', $at(2));

	expect($triple($r))->toBe([1, 'hand_on', 'licence_not_recorded'])->and($r->detail)->toBe('u-chaos')
		->and(Routing::route($r->rule, $r->reason))->toBe('person')
		->and($recorded())->toBe($before)
		->and([$status('u-mxo'), $status('u-chaos')])->toBe(['issued', 'issued'])
		->and($dispatched('u-mxo'))->toBeNull()->and($dispatched('u-chaos'))->toBeNull();
});

it('rule1 payment frozen issued lines no delivery', function () use ($at, $triple, $recorded, $kinds, $status, $dispatched) {
	// Review Focus 2: the order was cancelled after its licence was issued; the payment delivers nothing.
	$order = Fixtures::order();
	Fixtures::boughtAhead($order);
	$engine = Fixtures::engine();
	expect($engine->onMail(Fixtures::stored(Fixtures::status('s1')), $at(1))->kind)->toBe('act');
	$order->update(['cancelled_at' => AppTime::of($at(1, 12))]);
	$before = $recorded();
	Fixtures::paid($order);
	$r = $engine->onPaid('91001', 'pay:91001', $at(2));

	expect($triple($r))->toBe([1, 'hand_on', 'frozen'])->and($r->followUp)->toBeNull()
		->and($recorded())->toBe($before)->and($kinds())->not->toContain('delivery')
		->and($status('u-mxo'))->toBe('issued')->and($dispatched('u-mxo'))->toBeNull();
});

it('rule1 payment lines ordered not issued is done', function () use ($at, $triple, $recorded, $view, $status) {
	$order = Fixtures::order();
	Fixtures::boughtAhead($order);
	$engine = Fixtures::engine();
	Fixtures::paid($order);
	$r = $engine->onPaid('91001', 'pay:91001', $at(1));
	expect($triple($r))->toBe([1, 'done', null])->and($recorded())->toBe([])
		->and($view()->payment())->toBe('paid')->and($status('u-mxo'))->toBe('ordered');

	// issued and already delivered by a person: nothing left to deliver either
	Fixtures::fresh();
	$order = Fixtures::order();
	Fixtures::boughtAhead($order);
	$engine = Fixtures::engine();
	$engine->onMail(Fixtures::stored(Fixtures::status('s1')), $at(1));
	$view()->line('u-mxo')->item()->update(['dispatched_at' => AppTime::of($at(1, 12))]);    // the person's "Versendet" tick
	$before = $recorded();
	Fixtures::paid($order);

	expect($triple($engine->onPaid('91001', 'pay:91001', $at(2))))->toBe([1, 'done', null])->and($recorded())->toBe($before);
});

it('rule1 other supply path follow up once', function () use ($at, $triple, $kinds, $ruleTexts) {
	Fixtures::product('McNeel', 'RH-8', null);         // elis
	Fixtures::product('formZ', 'FZ-1', null);          // direct
	Fixtures::product('Epic Games', 'EP-1', null);     // epic
	Fixtures::paid(Fixtures::order(lines: [Fixtures::MXO, ['u-rh', 'RH-8', null, 1]]));
	$engine = Fixtures::engine();
	$r = $engine->onPaid('91001', 'pay:91001', $at(0));
	expect($triple($r))->toBe([1, 'act', null])->and($r->followUp)->toBe('other_supply_path')
		->and($r->itemUuids)->toBe(['u-mxo'])->and($kinds())->toBe(['supplier'])
		->and($ruleTexts())->toBe(['act: (follow-up other_supply_path, to person)']);
	$r = $engine->onPaid('91001', 'pay:91001-2', $at(1));
	expect($triple($r))->toBe([1, 'done', null])->and($r->followUp)->toBeNull();

	// only an eLIS line: nothing for ComLine, the line still goes to a person
	Fixtures::fresh();
	Fixtures::paid(Fixtures::order('91002', [['u-rh', 'RH-8', null, 1]]));
	$engine = Fixtures::engine();
	$r = $engine->onPaid('91002', 'pay:91002', $at(0));
	expect([$r->rule, $r->kind, $r->reason, $r->followUp])->toBe([1, 'skip', 'no_comline_lines', 'other_supply_path'])
		->and($engine->onPaid('91002', 'pay:91002-2', $at(1))->followUp)->toBeNull();

	// computed before the checks: a hand-on carries it too
	Fixtures::fresh();
	$order = Fixtures::order('91003', [Fixtures::MXO, ['u-rh', 'FZ-1', null, 1]]);
	Fixtures::noDeliveryAddress($order);
	Fixtures::paid($order);
	$engine = Fixtures::engine();
	$r = $engine->onPaid('91003', 'pay:91003', $at(0));
	expect($triple($r))->toBe([1, 'hand_on', 'no_delivery_address'])->and($r->followUp)->toBe('other_supply_path');

	// a free line (no supply path) is no other supply path; a frozen order gets no follow-up
	Fixtures::fresh();
	Fixtures::paid(Fixtures::order('91004', [Fixtures::MXO, ['u-rh', null, null, 1]]));
	$engine = Fixtures::engine();
	expect($engine->onPaid('91004', 'pay:91004', $at(0))->followUp)->toBeNull();
	Fixtures::fresh();
	Fixtures::order('91005', [Fixtures::MXO, ['u-rh', 'EP-1', null, 1]], 'cancelled');
	$engine = Fixtures::engine();
	$r = $engine->onPaid('91005', 'pay:91005', $at(0));
	expect($triple($r))->toBe([1, 'hand_on', 'frozen'])->and($r->followUp)->toBeNull();
});

it('refusal inside act hands on with progress', function () use ($at, $triple) {
	// A refusal the engine could not foresee: hand on with the operation's code and say how far it
	// got. The reference monkeypatches dispatch after ordered(); here a second engine (engines hold no
	// state) runs over a ToolDispatcher double.
	Fixtures::ordered(Fixtures::engine(), Fixtures::order());
	$flaky = new class extends ToolDispatcher
	{
		/** @var list<string> */
		public array $calls = [];

		public function dispatch(Session $s, string $name, array $args): array
		{
			$this->calls[] = $name;
			if (count($this->calls) === 2) {
				throw new RuleViolation('limit_mails', 'at most 3 mails per session');
			}

			return parent::dispatch($s, $name, $args);
		}
	};
	$out = Fixtures::engine(tools: $flaky)->onMail(Fixtures::stored(Fixtures::status('s1')), $at(1));

	expect($triple($out))->toBe([3, 'hand_on', 'limit_mails'])->and($out->detail)->toContain('1 of 3')
		->and($flaky->calls)->toBe(['record_supplier_update', 'send_delivery_mail']);
});

// --- routing ------------------------------------------------------------------

it('routing', function () use ($at, $triple, $recorded) {
	// The engine part of test_routing (Routing::route itself is RoutingTest, Task 2). The personal
	// ComLine sender is a role address here.
	Fixtures::order();
	$engine = Fixtures::engine();
	$personal = Fixtures::mk('p1', 'AW: Bestellung 91001', 'Guten Tag, die Lizenz ist unterwegs.', 'verkauf@comline-shop.de');
	$r = $engine->onMail(Fixtures::stored($personal), $at(1));
	expect($triple($r))->toBe([null, 'ai', 'human_mail'])->and($recorded())->toBe([]);
	$other = Fixtures::mk('x1', 'Frage', 'Hallo', 'kunde@example.test');
	expect($triple($engine->onMail(Fixtures::stored($other), $at(1))))->toBe([null, 'ai', 'human_mail'])
		->and(SwopsMail::whereIn('gmail_id', ['p1', 'x1'])->count())->toBe(2);

	$r = $engine->onMail(Fixtures::stored(Fixtures::mk('n1', 'Neue Angebote', 'Hallo', ComLineMail::NEWSLETTER)), $at(1));
	expect($triple($r))->toBe([5, 'act', null])
		->and(SwopsAction::orderByDesc('id')->first()->data)->toEqual(['tool' => 'label_mail', 'kind' => 'label',
			'message_id' => 'n1', 'label' => 'Agent/Ignoriert']);

	$r = $engine->onMail(Fixtures::stored(Fixtures::mk('i1', ComLineBodies::INVOICE_SUBJECT, ComLineBodies::INVOICE_BODY, ComLineMail::INVOICES)), $at(1));
	expect($triple($r))->toBe([4, 'act', null])->and($r->orderNumber)->toBe('091001')
		->and(SwopsAction::orderByDesc('id')->first()->data)->toEqual(['tool' => 'upload_supplier_invoice', 'kind' => 'invoice_upload',
			'message_id' => 'i1', 'invoice_no' => '38000001', 'order_number' => '091001']);
});

// --- renewals -----------------------------------------------------------------

it('renewal end date', function () use ($at, $triple, $status, $state) {
	// R77: a renewal line carries the end of the licence it renews in renews_end.
	$order = Fixtures::order();
	$state('u-mxo')->update(['renews_end' => '2026-03-18']);
	$engine = Fixtures::engine();
	Fixtures::paid($order);

	expect($triple($engine->onPaid('91001', 'pay:91001', $at(0))))->toBe([1, 'act', null])
		->and($triple($engine->onMail(Fixtures::stored(Fixtures::confirmation('c1')), $at(1))))->toBe([2, 'act', null])
		->and($triple($engine->onMail(Fixtures::stored(Fixtures::status('s1')), $at(2))))->toBe([3, 'act', null])
		->and($status('u-mxo'))->toBe('delivered')
		->and([$state('u-mxo')->licence_end->toDateString(), $state('u-mxo')->licence_end_estimated])->toBe(['2027-03-18', false])
		->and($state('u-mxo')->renews_end->toDateString())->toBe('2026-03-18');
});

it('renewal flag per article', function () use ($at, $state) {
	// R74: the flag comes from the mail item with the same article key, not from other items.
	Fixtures::order();
	$line = (new Orders)->find('91001')->line('u-mxo');    // article MXO-Y
	$line->state()->update(['renews_end' => '2026-03-18', 'licence_end' => '2025-01-01']);    // licence_end is not the previous end (R77)
	$renewal = new MailItem(1, 'ZS-653192', 'Maxon One Renewal (NFL) (1Y)', 'R-MXO-Y', true);
	$chaos = new MailItem(2, 'ZS-670008', 'Chaos V-Ray Premium Annual', 'CS00PRANSCL001', false);
	$end = function (array $items) use ($line): array {
		[$date, $estimated] = Engine::lineLicenceEnd($line, $items, CarbonImmutable::create(2026, 3, 17));

		return [$date->toDateString(), $estimated];
	};
	expect($end([$chaos, $renewal]))->toBe(['2027-03-18', false])->and($end([$chaos]))->toBe(['2027-03-17', false]);

	// through the engine: one Lieferstatus with a renewal line without renews_end and a new licence line
	Fixtures::fresh();
	$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order(lines: [Fixtures::MXO, Fixtures::CHAOS]));
	expect($engine->onMail(Fixtures::stored(Fixtures::status('s1', items: [Fixtures::MXO_STATUS, Fixtures::CHAOS_STATUS])), $at(1))->kind)->toBe('act')
		->and([$state('u-mxo')->licence_end->toDateString(), $state('u-mxo')->licence_end_estimated])->toBe(['2027-11-17', true])
		->and([$state('u-chaos')->licence_end->toDateString(), $state('u-chaos')->licence_end_estimated])->toBe(['2027-11-17', false]);
});

it('licence data without issued_at is ordered and delivered', function () use ($at, $triple, $kinds, $status, $state) {
	// R77: licence_end or licence_id alone does not make a line issued.
	$order = Fixtures::order();
	$state('u-mxo')->update(['licence_end' => '2026-12-31', 'licence_id' => 'LIC-OLD']);
	$engine = Fixtures::engine();
	expect($status('u-mxo'))->toBe('open');
	Fixtures::paid($order);
	expect($triple($engine->onPaid('91001', 'pay:91001', $at(0))))->toBe([1, 'act', null])
		->and($status('u-mxo'))->toBe('ordered')
		->and($triple($engine->onMail(Fixtures::stored(Fixtures::confirmation('c1')), $at(1))))->toBe([2, 'act', null])
		->and($triple($engine->onMail(Fixtures::stored(Fixtures::status('s1')), $at(2))))->toBe([3, 'act', null])
		->and($status('u-mxo'))->toBe('delivered')->and(array_count_values($kinds())['delivery'])->toBe(1)
		->and($state('u-mxo')->licence_end->toDateString())->toBe('2027-11-18');
});

// --- Laravel build: six-digit numbers, the managed scope, outcome rows ---------------

it('binds a five-digit ComLine reference to the six-digit app order', function () use ($at, $triple, $status) {
	$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());
	$r = $engine->onMail(Fixtures::stored(Fixtures::confirmation('c1')), $at(1));    // reference "91001 / Muster AG"
	expect($triple($r))->toBe([2, 'act', null])->and($r->orderNumber)->toBe('091001')->and($status('u-mxo'))->toBe('confirmed');

	// "13101 / Muster AG" binds to app order 013101; a neighbouring 130101 does not
	Fixtures::ordered($engine, Fixtures::order('13101', [['u-13101', 'MXO-1', 'MXO-Y', 1]]));
	$r = $engine->onMail(Fixtures::stored(Fixtures::confirmation('c2', shop: '130101', orderNo: '57000003')), $at(1, 10));
	expect($triple($r))->toBe([2, 'hand_on', 'order_not_found'])->and($r->orderNumber)->toBe('130101')
		->and($status('u-13101', '13101'))->toBe('ordered');
	$r = $engine->onMail(Fixtures::stored(Fixtures::confirmation('c3', shop: '13101', orderNo: '57000002')), $at(1, 11));
	expect($triple($r))->toBe([2, 'act', null])->and($r->orderNumber)->toBe('013101')->and($status('u-13101', '013101'))->toBe('confirmed');
});

it('ignores mails dated after the event', function () use ($at, $triple, $kinds) {
	// The replay adds a mail to ctx.mails only once its date has come (replay.py, `arrivals <= t`). A
	// ComLine confirmation or VIAK's order mail stored ahead of processing (a bulk seed, a catch-up
	// after downtime) but dated after the payment does not block rule 1.
	$first = Fixtures::order();
	$second = Fixtures::order('91002', [['u-mxo-2', 'MXO-1', 'MXO-Y', 1]]);
	$third = Fixtures::order('91003', [['u-mxo-3', 'MXO-1', 'MXO-Y', 1]]);
	Fixtures::stored([...Fixtures::confirmation('c1'), 'date' => $at(2)->toIso8601String()]);
	Fixtures::stored(Fixtures::viakMail('v2', 'Bestellung 91002', when: $at(2)));
	Fixtures::stored(Fixtures::viakMail('v3', 'Bestellung 91003', when: $at(1)));
	$engine = Fixtures::engine();
	foreach ([$first, $second, $third] as $order) {
		Fixtures::paid($order);
	}

	expect($triple($engine->onPaid('91001', 'pay:91001', $at(1))))->toBe([1, 'act', null])
		->and($triple($engine->onPaid('91002', 'pay:91002', $at(1))))->toBe([1, 'act', null])
		->and($kinds())->toBe(['supplier', 'supplier']);
	// a mail dated at the event's moment has arrived (inclusive, as `<= t`)
	$r = $engine->onPaid('91003', 'pay:91003', $at(1));
	expect($triple($r))->toBe([1, 'hand_on', 'viak_already_ordered'])->and($r->detail)->toBe('v3');
	// a confirmation dated before the payment event blocks it as before
	Fixtures::paid(Fixtures::order('91004', [['u-mxo-4', 'MXO-1', 'MXO-Y', 1]]));
	Fixtures::stored([...Fixtures::confirmation('c4', shop: '91004'), 'date' => $at(2)->toIso8601String()]);
	$r = $engine->onPaid('91004', 'pay:91004', $at(3));
	expect($triple($r))->toBe([1, 'hand_on', 'supplier_already_has_order'])->and($r->detail)->toBe('c4');
});

it('hands on order_not_managed for an order outside the scope', function () use ($at, $triple, $uploads) {
	$order = Fixtures::order(payment: 'paid');
	$order->forceFill(['shop_order_id' => str_repeat('a', 32)])->save();    // imported from Shopware: never managed
	$engine = Fixtures::engine();
	$r = $engine->onMail(Fixtures::stored(Fixtures::status('s1')), $at(1));

	expect($triple($r))->toBe([3, 'hand_on', 'order_not_managed'])->and($r->orderNumber)->toBe('091001')
		->and(Routing::route($r->rule, $r->reason))->toBe('person')
		->and(SwopsAction::count())->toBe(0)->and(SwopsHistory::count())->toBe(0);
	// rules 1 and 2 the same; rule 4 uploads it like an unknown order, without an order link
	expect($triple($engine->onPaid('91001', 'pay:91001', $at(1, 10))))->toBe([1, 'hand_on', 'order_not_managed'])
		->and($triple($engine->onMail(Fixtures::stored(Fixtures::confirmation('c1')), $at(1, 11))))->toBe([2, 'hand_on', 'order_not_managed']);
	$r = $engine->onMail(Fixtures::stored(Fixtures::invoice('i1')), $at(2));
	expect($triple($r))->toBe([4, 'act', null])->and($r->orderNumber)->toBeNull()
		->and($uploads()[0]['order_number'])->toBeNull()->and(SwopsAction::sole()->licence_order_id)->toBeNull();
});

it('builds the engine from config', function () use ($at, $triple) {
	config(['swops.require_dkim' => false, 'swops.max_order_chf' => '400.00']);
	$order = Fixtures::order();    // CHF 450.00
	Fixtures::paid($order);
	$unsigned = Fixtures::confirmation('c1');
	unset($unsigned['dkim']);

	expect($triple(Engine::fromConfig()->onPaid('91001', 'pay:91001', $at(0))))->toBe([1, 'hand_on', 'above_limit'])
		->and($triple(Engine::fromConfig()->onMail(Fixtures::stored($unsigned), $at(1))))->toBe([2, 'hand_on', 'not_ordered']);
	config(['swops.require_dkim' => true, 'swops.max_order_chf' => null]);
	expect($triple(Engine::fromConfig()->onMail(Fixtures::stored([...$unsigned, 'id' => 'c2']), $at(1, 10))))
		->toBe([2, 'hand_on', 'sender_not_authenticated']);
});

it('logs outcome rows as the replay does', function () use ($at, $ts) {
	$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());
	$engine->onMail(Fixtures::stored(Fixtures::confirmation('c1')), $at(1));
	$engine->onMail(Fixtures::stored(Fixtures::invoice('i1')), $at(2));
	$r = $engine->onMail(Fixtures::stored(Fixtures::invoice('i2', '38000002')), $at(3));
	expect($r->followUp)->toBe('invoice_repeat');

	OutcomeLog::write($r, 'mail', $at(3), null);
	$rows = SwopsOutcome::orderBy('id')->get();
	$fields = fn (SwopsOutcome $o): array => [$o->event_type, $o->rule, $o->kind, $o->reason, $o->route, $o->order_number, $o->event_id];
	expect($rows->map($fields)->all())->toBe([
		['mail', 4, 'act', null, null, '091001', 'i2'],
		['mail', 4, 'follow_up', 'invoice_repeat', 'person', '091001', 'i2'],
	])->and([$rows[0]->detail, $rows[1]->detail])->toBe(['2 uploaded, 1 ComLine order(s)', null])
		->and($ts($rows[0]->time))->toBe($at(3)->getTimestamp())->and($rows[0]->item_uuids)->toBe([])
		->and($rows[0]->swops_event_id)->toBeNull();

	// a mail to the AI and a hand-on carry their route, an act or done none
	$human = Fixtures::mk('p1', 'AW: Bestellung 91001', 'Guten Tag, die Lizenz ist unterwegs.', 'verkauf@comline-shop.de');
	OutcomeLog::write($engine->onMail(Fixtures::stored($human), $at(4)), 'mail', $at(4), null);
	OutcomeLog::write($engine->onMail(Fixtures::stored(Fixtures::confirmation('c9', shop: '99999')), $at(4, 10)), 'mail', $at(4, 10), null);
	OutcomeLog::write($engine->onPerson('person_delivered', '091001', null, 'person_delivered:091001', $at(5)), 'person_delivered', $at(5), null);
	expect(SwopsOutcome::orderBy('id')->get()->slice(2)->map($fields)->values()->all())->toBe([
		['mail', null, 'ai', 'human_mail', 'ai', null, 'p1'],
		['mail', 2, 'hand_on', 'order_not_found', 'ai', '099999', 'c9'],
		['person_delivered', null, 'act', null, null, '091001', 'person_delivered:091001'],
	]);
});

// --- person events (flow/replay.py `_person`) --------------------------------------

it('records a person order and delivery as the replay does', function () use ($at, $status, $state, $ts, $history) {
	Fixtures::order(lines: [Fixtures::MXO, Fixtures::CHAOS], payment: 'paid');
	$engine = Fixtures::engine();

	$r = $engine->onPerson('person_ordered', '91001', null, 'person_ordered:91001', $at(1));
	expect([$r->eventId, $r->rule, $r->kind, $r->reason, $r->orderNumber, $r->itemUuids])
		->toBe(['person_ordered:91001', null, 'act', null, '091001', ['u-mxo', 'u-chaos']])
		->and([$status('u-mxo'), $status('u-chaos')])->toBe(['ordered', 'ordered'])
		->and($ts($state('u-mxo')->supplier_ordered_at))->toBe($at(1)->getTimestamp());
	$r = $engine->onPerson('person_ordered', '91001', null, 'person_ordered:91001-2', $at(2));
	expect([$r->kind, $r->itemUuids])->toBe(['done', ['u-mxo', 'u-chaos']])
		->and($ts($state('u-mxo')->supplier_ordered_at))->toBe($at(1)->getTimestamp());

	// the replay (no item): every ComLine line not yet delivered; the app's own table stays untouched
	(new Orders)->find('91001')->line('u-chaos')->item()->update(['dispatched_at' => AppTime::of($at(2, 8))]);
	$r = $engine->onPerson('person_delivered', '91001', null, 'person_delivered:91001', $at(3));
	expect([$r->kind, $r->itemUuids])->toBe(['act', ['u-mxo']])
		->and($ts($state('u-mxo')->delivered_at))->toBe($at(3)->getTimestamp())
		->and($ts($state('u-mxo')->issued_at))->toBe($at(3)->getTimestamp())
		->and(LicenceOrderItem::where('uuid', 'u-mxo')->value('dispatched_at'))->toBeNull()
		->and($state('u-chaos')->delivered_at)->toBeNull();

	// live: the "Versendet" tick of one line is the event itself, so the app's dispatched_at is no prior delivery
	$r = $engine->onPerson('person_delivered', '91001', 'u-chaos', 'person_delivered:091001:u-chaos', $at(4));
	expect([$r->kind, $r->itemUuids])->toBe(['act', ['u-chaos']])
		->and($ts($state('u-chaos')->delivered_at))->toBe($at(4)->getTimestamp())
		->and($ts($state('u-chaos')->issued_at))->toBe($at(4)->getTimestamp());
	$r = $engine->onPerson('person_delivered', '91001', 'u-chaos', 'person_delivered:091001:u-chaos-2', $at(5));
	expect([$r->kind, $r->itemUuids])->toBe(['done', ['u-chaos']]);

	$person = array_values(array_filter($history(), fn (SwopsHistory $e) => $e->actor === 'person'));
	expect(array_map(fn (SwopsHistory $e) => [$e->kind, $e->text], $person))->toBe([
		['person_ordered', 'act: 2 of 2 lines'],
		['person_ordered', 'done: 0 of 2 lines'],
		['person_delivered', 'act: 1 of 2 lines'],
		['person_delivered', 'act: 1 of 1 lines'],
		['person_delivered', 'done: 0 of 1 lines'],
	])->and($ts($person[0]->occurred_at))->toBe($at(1)->getTimestamp());
});

it('reopens a line whose Versendet tick is taken off, keeping a licence ComLine reported', function () use ($at, $state, $ts, $status) {
	Fixtures::order(lines: [Fixtures::MXO, Fixtures::CHAOS]);
	$engine = Fixtures::engine();
	$state('u-chaos')->update(['issued_at' => AppTime::of($at(1))]);    // ComLine's Lieferstatus
	$engine->onPerson('person_delivered', '91001', 'u-chaos', 'd:chaos', $at(3));
	$engine->onPerson('person_delivered', '91001', 'u-mxo', 'd:mxo', $at(3));

	$r = $engine->onPerson('person_undelivered', '91001', 'u-chaos', 'u:chaos', $at(4));
	$engine->onPerson('person_undelivered', '91001', 'u-mxo', 'u:mxo', $at(4));

	expect([$r->kind, $r->itemUuids])->toBe(['act', ['u-chaos']])
		->and($state('u-chaos')->delivered_at)->toBeNull()
		->and($ts($state('u-chaos')->issued_at))->toBe($at(1)->getTimestamp())    // ComLine's report stays
		->and($state('u-mxo')->delivered_at)->toBeNull()
		->and($state('u-mxo')->issued_at)->toBeNull()                               // only the tick had set it
		->and([$status('u-chaos'), $status('u-mxo')])->toBe(['issued', 'open'])
		->and($engine->onPerson('person_undelivered', '91001', 'u-mxo', 'u:mxo-2', $at(5))->kind)->toBe('done');
});
