<?php

declare(strict_types=1);

use App\Models\LicenceProduct;
use App\Models\LicenceVariant;
use App\Models\Manufacturer;
use App\Swops\Models\SwopsHistory;
use App\Swops\Models\SwopsLine;
use App\Swops\Models\SwopsOrder;
use App\Swops\Orders\Orders;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Swops\Support\Fixtures;

beforeEach(function () {
	Fixtures::manage();
});

it('derives the supplier path from the manufacturer', function () {
	$mcneel = Manufacturer::create(['title' => ['de' => 'McNeel'], 'order' => 0, 'publish' => true]);
	$product = LicenceProduct::factory()->create(['manufacturer_id' => $mcneel->id, 'title' => ['de' => 'Rhino 9'], 'slug' => ['de' => 'rhino-9']]);
	LicenceVariant::factory()->create(['licence_product_id' => $product->id, 'sku' => 'RHI-1']);
	Fixtures::order(lines: [Fixtures::MXO, ['u-rhi', 'RHI-1', null, 1], ['u-free', null, null, 1]]);

	$view = (new Orders)->find('91001');

	expect($view->line('u-mxo')->manufacturer())->toBe('Maxon')
		->and($view->line('u-mxo')->supplierPath())->toBe('comline')
		->and($view->line('u-rhi')->supplierPath())->toBe('elis')
		->and($view->line('u-free')->supplierPath())->toBeNull()
		->and($view->line('u-free')->freeLine())->toBeTrue()
		->and($view->line('u-mxo')->freeLine())->toBeFalse();
});

it('takes the manufacturer from the variant with the same sku when the line has none', function () {
	Fixtures::order();
	$view = (new Orders)->find('91001');
	$view->line('u-mxo')->item()->update(['licence_variant_id' => null]);

	expect((new Orders)->find('91001')->line('u-mxo')->manufacturer())->toBe('Maxon');
});

it('takes the article no from the supplier map', function () {
	Fixtures::order(lines: [Fixtures::MXO, Fixtures::CHAOS, ['u-free', null, null, 1]]);
	$view = (new Orders)->find('91001');

	expect($view->line('u-mxo')->articleNo())->toBe('MXO-Y')
		->and($view->line('u-chaos')->articleNo())->toBe('CS00PRANSCL001')
		->and($view->line('u-free')->articleNo())->toBeNull();
});

it('lists the comline lines without free lines', function () {
	$rhino = LicenceProduct::factory()->create([
		'manufacturer_id' => Manufacturer::create(['title' => ['de' => 'McNeel'], 'order' => 0, 'publish' => true])->id,
		'title' => ['de' => 'Rhino 9'], 'slug' => ['de' => 'rhino-9'],
	]);
	LicenceVariant::factory()->create(['licence_product_id' => $rhino->id, 'sku' => 'RHI-1']);
	Fixtures::order(lines: [Fixtures::MXO, Fixtures::CHAOS, ['u-free', null, null, 1], ['u-rhi', 'RHI-1', null, 1]]);

	$view = (new Orders)->find('91001');

	expect(array_map(fn ($l) => $l->uuid(), $view->comlineLines()))->toBe(['u-mxo', 'u-chaos'])
		->and(array_map(fn ($l) => $l->uuid(), $view->lines()))->toBe(['u-mxo', 'u-chaos', 'u-free', 'u-rhi']);
});

it('is frozen when cancelled, storno or marked', function () {
	$a = Fixtures::order('91001');
	$b = Fixtures::order('91002', [['u-2', 'MXO-1', 'MXO-Y', 1]]);
	Fixtures::order('91003', [['u-3', 'MXO-1', 'MXO-Y', 1]]);
	Fixtures::order('91004', [['u-4', 'MXO-1', 'MXO-Y', 1]]);
	$a->update(['cancelled_at' => now()]);
	$b->invoice->update(['status' => 'CANCELLED']);
	$orders = new Orders;
	$orders->find('91003')->state()->update(['frozen' => true]);

	expect($orders->find('91001')->frozen())->toBeTrue()
		->and($orders->find('91002')->frozen())->toBeTrue()
		->and($orders->find('91003')->frozen())->toBeTrue()
		->and($orders->find('91004')->frozen())->toBeFalse();
});

