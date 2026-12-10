<?php

declare(strict_types=1);

use App\Models\LicenceOrderItem;
use App\Swops\Domain\Deadlines;
use App\Swops\Domain\Routing;
use App\Swops\Engine\Engine;
use App\Swops\Engine\Outcome;
use App\Swops\Models\SwopsAction;
use App\Swops\Models\SwopsAlert;
use App\Swops\Models\SwopsLine;
use App\Swops\Orders\LineStatus;
use App\Swops\Orders\Orders;
use App\Swops\Orders\OrderView;
use App\Swops\Support\AppTime;
use App\Swops\Tools\Session;
use App\Swops\Tools\ToolDispatcher;
use Carbon\CarbonImmutable;
use Tests\Feature\Swops\Support\Fixtures;

// Port of flow/tests/test_engine.py from test_daily_check through
// test_issued_deadline_only_for_paid_orders (14 tests), plus 'remembers alerts across runs'. How the
// reference maps (see also EngineRulesTest.php):
// - `ctx.standin.recorded` is the swops_actions rows in id order (their `data`); `refers(ctx)` the
//   rows whose tool is refer_to_person.
// - A second `setup()` inside one test is `Fixtures::fresh()`.
// - The order number in outcomes and German texts is the app's six digits (091001 for 91001).
// - Phase 1 has no ask_supplier_status tool. `ask()` inserts the swops_actions row the reference's
//   tool records: kind supplier_query with the order and item ids, `data` keys as the Python entry
//   (tool, kind, order_number, item_uuid, status, at), the run's mode, created_at at the query moment.
//   It refuses as the tool would for a line not waiting for ComLine.
// - Datetimes in `detail` read back from the database are written in the timezone of `now` (UTC here,
//   as in the reference).

$at = Fixtures::at(...);
$triple = fn (Outcome $o): array => [$o->rule, $o->kind, $o->reason];
$rows = fn (array $outs): array => array_map(fn (Outcome $o) => [$o->rule, $o->kind, $o->reason, $o->orderNumber, $o->itemUuids], $outs);
$reasons = fn (array $outs): array => array_map(fn (Outcome $o) => $o->reason, $outs);
// `[x.reason for d in days for x in eng.daily_check(at(d, hour))]`
$reasonsOn = fn (Engine $engine, array $days, int $hour = 8): array => array_merge([], ...array_map(
	fn (int $d) => array_map(fn (Outcome $o) => $o->reason, $engine->dailyCheck($at($d, $hour))), $days));
$recorded = fn (): array => SwopsAction::orderBy('id')->get()->map(fn (SwopsAction $a) => $a->data)->all();
$refers = fn (): array => array_values(array_filter($recorded(), fn (array $e) => $e['tool'] === 'refer_to_person'));
$view = fn (string $n = '91001'): OrderView => (new Orders)->find($n);
$status = function (string $uuid, string $n = '91001'): string {
	$view = (new Orders)->find($n);

	return LineStatus::of($view, $view->line($uuid));
};
$state = fn (string $uuid): SwopsLine => SwopsLine::firstOrCreate(['licence_order_item_id' => LicenceOrderItem::where('uuid', $uuid)->value('id')]);
$ruleTexts = fn (string $n = '91001'): array => (new Orders)->find($n)->history()->where('kind', 'rule')->pluck('text')->values()->all();
$ens = ['u-ens', 'ENS-1', 'ENS-1Y', 1];

// `waiting()`: a paid order whose MXO line VIAK ordered from ComLine at `since` (Monday 10:00).
$waiting = function (?CarbonImmutable $since = null) use ($at, $state): Engine {
	Fixtures::order(payment: 'paid');
	$state('u-mxo')->update(['supplier_ordered_at' => AppTime::of($since ?? $at(0, 10))]);

	return Fixtures::engine();
};

