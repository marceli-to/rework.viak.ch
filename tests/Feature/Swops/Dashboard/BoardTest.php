<?php

declare(strict_types=1);

use App\Enums\InvoiceStatus;
use App\Models\LicenceOrder;
use App\Swops\Dashboard\Board;
use App\Swops\Models\SwopsLine;
use App\Swops\Models\SwopsOrder;
use Tests\Feature\Swops\Support\Fixtures;

// The dashboard reads through `Orders::readOnly()`: a page load never writes a swops row.

beforeEach(fn () => Fixtures::manage());

it('builds views without writing a single swops row', function () {
	// item uuids are unique across orders: every line needs its own
	Fixtures::order('91001');
	Fixtures::order('91002', [['u-mxo-2', 'MXO-1', 'MXO-Y', 1], ['u-chaos-2', 'CHA-1', 'CS00PRANSCL001', 2]]);

	$views = (new Board)->orders();

	expect(array_map(fn ($v) => $v->number(), $views))->toBe(['091002', '091001'])
		->and(SwopsOrder::count())->toBe(0)
		->and(SwopsLine::count())->toBe(0)
		->and($views[0]->lines())->toHaveCount(2);
});

it('uses the stored rows when they exist', function () {
	$order = Fixtures::order('91001');
	Fixtures::paid($order);
	Fixtures::engine()->onPaid('91001', 'pay:91001', Fixtures::at(0));

	expect((new Board)->orders()[0]->lines()[0]->state()->exists)->toBeTrue();
});

it('leaves out cancelled orders and orders from the old shop', function () {
	Fixtures::order('91001')->forceFill(['cancelled_at' => now()])->save();
	Fixtures::order('91002', [['u-mxo-2', 'MXO-1', 'MXO-Y', 1]])->forceFill(['shop_order_id' => 4711])->save();

	expect((new Board)->orders())->toBe([]);
});

it('keeps an order whose invoice was cancelled', function () {
	$order = Fixtures::order('91001');
	$order->invoice->forceFill(['status' => InvoiceStatus::Cancelled])->save();

	$views = (new Board)->orders();

	expect($views)->toHaveCount(1)
		->and($views[0]->frozen())->toBeTrue();
});

it('returns nothing when no cutoff is set', function () {
	config(['swops.managed_since' => null]);
	Fixtures::order();

	expect((new Board)->orders())->toBe([]);
});

it('finds one order by its five-digit number', function () {
	Fixtures::order('91001');
	LicenceOrder::query()->update(['cancelled_at' => now()]);

	$board = new Board;

	expect($board->find('91001')?->number())->toBe('091001')
		->and($board->find('99999'))->toBeNull()
		->and(SwopsOrder::count())->toBe(0);
});
