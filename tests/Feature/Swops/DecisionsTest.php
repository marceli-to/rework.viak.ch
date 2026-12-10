<?php

declare(strict_types=1);

use App\Swops\Engine\Outcome;
use App\Swops\Engine\OutcomeLog;
use App\Swops\Models\SwopsLine;
use App\Swops\Models\SwopsOrder;
use App\Swops\Review\Decisions;
use App\Swops\Review\Entry;
use Carbon\CarbonImmutable;
use Tests\Feature\Swops\Support\Fixtures;

// The decisions per line and step, in shadow mode: Software Ops' own actions are recorded but do not
// move the line, so a would-be step can be compared with the real one.

$at = Fixtures::at(...);

beforeEach(function () {
	Fixtures::manage();
	config(['swops.mode' => 'shadow']);
});

/** Writes an outcome as the processor does, so that its `swops_outcomes` row exists. */
$write = fn (Outcome $o, string $type, DateTimeImmutable $time) => OutcomeLog::write($o, $type, CarbonImmutable::instance($time), null);

it('creates no swops rows', function () use ($at, $write) {
	$order = Fixtures::order();
	Fixtures::paid($order);
	$write(Fixtures::engine()->onPaid('91001', 'pay:91001', $at(0, 10)), 'paid', $at(0, 10));
	SwopsLine::query()->delete();
	SwopsOrder::query()->delete();

	expect(app(Decisions::class)->forOrder($order))->not->toBeEmpty()
		->and(SwopsOrder::count() + SwopsLine::count())->toBe(0);
});

it('puts the hand-over of other supply paths on those lines, not on the ComLine lines', function () use ($at, $write) {
	Fixtures::product('McNeel', 'RH-8', null);
	$order = Fixtures::order(lines: [Fixtures::MXO, ['u-rh', 'RH-8', null, 1]]);
	Fixtures::paid($order);
	$write(Fixtures::engine()->onPaid('91001', 'pay:91001', $at(0, 10)), 'paid', $at(0, 10));

	$entries = collect(app(Decisions::class)->forOrder($order));

	expect($entries->where('kind', 'follow_up')->map(fn (Entry $e) => [$e->reason, $e->itemUuid, $e->step])->values()->all())
		->toBe([['other_supply_path', 'u-rh', 'ordered']])
		->and($entries->where('kind', 'act')->pluck('itemUuid')->all())->toBe(['u-mxo']);
});

it('splits rule 3 into the real licence and the would-be delivery', function () use ($at, $write) {
	$order = Fixtures::order();
	Fixtures::paid($order);
	$engine = Fixtures::engine();
	$write($engine->onPaid('91001', 'pay:91001', $at(0, 10)), 'paid', $at(0, 10));
	$write($engine->onPerson('person_ordered', '91001', null, 'person_ordered:91001', $at(0, 14)), 'person_ordered', $at(0, 14));
	$write($engine->onMail(Fixtures::stored(Fixtures::status('s1')), $at(2)), 'mail', $at(2));

	$entries = collect(app(Decisions::class)->forOrder($order))->where('rule', 3)->values();

	expect($entries->map(fn (Entry $e) => [$e->step, $e->effective, $e->action['kind'] ?? null])->all())
		->toBe([['issued', true, 'update'], ['delivered', false, 'delivery'], ['delivered', false, 'shipped']]);
});

it('compares a would-be order with the real one', function () use ($at, $write) {
	$order = Fixtures::order();
	Fixtures::paid($order);
	$engine = Fixtures::engine();
	$write($engine->onPaid('91001', 'pay:91001', $at(0, 10)), 'paid', $at(0, 10));
	$write($engine->onPerson('person_ordered', '91001', null, 'person_ordered:91001', $at(0, 14, 19)), 'person_ordered', $at(0, 14, 19));

	$e = collect(app(Decisions::class)->forOrder($order))->firstWhere('rule', 1);

	expect([$e->step, $e->effective, $e->action['kind'], $e->realAt?->getTimestamp()])
		->toBe(['ordered', false, 'supplier', $at(0, 14, 19)->getTimestamp()]);
});

it('puts a deadline hand-over on the step that is late', function () use ($at, $write) {
	$order = Fixtures::order();
	Fixtures::paid($order);
	$engine = Fixtures::engine();
	// paid, and nobody orders
	$engine->onPaid('91001', 'pay:91001', $at(0));
	foreach ($engine->dailyCheck($at(2, 9, 1)) as $o) {
		$write($o, 'daily', $at(2, 9, 1));
	}

	$e = collect(app(Decisions::class)->forOrder($order))->firstWhere('reason', 'deadline_paid');

	expect([$e->rule, $e->step, $e->action['kind'], $e->effective])->toBe([0, 'ordered', 'handover', false])
		->and($e->action['data']['suggested_next_step'])->not->toBeEmpty()
		->and($e->eventId)->toStartWith('daily');
});

it('gives each action to one rule row only', function () use ($at, $write) {
	$order = Fixtures::order();
	Fixtures::paid($order);
	$engine = Fixtures::engine();
	// a person event and the rule's outcome in the same second
	$write($engine->onPaid('91001', 'pay:91001', $at(0, 10)), 'paid', $at(0, 10));
	$write(new Outcome('person_ordered:91001', null, 'act', orderNumber: '091001', itemUuids: ['u-mxo']), 'person_ordered', $at(0, 10));

	$entries = collect(app(Decisions::class)->forOrder($order));

	expect($entries->whereNotNull('action')->map(fn (Entry $e) => [$e->rule, $e->action['kind']])->all())->toBe([[1, 'supplier']])
		->and($entries->whereNull('rule')->every(fn (Entry $e) => $e->action === null))->toBeTrue();
});

it('gives each late line its own hand-over', function () use ($at, $write) {
	$order = Fixtures::order('91001', [Fixtures::MXO, Fixtures::CHAOS]);
	Fixtures::paid($order);
	$engine = Fixtures::engine();
	$engine->onPaid('91001', 'pay:91001', $at(0));
	foreach ($engine->dailyCheck($at(2, 9, 1)) as $o) {
		$write($o, 'daily', $at(2, 9, 1));
	}

	$entries = collect(app(Decisions::class)->forOrder($order))->where('action.kind', 'handover')->keyBy('itemUuid');

	expect($entries)->toHaveCount(2)
		->and($entries['u-mxo']->action['data']['summary'])->toContain('MXO-1')->not->toContain('CHA-1')
		->and($entries['u-chaos']->action['data']['summary'])->toContain('CHA-1')->not->toContain('MXO-1');
});

it('reads a window given in UTC', function () use ($at, $write) {
	$order = Fixtures::order();
	Fixtures::paid($order);
	$write(Fixtures::engine()->onPaid('91001', 'pay:91001', $at(0, 10)), 'paid', $at(0, 10));
	$utc = CarbonImmutable::instance($at(0, 10))->utc();

	expect(app(Decisions::class)->between($utc, $utc))->not->toBeEmpty()
		->and(app(Decisions::class)->counts($utc, $utc))->not->toBeEmpty();
});