// `ask()`: the status query for the line (by the AI or a person), as its own session at `when`.
$ask = function (CarbonImmutable $when, string $uuid = 'u-mxo', string $n = '91001'): array {
	$order = (new Orders)->find($n);
	$line = $order->line($uuid);
	$status = LineStatus::of($order, $line);
	expect($order->frozen())->toBeFalse()->and($status)->toBeIn(['ordered', 'confirmed']);    // the tool's frozen and not_waiting
	expect(SwopsAction::where('kind', 'supplier_query')->where('licence_order_item_id', $line->item()->id)
		->get()->filter(fn (SwopsAction $a) => $a->data['status'] === $status))->toBeEmpty();      // the tool's already_asked
	$moment = AppTime::of($when);
	SwopsAction::create([
		'kind' => 'supplier_query',
		'licence_order_id' => $order->order()->id,
		'licence_order_item_id' => $line->item()->id,
		'to' => ['wiesbaden@comline-shop.de'],
		'subject' => "Nachfrage zu Bestellung {$order->number()}",
		'data' => ['tool' => 'ask_supplier_status', 'kind' => 'supplier_query', 'order_number' => $order->number(),
			'item_uuid' => $uuid, 'status' => $status, 'at' => $when->toIso8601String()],
		'mode' => config('swops.mode'),
		'created_at' => $moment,
		'updated_at' => $moment,
	]);

	return ['status' => 'sent'];
};

// `hand_over()`: the AI hands the order over to a person, as its own session at `when`.
$handOver = fn (CarbonImmutable $when, string $n = '91001'): array => (new ToolDispatcher)->dispatch(Session::start($when, 'ai'),
	'refer_to_person', ['reason' => 'unklar', 'order_number' => $n, 'summary' => 's', 'suggested_next_step' => 'n']);

$summary = "Position MXO-1 Jahresmietlizenz von Bestellung 091001 steht seit 16.11.2026 auf 'ordered'.";
$next = 'Bei ComLine bzw. im Shop nachfragen und den Status nachfuehren.';
$noAnswerNext = 'Seit der Nachfrage bei ComLine vom 20.11.2026 keine Antwort und keine Statusaenderung. '
	.'Bei ComLine direkt nachfragen und den Status nachfuehren.';
$aiNoActionNext = 'Auf die Fristmeldung an die KI vom 19.11.2026 folgte weder eine Nachfrage bei ComLine '
	.'noch eine Uebergabe. Bei ComLine bzw. im Shop nachfragen und den Status nachfuehren.';

beforeEach(function () {
	Fixtures::manage();
});

// --- daily deadline check -------------------------------------------------------

it('daily check', function () use ($at, $rows, $reasons, $recorded, $state) {
	Fixtures::order(payment: 'paid');
	$state('u-mxo')->update(['supplier_ordered_at' => AppTime::of($at(0))]);    // Monday 09:00
	$engine = Fixtures::engine();
	expect($engine->dailyCheck($at(2, 8, 59)))->toBe([]);
	$out = $engine->dailyCheck($at(2, 9, 1));    // Wednesday
	expect($rows($out))->toBe([[0, 'hand_on', 'deadline_ordered', '091001', ['u-mxo']]])
		->and($recorded())->toBe([])    // to the AI first (spec 1b c): no refer_to_person
		->and($engine->dailyCheck($at(3, 9)))->toBe([]);    // once only

	// a Friday start counts the weekend out
	Fixtures::fresh();
	Fixtures::order(payment: 'paid');
	$state('u-mxo')->update(['supplier_ordered_at' => AppTime::of($at(4))]);    // Friday 09:00
	$engine = Fixtures::engine();
	expect($engine->dailyCheck($at(7, 9, 1)))->toBe([])    // Monday
		->and($engine->dailyCheck($at(8, 8, 59)))->toBe([])    // Tuesday
		->and($reasons($engine->dailyCheck($at(8, 9, 1))))->toBe(['deadline_ordered']);
});

it('daily check skips frozen and unknown since', function () use ($at, $recorded, $view, $state) {
	Fixtures::order(payment: 'paid');
	Fixtures::order('91002', [['u-mxo-2', 'MXO-1', 'MXO-Y', 1]], 'paid');    // the reference's second u-mxo; app uuids are unique
	$state('u-mxo')->update(['supplier_ordered_at' => AppTime::of($at(0))]);
	$view()->state()->update(['frozen' => true]);
	$state('u-mxo-2')->update(['supplier_order_no' => '57000009']);    // confirmed, without a timestamp

	expect(Fixtures::engine()->dailyCheck($at(14)))->toBe([])->and($recorded())->toBe([]);
});

// --- deadlines: to the AI first, then a person (spec 1b c) ----------------------------

