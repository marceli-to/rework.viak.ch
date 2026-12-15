<?php

declare(strict_types=1);

use App\Models\LicenceOrder;
use App\Models\LicenceOrderItem;
use App\Models\User;
use App\Swops\Models\SwopsLine;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

it('creates every swops table', function () {
	foreach ([
		'swops_orders', 'swops_lines', 'swops_events', 'swops_outcomes', 'swops_history',
		'swops_mails', 'swops_actions', 'swops_alerts', 'swops_supplier_articles', 'swops_state',
	] as $table) {
		expect(Schema::hasTable($table))->toBeTrue($table);
	}
});

it('is off and shadow by default', function () {
	expect(config('swops.enabled'))->toBeFalse()
		->and(config('swops.mode'))->toBe('shadow')
		->and(config('swops.managed_since'))->toBeNull();
});

it('keeps one row per app line', function () {
	$customer = User::factory()->create();
	$order = LicenceOrder::create(['number' => '000501', 'user_id' => $customer->id]);
	$item = LicenceOrderItem::create(['licence_order_id' => $order->id, 'title' => 'Rhino 9', 'price' => '995.00', 'quantity' => 1, 'position' => 1]);

	SwopsLine::create(['licence_order_item_id' => $item->id]);

	expect(fn () => SwopsLine::create(['licence_order_item_id' => $item->id]))->toThrow(QueryException::class);
});
