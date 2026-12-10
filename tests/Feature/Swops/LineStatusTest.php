<?php

declare(strict_types=1);

use App\Enums\InvoiceStatus;
use App\Swops\Orders\LineStatus;
use App\Swops\Orders\Orders;
use Carbon\CarbonImmutable;
use Tests\Feature\Swops\Support\Fixtures;

// Port of core/tests/test_status.py. Instants are written in app time (the database stores app time).
$app = fn (CarbonImmutable $t): CarbonImmutable => $t->setTimezone(config('app.timezone'));
$ts = fn (?CarbonImmutable $t): ?int => $t?->getTimestamp();

beforeEach(function () {
	Fixtures::manage();
});

it('lists the statuses in order', function () {
	expect(LineStatus::STATUSES)->toBe(['open', 'paid', 'ordered', 'confirmed', 'issued', 'delivered']);
});

it('derives the line status from the fields in order', function () use ($app, $ts) {
	Fixtures::order();
	$view = (new Orders)->find('91001');
	$line = $view->line('u-mxo');
	[$t0, $t1, $t2, $t3, $t4] = array_map(fn (int $d) => $app(Fixtures::at($d)), [0, 1, 2, 3, 4]);

	expect(LineStatus::of($view, $line))->toBe('open')
		->and($ts(LineStatus::since($view, $line)))->toBe($view->date()->getTimestamp());

	Fixtures::paid($view->order());
	expect(LineStatus::of($view, $line))->toBe('paid')
		->and(LineStatus::since($view, $line))->toBeNull();   // paid_at not set
	$view->state()->update(['paid_at' => $t0]);
	expect($ts(LineStatus::since($view, $line)))->toBe($t0->getTimestamp());

	$line->state()->update(['supplier_ordered_at' => $t1]);
	expect(LineStatus::of($view, $line))->toBe('ordered')->and($ts(LineStatus::since($view, $line)))->toBe($t1->getTimestamp());
	$line->state()->update(['confirmed_at' => $t2]);
	expect(LineStatus::of($view, $line))->toBe('confirmed')->and($ts(LineStatus::since($view, $line)))->toBe($t2->getTimestamp());
	$line->state()->update(['issued_at' => $t3]);
	expect(LineStatus::of($view, $line))->toBe('issued')->and($ts(LineStatus::since($view, $line)))->toBe($t3->getTimestamp());
	$line->item()->update(['dispatched_at' => $t4]);
	expect(LineStatus::of($view, $line))->toBe('delivered')->and($ts(LineStatus::since($view, $line)))->toBe($t4->getTimestamp());
});

it('derives the status from fields without a timestamp', function () {
	Fixtures::order(payment: 'paid');
	$view = (new Orders)->find('91001');
	$line = $view->line('u-mxo');
	$line->state()->update(['supplier_order_no' => '40000001']);

	expect(LineStatus::of($view, $line))->toBe('confirmed')
		->and(LineStatus::since($view, $line))->toBeNull();
});

it('takes issued only from issued_at', function () use ($app, $ts) {
	// R77: licence data alone is not "issued"; a renewal line can carry the renewed licence's data.
	Fixtures::order(payment: 'paid');
	$view = (new Orders)->find('91001');
	$line = $view->line('u-mxo');
	$line->state()->update(['licence_end' => '2027-01-01', 'licence_id' => 'LIC-1', 'renews_end' => '2026-03-18']);
	expect(LineStatus::of($view, $line))->toBe('paid');

	$t1 = $app(Fixtures::at(1));
	$t3 = $app(Fixtures::at(3));
	$line->state()->update(['supplier_ordered_at' => $t1]);
	expect(LineStatus::of($view, $line))->toBe('ordered')->and($ts(LineStatus::since($view, $line)))->toBe($t1->getTimestamp());
	$line->state()->update(['issued_at' => $t3]);
	expect(LineStatus::of($view, $line))->toBe('issued')->and($ts(LineStatus::since($view, $line)))->toBe($t3->getTimestamp());
});

it('freezes an order when marked, cancelled or storno', function () {
	Fixtures::order();
	expect((new Orders)->find('91001')->frozen())->toBeFalse();

	$view = (new Orders)->find('91001');
	$view->state()->update(['frozen' => true]);
	expect($view->frozen())->toBeTrue();

	Fixtures::order('91002', [['u-2', 'MXO-1', 'MXO-Y', 1]]);
	$view = (new Orders)->find('91002');
	$view->order()->update(['cancelled_at' => now()]);
	expect($view->frozen())->toBeTrue();

	$order = Fixtures::order('91003', [['u-3', 'MXO-1', 'MXO-Y', 1]]);
	$order->invoice->update(['status' => InvoiceStatus::Cancelled]);
	expect((new Orders)->find('91003')->frozen())->toBeTrue();
});

it('reads the app dispatch tick as delivered', function () use ($app) {
	Fixtures::order(payment: 'paid');
	$view = (new Orders)->find('91001');
	$line = $view->line('u-mxo');
	$line->item()->update(['dispatched_at' => $app(Fixtures::at(2))]);

	expect(LineStatus::of($view, $line))->toBe('delivered')
		->and($line->dispatchedAt()?->getTimestamp())->toBe(Fixtures::at(2)->getTimestamp());
});

it('reads Software Ops shipped mark as delivered', function () use ($app, $ts) {
	Fixtures::order(payment: 'paid');
	$view = (new Orders)->find('91001');
	$line = $view->line('u-mxo');
	$t = $app(Fixtures::at(2));
	$line->state()->update(['delivered_at' => $t]);

	expect($line->item()->dispatched_at)->toBeNull()
		->and(LineStatus::of($view, $line))->toBe('delivered')
		->and($ts(LineStatus::since($view, $line)))->toBe($t->getTimestamp());
});

it('counts a free order as paid', function () {
	$order = Fixtures::order();
	$order->update(['invoice_id' => null, 'total' => '0.00']);
	$view = (new Orders)->find('91001');

	expect($view->order()->payment())->toBe('free')
		->and($view->payment())->toBe('paid')
		->and($view->isPaid())->toBeTrue()
		->and(LineStatus::of($view, $view->line('u-mxo')))->toBe('paid');
});