it('deadline ordered goes to ai without refer', function () use ($at, $rows, $reasons, $recorded, $state, $ruleTexts, $waiting) {
	$engine = $waiting();
	expect($engine->dailyCheck($at(2, 8)))->toBe([]);    // Wednesday 08:00: due at 10:00
	$out = $engine->dailyCheck($at(3, 8));    // Thursday 08:00
	expect($rows($out))->toBe([[0, 'hand_on', 'deadline_ordered', '091001', ['u-mxo']]])
		->and(Routing::route(0, 'deadline_ordered'))->toBe('ai')
		->and($recorded())->toBe([])
		->and($ruleTexts())->toBe(['hand_on: deadline_ordered (to AI)']);

	// confirmed for more than 7 days: to the AI the same way
	Fixtures::fresh();
	$engine = $waiting();
	$state('u-mxo')->update(['confirmed_at' => AppTime::of($at(1))]);
	expect($reasons($engine->dailyCheck($at(8, 10))))->toBe(['deadline_confirmed'])->and($recorded())->toBe([]);
});

it('supplier no answer after two working days', function () use ($at, $rows, $reasons, $refers, $waiting, $ask, $summary, $noAnswerNext) {
	// R101: the second stage counts from the status query (Friday 10:00, the day after the alert):
	// still 'ordered' 2 working days later (Tuesday 10:00, strictly after) -> a person, once.
	expect(Deadlines::NO_ANSWER)->toBe(['workdays', 2]);
	$engine = $waiting();
	expect($reasons($engine->dailyCheck($at(3, 8))))->toBe(['deadline_ordered'])    // Thursday
		->and($engine->dailyCheck($at(4, 8)))->toBe([])
		->and($ask($at(4, 10)))->toBe(['status' => 'sent']);    // Friday
	foreach ([5, 6, 7, 8] as $day) {    // to Tuesday 08:00, where an alert anchor would have fired
		expect($engine->dailyCheck($at($day, 8)))->toBe([]);
	}
	$out = $engine->dailyCheck($at(9, 8));    // Wednesday
	expect($rows($out))->toBe([[0, 'hand_on', 'supplier_no_answer', '091001', ['u-mxo']]])
		->and($out[0]->detail)->toBe('since '.$at(0, 10)->toIso8601String().', query '.$at(4, 10)->toIso8601String())
		->and(Routing::route(0, 'supplier_no_answer'))->toBe('person')
		->and($refers())->toEqual([[
			'tool' => 'refer_to_person', 'kind' => 'handover', 'reason' => 'supplier_no_answer',
			'summary' => $summary, 'suggested_next_step' => $noAnswerNext, 'order_number' => '091001']]);
	foreach ([10, 13, 14] as $day) {    // later checks add nothing
		expect($engine->dailyCheck($at($day, 8)))->toBe([]);
	}
	expect($refers())->toHaveCount(1);
});

it('no query no second stage', function () use ($at, $reasons, $refers, $waiting, $handOver) {
	// R101: no status query after the alert, because the AI handed over -> no supplier_no_answer and,
	// with the hand-over, no ai_no_action either (R113), however long the line waits.
	$engine = $waiting();
	expect($reasons($engine->dailyCheck($at(3, 8))))->toBe(['deadline_ordered'])
		->and($handOver($at(3, 8)))->toBe(['status' => 'recorded']);    // in the alert's own session
	foreach ([4, 8, 9, 14] as $day) {
		expect($engine->dailyCheck($at($day, 8)))->toBe([]);
	}
	expect(array_column($refers(), 'reason'))->toBe(['unklar']);
});

it('ai no action safety net', function () use ($at, $rows, $reasons, $refers, $ruleTexts, $waiting, $summary, $aiNoActionNext) {
	// R113: an AI deadline alert (Thursday 08:00) that saw neither a status query nor a hand-over goes
	// to a person once, 2 working days later (strictly after Monday 08:00), while the line still waits.
	$engine = $waiting();
	expect($reasons($engine->dailyCheck($at(3, 8))))->toBe(['deadline_ordered']);
	foreach ([4, 7] as $day) {    // Friday, Monday 08:00 (not strictly after)
		expect($engine->dailyCheck($at($day, 8)))->toBe([]);
	}
	$out = $engine->dailyCheck($at(8, 8));    // Tuesday
	expect($rows($out))->toBe([[0, 'hand_on', 'ai_no_action', '091001', ['u-mxo']]])
		->and($out[0]->detail)->toBe('since '.$at(0, 10)->toIso8601String().', alert '.$at(3, 8)->toIso8601String())
		->and(Routing::route(0, 'ai_no_action'))->toBe('person')
		->and($refers())->toEqual([['tool' => 'refer_to_person', 'kind' => 'handover', 'reason' => 'ai_no_action',
			'summary' => $summary, 'suggested_next_step' => $aiNoActionNext, 'order_number' => '091001']])
		->and($ruleTexts())->toBe(['hand_on: deadline_ordered (to AI)', 'hand_on: ai_no_action (to person)']);
	foreach ([9, 10, 14] as $day) {    // once only
		expect($engine->dailyCheck($at($day, 8)))->toBe([]);
	}
	expect($refers())->toHaveCount(1);
});

