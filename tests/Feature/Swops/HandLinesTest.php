<?php

declare(strict_types=1);

use App\Models\LicenceOrderItem;
use App\Swops\Models\SwopsLine;
use App\Swops\Models\SwopsOrder;
use App\Swops\Orders\Orders;
use App\Swops\Review\HandLines;
use Tests\Feature\Swops\Support\Fixtures;

beforeEach(function () {
	Fixtures::manage();
	config(['swops.mode' => 'shadow']);
});

$at = fn (int $day, int $hour = 9, int $minute = 0) => Fixtures::at($day, $hour, $minute);

/** A paid eLIS order 91001 (McNeel), rule 1 has seen the payment at day 0 (a Monday). */
$elis = function () use ($at) {
	Fixtures::product('McNeel', 'RH-8', null);
	$order = Fixtures::order(lines: [['u-rh', 'RH-8', null, 1]]);
	Fixtures::paid($order);
	Fixtures::engine()->onPaid('91001', 'pay:91001', $at(0));
};

it('creates no swops rows', function () use ($at) {
	Fixtures::product('McNeel', 'RH-8', null);
	Fixtures::paid(Fixtures::order(lines: [['u-rh', 'RH-8', null, 1]]));

	app(HandLines::class)->late($at(5));

	expect(SwopsOrder::count() + SwopsLine::count())->toBe(0);
});

it('finds the same late lines among given views', function () use ($at, $elis) {
	$elis();

	expect(HandLines::among(Orders::readOnly()->managedOutstanding(), $at(1, 9, 1)))
		->toHaveCount(1)
		->toEqual(app(HandLines::class)->late($at(1, 9, 1)));
});

it('lists a paid eLIS line that is not ticked after one working day', function () use ($at, $elis) {
	$elis();

	expect(app(HandLines::class)->late($at(0, 15)))->toBe([]);
	$late = app(HandLines::class)->late($at(1, 9, 1));
	expect(array_map(fn (array $l) => [$l['order_number'], $l['item_uuid'], $l['supplier_path']], $late))
		->toBe([['091001', 'u-rh', 'elis']])
		->and($late[0]['paid_at']->equalTo($at(0)))->toBeTrue();
});

it('drops a line once it is ticked Versendet', function () use ($at, $elis) {
	$elis();
	LicenceOrderItem::where('uuid', 'u-rh')->update(['dispatched_at' => $at(1, 8)]);

	expect(app(HandLines::class)->late($at(1, 9, 1)))->toBe([]);
});

it('ignores ComLine lines, unpaid orders and free lines', function () use ($at) {
	Fixtures::product('McNeel', 'RH-8', null);
	$engine = Fixtures::engine();
	// the Maxon line (ComLine), paid, not delivered
	Fixtures::paid(Fixtures::order('91001', [Fixtures::MXO]));
	$engine->onPaid('91001', 'pay:91001', $at(0));
	// an eLIS line that is not paid
	Fixtures::order('91002', [['u-rh', 'RH-8', null, 1]]);
	// a paid order with a free line only
	Fixtures::paid(Fixtures::order('91003', [['u-free', null, null, 1]]));
	$engine->onPaid('91003', 'pay:91003', $at(0));

	expect(app(HandLines::class)->late($at(5)))->toBe([]);
});

it('lists the eLIS line beside a free line in a paid order', function () use ($at) {
	Fixtures::product('McNeel', 'RH-8', null);
	Fixtures::paid(Fixtures::order('91001', [['u-free', null, null, 1], ['u-rh', 'RH-8', null, 1]]));
	Fixtures::engine()->onPaid('91001', 'pay:91001', $at(0));

	expect(array_column(app(HandLines::class)->late($at(5)), 'item_uuid'))->toBe(['u-rh']);
});

it('uses the deadline of each path', function () use ($at) {
	Fixtures::product('formZ', 'FZ-1', null);
	Fixtures::paid(Fixtures::order('91001', [['u-fz', 'FZ-1', null, 1]]));
	Fixtures::engine()->onPaid('91001', 'pay:91001', $at(0));

	expect(app(HandLines::class)->late($at(4, 9)))->toBe([])           // Friday: within 5 working days
		->and(app(HandLines::class)->late($at(7, 9, 1)))->toHaveCount(1);   // next Monday, after 5 working days
});
