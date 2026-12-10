<?php

declare(strict_types=1);

use App\Models\LicenceOrderItem;
use App\Swops\Engine\Outcome;
use App\Swops\Engine\OutcomeLog;
use App\Swops\Models\SwopsAction;
use App\Swops\Models\SwopsAlert;
use App\Swops\Models\SwopsHistory;
use App\Swops\Models\SwopsOutcome;
use App\Swops\Orders\LineStatus;
use App\Swops\Orders\Orders;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Swops\Support\Fixtures;

// The shadow run follows reality: Software Ops' own actions are recorded with the moment of the
// decision but do not move a line's status; only real facts do (the payment, a person's order mail,
// ComLine's mails, the Versendet tick). Every lookup stays inside its mode. The closures are those
// at the top of EngineRulesTest.

$at = Fixtures::at(...);
$triple = fn (Outcome $o): array => [$o->rule, $o->kind, $o->reason];
$kinds = fn (): array => SwopsAction::orderBy('id')->pluck('kind')->all();
$status = function (string $uuid, string $n = '91001'): string {
	$view = (new Orders)->find($n);

	return LineStatus::of($view, $view->line($uuid));
};

beforeEach(function () {
	Fixtures::manage();
	config(['swops.mode' => 'shadow']);
	Mail::fake();
});

it('records a shadow order without moving the line', function () use ($at, $triple, $status) {
	$order = Fixtures::order();
	Fixtures::paid($order);
	expect($triple(Fixtures::engine()->onPaid('91001', 'pay:91001', $at(0))))->toBe([1, 'act', null])
		->and($status('u-mxo'))->toBe('paid');
	$supplier = SwopsAction::where('kind', 'supplier')->sole();
	expect($supplier->mode)->toBe('shadow')
		->and($supplier->occurred_at->getTimestamp())->toBe($at(0)->getTimestamp());
});

it("moves the line only with the person's order, ComLine's mails and the Versendet tick", function () use ($at, $triple, $status, $kinds) {
	$order = Fixtures::order();
	Fixtures::paid($order);
	$engine = Fixtures::engine();
	$engine->onPaid('91001', 'pay:91001', $at(0));
	$engine->onPerson('person_ordered', '091001', null, 'person_ordered:091001', $at(0, 14));
	expect($status('u-mxo'))->toBe('ordered');
	expect($triple($engine->onMail(Fixtures::stored(Fixtures::confirmation('c1')), $at(1))))->toBe([2, 'act', null])
		->and($status('u-mxo'))->toBe('confirmed');
	expect($triple($engine->onMail(Fixtures::stored(Fixtures::status('s1')), $at(2))))->toBe([3, 'act', null])
		->and($status('u-mxo'))->toBe('issued')    // the delivery mail is only recorded
		->and($kinds())->toBe(['supplier', 'update', 'update', 'delivery', 'shipped'])
		->and(LicenceOrderItem::where('uuid', 'u-mxo')->value('dispatched_at'))->toBeNull();
	Mail::assertNothingSent();
	$engine->onPerson('person_delivered', '091001', 'u-mxo', 'person_delivered:091001:u-mxo', $at(2, 15));
	expect($status('u-mxo'))->toBe('delivered');
});

it('alerts on the real timeline', function () use ($at) {
	$order = Fixtures::order();
	Fixtures::paid($order);
	$engine = Fixtures::engine();
	$engine->onPaid('91001', 'pay:91001', $at(0));    // would order; nobody orders
	expect(array_map(fn (Outcome $o) => $o->reason, $engine->dailyCheck($at(2, 9, 1))))->toBe(['deadline_paid'])
		->and(SwopsAlert::sole()->mode)->toBe('shadow');

	Fixtures::fresh();
	config(['swops.mode' => 'simulate']);    // the reference: the would-be order counts
	$order = Fixtures::order();
	Fixtures::paid($order);
	$engine = Fixtures::engine();
	$engine->onPaid('91001', 'pay:91001', $at(0));
	expect(array_map(fn (Outcome $o) => $o->reason, $engine->dailyCheck($at(2, 9, 1))))->not->toContain('deadline_paid');
});

it('keeps the modes apart', function () use ($at) {
	Fixtures::order();
	Fixtures::engine()->onMail(Fixtures::stored(Fixtures::invoice('i1')), $at(1));
	config(['swops.mode' => 'simulate']);
	Fixtures::engine()->onMail(Fixtures::stored(Fixtures::invoice('i2')), $at(2));    // the same invoice number
	expect(SwopsAction::where('kind', 'invoice_upload')->orderBy('id')->pluck('mode')->all())->toBe(['shadow', 'simulate']);
});

it('marks which history rows are real', function () use ($at) {
	$order = Fixtures::order();
	Fixtures::paid($order);
	$engine = Fixtures::engine();
	$engine->onPaid('91001', 'pay:91001', $at(0));
	$engine->onPerson('person_ordered', '091001', null, 'person_ordered:091001', $at(0, 14));
	$engine->onMail(Fixtures::stored(Fixtures::confirmation('c1')), $at(1));
	OutcomeLog::write($engine->onMail(Fixtures::stored(Fixtures::status('s9', shop: '99999')), $at(1, 10)), 'mail', $at(1, 10), null);
	$rows = (new Orders)->find('91001')->history()->map(fn (SwopsHistory $h) => [$h->kind, $h->mode])->all();
	expect($rows)->toBe([
		['send_supplier_order', 'shadow'], ['rule', 'shadow'],
		['person_ordered', null],
		['record_supplier_update', null], ['rule', 'shadow'],
	])->and(SwopsOutcome::sole()->mode)->toBe('shadow');
});