it('ai no action not after a query a hand over or a move', function () use ($at, $reasons, $reasonsOn, $refers, $view, $state, $waiting, $ask, $handOver) {
	// the AI asked ComLine: the second stage is supplier_no_answer, never ai_no_action
	$engine = $waiting();
	$engine->dailyCheck($at(3, 8));
	$ask($at(3, 9));
	expect($reasonsOn($engine, [4, 7, 8, 9]))->toBe(['supplier_no_answer']);

	// a hand-over before the alert does not count; one after it does
	Fixtures::fresh();
	$engine = $waiting();
	$handOver($at(2, 9));
	$engine->dailyCheck($at(3, 8));
	expect($reasons($engine->dailyCheck($at(8, 8))))->toBe(['ai_no_action']);

	// the line moved on (ComLine confirmed): nothing for the old status
	Fixtures::fresh();
	$engine = $waiting();
	$engine->dailyCheck($at(3, 8));
	$state('u-mxo')->update(['confirmed_at' => AppTime::of($at(4, 9))]);
	expect($reasonsOn($engine, [7, 8, 9]))->toBe([]);

	// a frozen order is a person's case already
	Fixtures::fresh();
	$engine = $waiting();
	$engine->dailyCheck($at(3, 8));
	$view()->state()->update(['frozen' => true]);
	expect($engine->dailyCheck($at(8, 8)))->toBe([])->and($refers())->toBe([]);

	// a person's alert (deadline_paid) has its own refer and no safety net
	Fixtures::fresh();
	Fixtures::order(payment: 'paid');
	$view()->state()->update(['paid_at' => AppTime::of($at(0))]);
	$engine = Fixtures::engine();
	expect($reasons($engine->dailyCheck($at(2, 8))))->toBe(['deadline_paid'])
		->and($reasonsOn($engine, [5, 8, 14]))->toBe([]);
});

it('ai no action not after a rule hand on to a person r119', function () use ($at, $triple, $reasons, $reasonsOn, $refers, $ruleTexts, $waiting) {
	// R119: a rule hand-on to a person for the order after the alert is a person case already: one
	// matter makes one person case. A rule hand-on to the AI does not count.
	$engine = $waiting();
	$engine->dailyCheck($at(3, 8));    // Thursday: the AI alert
	$m = Fixtures::status('s1');
	$m['body'] = str_replace('ESD - Electronic Software Distribution', 'Paketdienst', $m['body']);
	expect($triple($engine->onMail(Fixtures::stored($m), $at(4, 9))))->toBe([3, 'hand_on', 'not_esd'])    // to a person, line still ordered
		->and(array_slice($ruleTexts(), -1))->toBe(['hand_on: not_esd (to person)'])
		->and($reasonsOn($engine, [7, 8, 9, 14]))->toBe([])
		->and($refers())->toBe([]);

	// before the alert it does not count
	Fixtures::fresh();
	$engine = $waiting();
	expect($triple($engine->onMail(Fixtures::stored($m), $at(2, 7))))->toBe([3, 'hand_on', 'not_esd']);
	$engine->dailyCheck($at(3, 8));
	expect($reasons($engine->dailyCheck($at(8, 8))))->toBe(['ai_no_action']);

	// a hand-on to the AI after the alert does not count either
	Fixtures::fresh();
	$engine = $waiting();
	$engine->dailyCheck($at(3, 8));
	$r = $engine->onMail(Fixtures::stored(Fixtures::confirmation('c1', items: [Fixtures::CHAOS_CONF])), $at(4, 9));
	expect($triple($r))->toBe([2, 'hand_on', 'article_unknown'])->and(Routing::route($r->rule, $r->reason))->toBe('ai')
		->and($reasons($engine->dailyCheck($at(8, 8))))->toBe(['ai_no_action']);
});

