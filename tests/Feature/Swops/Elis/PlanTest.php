<?php

declare(strict_types=1);

use App\Models\LicenceOrder;
use App\Swops\Elis\Customer;
use App\Swops\Elis\Plan;
use App\Swops\Orders\Orders;
use App\Swops\Orders\OrderView;
use Tests\Feature\Swops\Support\Fixtures;

// What an order would deliver through eLIS, what stops it, and what asks for a person.

beforeEach(function () {
	Fixtures::manage();
	config(['swops.elis.key' => 'test-key']);
});

$view = fn (LicenceOrder $order): OrderView => (new Orders)->find($order->number);

it('plans the eLIS lines of a paid order', function () use ($view) {
	$plan = Plan::for($view(Fixtures::rhinoOrder()));

	expect($plan->quantities)->toBe(['R90U' => 2])->and($plan->total())->toBe(2)->and($plan->text())->toBe('2× R90U')
		->and($plan->blocker)->toBeNull()->and($plan->needsPerson)->toBe([])
		->and($plan->delivered())->toBeFalse()->and($plan->deliverable())->toBeTrue()->and($plan->automatic())->toBeTrue();
});

// The team types the invoice number in the eLIS app (000617 for order 013169, seen 2026-12-18).
it('goes under the invoice number in eLIS, and under the order number when there is no invoice', function () use ($view) {
	expect(Plan::for($view(Fixtures::rhinoOrder()))->number)->toBe('R91001');

	$free = Fixtures::rhinoOrder('91002', [['u-r90u-free', 'RHN-1013', null, 1]]);
	$free->forceFill(['invoice_id' => null])->save();
	expect(Plan::for($view($free->refresh()))->number)->toBe('091002');
});

it('sums lines of the same product and sorts the products', function () use ($view) {
	$plan = Plan::for($view(Fixtures::rhinoOrder('91001', [Fixtures::RHINO_UPGRADE, Fixtures::RHINO_FULL, ['u-r90u-2', 'RHN-1013', null, 3]])));

	expect($plan->quantities)->toBe(['R90' => 1, 'R90U' => 5])->and($plan->text())->toBe('1× R90, 5× R90U')->and($plan->lines)->toHaveCount(3);
});

it('leaves ComLine lines and free lines out', function () use ($view) {
	$plan = Plan::for($view(Fixtures::rhinoOrder('91001', [Fixtures::RHINO_UPGRADE, Fixtures::MXO, ['u-free', null, null, 1]])));

	expect($plan->quantities)->toBe(['R90U' => 2])->and($plan->lines)->toHaveCount(1)->and($plan->automatic())->toBeTrue();
});

it('has nothing to do without an eLIS line', function () use ($view) {
	$plan = Plan::for($view(Fixtures::order('91001', [Fixtures::MXO], 'paid')));

	expect($plan->blocker)->toBe('elis_no_lines')->and($plan->deliverable())->toBeFalse()->and($plan->delivered())->toBeFalse();
});

it('is stopped by a frozen or cancelled order', function () use ($view) {
	$order = Fixtures::rhinoOrder();
	$order->forceFill(['cancelled_at' => now()])->save();

	expect(Plan::for($view($order->refresh()))->blocker)->toBe('frozen');
});

it('is stopped when some eLIS lines are already ticked', function () use ($view) {
	$order = Fixtures::rhinoOrder('91001', [Fixtures::RHINO_UPGRADE, Fixtures::RHINO_FULL]);
	$order->items[0]->forceFill(['dispatched_at' => now()])->save();

	$plan = Plan::for($view($order->refresh()));

	expect($plan->blocker)->toBe('elis_partly_ticked')->and($plan->deliverable())->toBeFalse()->and($plan->delivered())->toBeFalse();
});

it('is stopped by an article without an eLIS product, the Lab licence', function () use ($view) {
	$plan = Plan::for($view(Fixtures::rhinoOrder('91001', [Fixtures::RHINO_UPGRADE, Fixtures::RHINO_LAB])));

	expect($plan->blocker)->toBe('elis_unmapped')->and($plan->detail)->toBe('RHN-1093')->and($plan->deliverable())->toBeFalse();
});

it('is stopped without a delivery address', function () use ($view) {
	$order = Fixtures::rhinoOrder();
	Fixtures::noDeliveryAddress($order);

	expect(Plan::for($view($order->refresh()))->blocker)->toBe('no_delivery_address');
});

