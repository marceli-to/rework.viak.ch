<?php

declare(strict_types=1);

use App\Swops\Elis\ElisClient;
use App\Swops\Elis\ElisLowStock;
use App\Swops\Elis\FakeElisClient;
use App\Swops\Elis\Stock;
use App\Swops\Models\ElisStock;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

// The stock of the eLIS warehouse as Software Ops last read it, and the warning when a pack runs out.

beforeEach(function () {
	Mail::fake();
	config(['swops.elis.low_stock' => ['R90' => 10, 'R90U' => 10], 'swops.elis.alert_to' => 'lager@example.test']);
	$this->fake = new FakeElisClient;
	app()->instance(ElisClient::class, $this->fake);
	$this->stock = app(Stock::class);
});

it('has the eLIS columns and the stock table', function () {
	expect(Schema::hasTable('swops_elis_stock'))->toBeTrue()
		->and(Schema::hasColumns('swops_orders', ['elis_attempted_at', 'elis_order_id', 'elis_delivered_at', 'elis_delivered_by', 'elis_mail_at']))->toBeTrue();
});

it('reads the stock and stores it', function () {
	$this->travelTo('2026-12-17 15:41:00');

	expect($this->stock->refresh())->toBe(['R90' => 50, 'R90U' => 30, 'R90-E' => 1, 'R90U-E' => 2]);

	$known = $this->stock->known();
	expect($known['R90U']['valid'])->toBe(30)->and($known['R90U']['read_at']->format('Y-m-d H:i'))->toBe('2026-12-17 15:41');
	Mail::assertNothingQueued();
});

it('warns once when a watched product is down to its threshold', function () {
	$this->fake->stock['R90U'] = 10;

	$this->stock->refresh();
	$this->stock->refresh();

	Mail::assertQueued(ElisLowStock::class, 1);
	Mail::assertQueued(ElisLowStock::class, fn (ElisLowStock $m) => $m->hasTo('lager@example.test') && $m->low === ['R90U' => 10]);
	expect($this->stock->low())->toBe(['R90U' => 10]);
});

it('warns again only after the stock was above the threshold', function () {
	$this->fake->stock['R90U'] = 9;
	$this->stock->refresh();
	$this->fake->stock['R90U'] = 11;
	$this->stock->refresh();
	expect($this->stock->low())->toBe([]);
	$this->fake->stock['R90U'] = 9;
	$this->stock->refresh();

	Mail::assertQueued(ElisLowStock::class, 2);
});

it('never warns about a product nobody watches', function () {
	$this->stock->refresh();    // R90-E 1, R90U-E 2

	Mail::assertNothingQueued();
	expect($this->stock->low())->toBe([]);
});

it('takes a delivery off the stored stock and warns when it is due', function () {
	$this->stock->refresh();

	$this->stock->took(['R90U' => 21]);

	expect($this->stock->known()['R90U']['valid'])->toBe(9);
	Mail::assertQueued(ElisLowStock::class, 1);
});

it('gives the stored stock while it is fresh, and reads again when it is old', function () {
	$this->stock->refresh();
	$this->fake->stock['R90'] = 49;

	expect($this->stock->recent(60)['R90']['valid'])->toBe(50);
	$this->travel(2)->minutes();
	expect($this->stock->recent(60)['R90']['valid'])->toBe(49);
});

it('falls back to the stored stock when eLIS does not answer', function () {
	$this->stock->refresh();
	$this->travel(2)->minutes();
	$this->fake->failNext = 'unreachable';

	expect($this->stock->recent(60)['R90']['valid'])->toBe(50);
});

it('knows nothing before the first read when eLIS does not answer', function () {
	$this->fake->failNext = 'unreachable';

	expect($this->stock->recent(60))->toBe([]);
});

it('reads the stock from the command line', function () {
	$this->artisan('swops:elis-stock')->expectsOutputToContain('R90U: 30')->assertSuccessful();

	expect(ElisStock::count())->toBe(4);
});

it('says so when eLIS does not answer the command, and never more than the code', function () {
	$this->fake->failNext = 'error_security_invalid_api_key';

	$this->artisan('swops:elis-stock')->expectsOutputToContain('eLIS nicht erreichbar (error_security_invalid_api_key)')->assertFailed();
});

it('names the products and what is left in the warning', function () {
	$html = (new ElisLowStock(['R90U' => 8]))->render();

	expect($html)->toContain('R90U')->toContain('8')->toContain('McNeel')->not->toContain('ß');
});