it('history text names the route', function () use ($at, $ruleTexts) {
	// R113: every hand-on and follow-up in the history says where it went.
	$engine = Fixtures::ordered(Fixtures::engine(), Fixtures::order());
	$engine->onMail(Fixtures::stored(Fixtures::confirmation('c1', items: [Fixtures::CHAOS_CONF])), $at(1));    // article_unknown -> the AI
	expect($ruleTexts())->toBe(['act:', 'hand_on: article_unknown (to AI)']);

	Fixtures::fresh();
	Fixtures::order(payment: 'paid');
	$engine = Fixtures::engine();
	$engine->onMail(Fixtures::stored(Fixtures::confirmation('c1')), $at(1));    // not_ordered -> a person
	expect($ruleTexts())->toBe(['hand_on: not_ordered (to person)']);

	// the reference's RHINO line with path direct is a formZ line here
	Fixtures::fresh();
	Fixtures::product('formZ', 'FZ-1', null);
	$order = Fixtures::order('91003', [Fixtures::MXO, ['u-rh', 'FZ-1', null, 1]]);
	Fixtures::noDeliveryAddress($order);
	Fixtures::paid($order);
	$engine = Fixtures::engine();
	$engine->onPaid('91003', 'pay:91003', $at(0));
	expect($ruleTexts('91003'))->toBe(['hand_on: no_delivery_address (to person) (follow-up other_supply_path, to person)']);
});

it('status change after alert stops second stage', function () use ($at, $triple, $reasons, $refers, $waiting, $ask) {
	// Review Focus 3: ComLine confirms after the query; no supplier_no_answer for 'ordered', and the
	// old query does not count for 'confirmed'.
	$engine = $waiting();
	expect($reasons($engine->dailyCheck($at(3, 8))))->toBe(['deadline_ordered'])
		->and($ask($at(3, 9)))->toBe(['status' => 'sent'])
		->and($triple($engine->onMail(Fixtures::stored(Fixtures::confirmation('c1')), $at(4, 9))))->toBe([2, 'act', null]);    // Friday
	foreach ([7, 8, 9, 10] as $day) {
		expect($engine->dailyCheck($at($day, 8)))->toBe([]);
	}
	expect($refers())->toBe([]);
	// the new status has its own deadline (7 days), again to the AI first
	expect($reasons($engine->dailyCheck($at(11, 10))))->toBe(['deadline_confirmed']);
	foreach ([12, 13, 14] as $day) {
		expect($engine->dailyCheck($at($day, 10)))->toBe([]);
	}
	expect($refers())->toBe([]);
});

it('frozen order after query gets no second stage', function () use ($at, $reasons, $refers, $view, $waiting, $ask) {
	// Like the first stage, the second skips a frozen order: the cancellation is a person's case.
	$engine = $waiting();
	expect($reasons($engine->dailyCheck($at(3, 8))))->toBe(['deadline_ordered']);
	$ask($at(3, 9));
	$view()->order()->update(['cancelled_at' => AppTime::of($at(4))]);

	expect($engine->dailyCheck($at(8, 8)))->toBe([])->and($engine->dailyCheck($at(14, 8)))->toBe([])
		->and($refers())->toBe([]);
});

it('supplier no answer without a status time', function () use ($at, $refers, $state, $ask, $noAnswerNext) {
	// A line confirmed only through a ComLine order no. has no status time, so no first-stage alert;
	// a person's query still gets its second stage, and the summary names no date.
	Fixtures::order(payment: 'paid');
	$state('u-mxo')->update(['supplier_order_no' => '57000009']);
	$engine = Fixtures::engine();
	expect($ask($at(0, 10)))->toBe(['status' => 'sent'])    // Monday
		->and($engine->dailyCheck($at(2, 8)))->toBe([]);
	$out = $engine->dailyCheck($at(3, 8));    // Thursday
	expect(array_map(fn (Outcome $o) => [$o->reason, $o->detail], $out))->toBe([['supplier_no_answer', 'query '.$at(0, 10)->toIso8601String()]]);
	$refs = $refers();
	expect($refs)->toHaveCount(1)
		->and($refs[0]['summary'])->toBe("Position MXO-1 Jahresmietlizenz von Bestellung 091001 steht auf 'confirmed'.")
		->and($refs[0]['suggested_next_step'])->toBe(str_replace('20.11.2026', '16.11.2026', $noAnswerNext));
});