it('delivers ten licences alone and asks a person for eleven', function (int $quantity, bool $automatic) use ($view) {
	$plan = Plan::for($view(Fixtures::rhinoOrder('91001', [['u-r90u', 'RHN-1013', null, $quantity]])));

	expect($plan->automatic())->toBe($automatic)->and($plan->deliverable())->toBeTrue()
		->and($plan->needsPerson)->toBe($automatic ? [] : ['elis_above_quantity']);
})->with([[10, true], [11, false]]);

it('follows the setting for the largest order it delivers alone', function () use ($view) {
	config(['swops.elis.max_quantity' => 1]);

	expect(Plan::for($view(Fixtures::rhinoOrder()))->needsPerson)->toBe(['elis_above_quantity']);
});

it('asks a person for an EDU licence', function () use ($view) {
	$plan = Plan::for($view(Fixtures::rhinoOrder('91001', [Fixtures::RHINO_EDU])));

	expect($plan->quantities)->toBe(['R90-E' => 1])->and($plan->needsPerson)->toBe(['elis_edu'])
		->and($plan->deliverable())->toBeTrue()->and($plan->automatic())->toBeFalse();
});

it('asks a person for an article marked as education, whatever its eLIS product', function () use ($view) {
	config(['swops.elis.products' => ['RHN-1093' => 'R90X']]);

	expect(Plan::for($view(Fixtures::rhinoOrder('91001', [Fixtures::RHINO_LAB])))->needsPerson)->toBe(['elis_edu']);
});

it('asks a person for an unpaid order', function () use ($view) {
	$plan = Plan::for($view(Fixtures::rhinoOrder('91001', [Fixtures::RHINO_UPGRADE], 'open')));

	expect($plan->needsPerson)->toBe(['elis_unpaid'])->and($plan->deliverable())->toBeTrue()->and($plan->automatic())->toBeFalse();
});

it('names every reason a person is needed', function () use ($view) {
	$plan = Plan::for($view(Fixtures::rhinoOrder('91001', [['u-r90u', 'RHN-1013', null, 11], Fixtures::RHINO_EDU], 'open')));

	expect($plan->needsPerson)->toBe(['elis_unpaid', 'elis_above_quantity', 'elis_edu']);
});

it('is delivered once eLIS delivered it', function () use ($view) {
	$order = Fixtures::rhinoOrder();
	$v = $view($order);
	$v->state()->update(['elis_delivered_at' => now()]);

	$plan = Plan::for($v);

	expect($plan->delivered())->toBeTrue()->and($plan->deliverable())->toBeFalse()->and($plan->automatic())->toBeFalse();
});

it('is delivered when a person ticked every eLIS line', function () use ($view) {
	$order = Fixtures::rhinoOrder('91001', [Fixtures::RHINO_UPGRADE, Fixtures::MXO]);
	$order->items[0]->forceFill(['dispatched_at' => now()])->save();

	$plan = Plan::for($view($order->refresh()));

	expect($plan->delivered())->toBeTrue()->and($plan->blocker)->toBeNull()->and($plan->deliverable())->toBeFalse();
});

it('sends eLIS the delivery address and the names of the invoice address', function () use ($view) {
	$order = Fixtures::rhinoOrder();
	$order->update(['delivery_email' => 'lizenz@example.test', 'invoice_address' => [
		'first_name' => 'Vera', 'last_name' => 'Beispiel', 'company' => 'Muster AG', 'country_code' => 'CH', 'street' => 'Weg', 'email' => 'rechnung@example.test',
	]]);

	expect(Customer::for($view($order->refresh())))->toBe([
		'email' => 'lizenz@example.test', 'firstName' => 'Vera', 'lastName' => 'Beispiel', 'companyName' => 'Muster AG',
		'countryId' => 'CH', 'preferredLanguageId' => 'de',
	]);
});

it('takes the names from the account when the order has no invoice address', function () use ($view) {
	$order = Fixtures::rhinoOrder();
	$order->user->update(['company' => null, 'country_code' => null]);

	expect(Customer::for($view($order->refresh())))->toBe([
		'email' => 'kunde@example.test', 'firstName' => 'Muster', 'lastName' => 'AG', 'preferredLanguageId' => 'de',
	]);
});