it('finds only managed orders', function () {
	$shop = Fixtures::order('91001');
	$shop->forceFill(['shop_order_id' => str_repeat('a', 32)])->save();
	$old = Fixtures::order('91002', [['u-2', 'MXO-1', 'MXO-Y', 1]]);
	$old->forceFill(['created_at' => '1999-12-31 10:00:00'])->save();
	Fixtures::order('91003', [['u-3', 'MXO-1', 'MXO-Y', 1]]);
	$orders = new Orders;

	expect($orders->find('91001'))->toBeNull()->and($orders->exists('91001'))->toBeTrue()
		->and($orders->find('91002'))->toBeNull()->and($orders->exists('91002'))->toBeTrue()
		->and($orders->find('91003'))->not->toBeNull()
		->and($orders->exists('91999'))->toBeFalse();

	config(['swops.managed_since' => null]);
	expect((new Orders)->find('91003'))->toBeNull();
});

it('finds the order by five or six digits', function () {
	Fixtures::order('91001');
	$orders = new Orders;

	expect($orders->find('91001'))->not->toBeNull()
		->and($orders->find('091001'))->toBe($orders->find('91001'))
		->and($orders->find(91001))->toBe($orders->find('91001'))
		->and($orders->find('91001')->number())->toBe('091001')
		->and($orders->find('91001')->numberInt())->toBe(91001);
});

it('creates the swops rows on first load and reuses them', function () {
	Fixtures::order(lines: [Fixtures::MXO, Fixtures::CHAOS]);
	(new Orders)->find('91001');
	(new Orders)->find('91001');

	expect(SwopsOrder::count())->toBe(1)->and(SwopsLine::count())->toBe(2);
});

it('creates no swops rows when read only', function () {
	Fixtures::order(lines: [Fixtures::MXO, Fixtures::CHAOS]);
	$read = Orders::readOnly();

	expect($read->find('91001')->lines())->toHaveCount(2)
		->and($read->find('91001')->frozen())->toBeFalse()
		->and($read->managedOutstanding())->toHaveCount(1)
		->and($read->managed())->toHaveCount(1)
		->and(SwopsOrder::count() + SwopsLine::count())->toBe(0);
});

it('reads the swops rows of a list with two queries, also when they are missing', function () {
	Fixtures::order('91001', [['u-1', 'MXO-1', 'MXO-Y', 1]]);
	Fixtures::order('91002', [Fixtures::MXO, Fixtures::CHAOS]);
	DB::enableQueryLog();

	Orders::readOnly()->managed();

	expect(collect(DB::getQueryLog())->filter(fn (array $q) => str_contains($q['query'], 'swops_'))->count())->toBe(2);
});

it('lists every managed order that is not cancelled, newest first, with its saved rows', function () {
	Fixtures::order('91001', [['u-1', 'MXO-1', 'MXO-Y', 1]]);
	Fixtures::order('91002', [['u-2', 'MXO-1', 'MXO-Y', 1]])->items->first()->update(['dispatched_at' => now()]);
	Fixtures::order('91003', [['u-3', 'MXO-1', 'MXO-Y', 1]])->update(['cancelled_at' => now()]);
	$shop = Fixtures::order('91004', [['u-4', 'MXO-1', 'MXO-Y', 1]]);
	$shop->forceFill(['shop_order_id' => str_repeat('b', 32)])->save();
	(new Orders)->find('91001')->state()->update(['frozen' => true]);

	$views = Orders::readOnly()->managed();

	expect(array_map(fn ($v) => $v->number(), $views))->toBe(['091002', '091001'])
		->and($views[1]->frozen())->toBeTrue()                  // read from the saved row, frozen orders included
		->and(SwopsOrder::count())->toBe(1)->and(SwopsLine::count())->toBe(1);
});