it('deadline paid still refers to person', function () use ($at, $triple, $recorded, $view, $summary, $next) {
	Fixtures::order(payment: 'paid');
	$view()->state()->update(['paid_at' => AppTime::of($at(0))]);    // Monday 09:00; nobody ordered
	$engine = Fixtures::engine();
	$out = $engine->dailyCheck($at(2, 8));    // Wednesday 08:00
	expect(array_map($triple, $out))->toBe([[0, 'hand_on', 'deadline_paid']])
		->and(Routing::route(0, 'deadline_paid'))->toBe('person')
		->and($recorded())->toEqual([[
			'tool' => 'refer_to_person', 'kind' => 'handover', 'reason' => 'deadline_paid',
			'summary' => str_replace("'ordered'", "'paid'", $summary), 'suggested_next_step' => $next,
			'order_number' => '091001']]);
	foreach ([5, 8, 14] as $day) {    // a person's alert has no second stage
		expect($engine->dailyCheck($at($day, 8)))->toBe([]);
	}
	expect($recorded())->toHaveCount(1);
});

/*
 * Spec 1b b: an unpaid issued line is followed up by RMA's dunning, not by an alert. Paid and still not
 * delivered, the issued deadline goes to a person. In the reference the ENS-1 line is made by "Enscape"
 * on the ComLine path, so rule 1 hands on no_template at the payment. Here supply path and template
 * both follow the manufacturer (ENS-1 is a Chaos product, see EngineRulesTest), so the payment cannot
 * deliver for another reason the reference test also uses: the order has no delivery address, which
 * rule 3 does not check while unpaid and rule 1 does at the payment.
 */
it('issued deadline only for paid orders', function () use ($at, $triple, $refers, $status, $ens) {
	$order = Fixtures::order(lines: [$ens]);
	Fixtures::noDeliveryAddress($order);
	Fixtures::boughtAhead($order);
	$engine = Fixtures::engine();
	$r = $engine->onMail(Fixtures::stored(Fixtures::status('s1', items: ['1/ZS-2/Enscape Annual */ENS-1Y'])), $at(1));    // Tuesday
	expect($r->detail)->toBe('waiting for payment')->and($status('u-ens'))->toBe('issued');
	foreach ([3, 4, 7] as $day) {    // past the 1-working-day deadline, unpaid
		expect($engine->dailyCheck($at($day, 8)))->toBe([]);
	}
	Fixtures::paid($order);
	expect($triple($engine->onPaid('91001', 'pay:91001', $at(7))))->toBe([1, 'hand_on', 'no_delivery_address']);
	$out = $engine->dailyCheck($at(8, 8));
	expect(array_map(fn (Outcome $x) => [$x->rule, $x->kind, $x->reason, $x->itemUuids], $out))->toBe([[0, 'hand_on', 'deadline_issued', ['u-ens']]])
		->and(Routing::route(0, 'deadline_issued'))->toBe('person')
		->and(array_map(fn (array $e) => [$e['reason'], $e['order_number']], $refers()))->toBe([['deadline_issued', '091001']]);
});

// --- Laravel build: alerts persist across engines ------------------------------------

it('remembers alerts across runs', function () use ($at, $rows, $reasons, $waiting) {
	// Python keeps `_alerted`, `_escalated` and `_no_action` in the engine; here they are swops_alerts
	// rows, so a new Engine (a new scheduler run) does not alert twice, and the alert's time still
	// anchors the safety net.
	$waiting();
	$out = Fixtures::engine()->dailyCheck($at(3, 8));
	expect($reasons($out))->toBe(['deadline_ordered'])
		->and($out[0]->eventId)->toBe('daily:'.$at(3, 8)->toIso8601String());
	$alert = SwopsAlert::sole();
	expect([$alert->licence_order_item_id, $alert->status, $alert->stage])
		->toBe([LicenceOrderItem::where('uuid', 'u-mxo')->value('id'), 'ordered', 'alert'])
		->and($alert->at->getTimestamp())->toBe($at(3, 8)->getTimestamp());

	expect(Fixtures::engine()->dailyCheck($at(4, 8)))->toBe([]);    // a new engine: no second deadline_ordered

	$out = Fixtures::engine()->dailyCheck($at(8, 8));
	expect($rows($out))->toBe([[0, 'hand_on', 'ai_no_action', '091001', ['u-mxo']]])
		->and($out[0]->detail)->toBe('since '.$at(0, 10)->toIso8601String().', alert '.$at(3, 8)->toIso8601String())
		->and(Fixtures::engine()->dailyCheck($at(9, 8)))->toBe([])
		->and(SwopsAlert::orderBy('id')->get()->map(fn (SwopsAlert $a) => [$a->status, $a->stage])->all())
		->toBe([['ordered', 'alert'], ['ordered', 'no_action']]);
});