it('lists the open managed orders with an undelivered comline line', function () {
	Fixtures::order('91003', [['u-3', 'MXO-1', 'MXO-Y', 1]]);
	Fixtures::order('91001');
	Fixtures::order('91002', [['u-2', 'MXO-1', 'MXO-Y', 1]])->items->first()->update(['dispatched_at' => now()]);
	Fixtures::order('91004', [['u-4', 'MXO-1', 'MXO-Y', 1]])->update(['cancelled_at' => now()]);
	Fixtures::order('91005', [['u-5', 'MXO-1', 'MXO-Y', 1]]);
	$shop = Fixtures::order('91006', [['u-6', 'MXO-1', 'MXO-Y', 1]]);
	$shop->forceFill(['shop_order_id' => str_repeat('b', 32)])->save();
	$orders = new Orders;
	$orders->find('91005')->state()->update(['frozen' => true]);

	expect(array_map(fn ($v) => $v->number(), $orders->managedOpen()))->toBe(['091001', '091003']);
	$orders->forget();
	expect($orders->find('91001'))->not->toBeNull();
});

it('describes the customer, payment and totals', function () {
	Fixtures::order(payment: 'paid');
	$view = (new Orders)->find('91001');

	expect($view->customerName())->toBe('Muster AG')
		->and($view->customerEmail())->toBe('kunde@example.test')
		->and($view->deliveryEmail())->toBe('kunde@example.test')
		->and($view->payment())->toBe('paid')->and($view->isPaid())->toBeTrue()
		->and($view->invoiceNumber())->toBe('R91001')
		->and($view->grandTotal())->toBe('450.00')
		->and($view->date())->toBeInstanceOf(CarbonImmutable::class);

	$view->order()->update(['invoice_address' => ['company' => 'Beispiel GmbH'], 'delivery_email' => null]);
	$view->order()->user->update(['email' => 'konto@example.test']);
	$view = (new Orders)->find('91001');
	expect($view->customerName())->toBe('Beispiel GmbH')->and($view->deliveryEmail())->toBe('konto@example.test');
});

it('takes the company from the account when the order has no invoice address of its own', function () {
	$order = Fixtures::order();
	$order->forceFill(['invoice_address' => null])->save();
	$order->user->update(['first_name' => 'Armand', 'last_name' => 'Fuerst', 'company' => 'Fürst Laffranchi']);
	$view = (new Orders)->find('91001');

	expect($view->company())->toBe('Fürst Laffranchi')
		->and($view->buyerName())->toBe('Armand Fuerst')
		->and($view->customerName())->toBe('Fürst Laffranchi');

	$order->user->update(['company' => null]);
	$view = (new Orders)->find('91001');
	expect($view->company())->toBeNull()->and($view->customerName())->toBe('Armand Fuerst');

	$order->forceFill(['invoice_address' => ['company' => 'Beispiel GmbH']])->save();
	expect((new Orders)->find('91001')->company())->toBe('Beispiel GmbH');
});

it('records history in order', function () {
	Fixtures::order();
	$view = (new Orders)->find('91001');
	$view->addHistory(Fixtures::at(1), 'rule:1', 'rule', 'act:');
	$view->addHistory(Fixtures::at(0), 'rule:2', 'rule', 'first');

	expect($view->history()->pluck('text')->all())->toBe(['first', 'act:'])
		->and($view->history()->first())->toBeInstanceOf(SwopsHistory::class);
});

it('reads the line fields', function () {
	Fixtures::order(lines: [Fixtures::CHAOS]);
	$line = (new Orders)->find('91001')->line('u-chaos');

	expect($line->title())->toBe('CHA-1 Jahresmietlizenz')->and($line->sku())->toBe('CHA-1')
		->and($line->quantity())->toBe(2)->and($line->price())->toBe('450.00')->and($line->net())->toBe('900.00')
		->and($line->dispatchedAt())->toBeNull()
		->and((new Orders)->find('91001')->line('nope'))->toBeNull();
});
