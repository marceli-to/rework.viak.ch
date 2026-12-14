<?php

declare(strict_types=1);

use App\Enums\DiscountScope;
use App\Models\Booking;
use App\Models\Country;
use App\Models\Course;
use App\Models\DiscountCode;
use App\Models\Event;
use App\Models\LicenceOrder;
use App\Models\LicenceProduct;
use App\Models\LicenceVariant;
use App\Models\Software;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Discount codes for software ([[13-checkout]], *Software codes*, built
 * 2026-12-14): a code covers courses, software or both, optionally only some
 * products or manufacturers; off the net price, VAT on what is left, a fixed
 * amount to the software first ([[PriceBasket]]).
 */
beforeEach(function () {
	Storage::fake('documents');
	Mail::fake();
	Country::query()->firstOrCreate(['code' => 'ch'], ['name' => ['de' => 'Schweiz'], 'order' => 1]);

	$this->buyer = User::factory()->create(['email_verified_at' => now()]);
	$this->vray = LicenceVariant::factory()
		->for(LicenceProduct::factory()->create(['title' => ['de' => 'V-Ray'], 'publish' => true]), 'product')
		->create(['title' => ['de' => 'Solo'], 'sku' => 'VRY-1001', 'price' => '450.55', 'listed' => true, 'min_quantity' => 1]);
	$this->vray->product->hosts()->attach(Software::create(['title' => ['de' => 'SketchUp Pro']]));
	$this->lumion = LicenceProduct::factory()->create(['title' => ['de' => 'Lumion'], 'publish' => true]);
});

function vray(int $quantity = 2): array
{
	return ['variant' => test()->vray->uuid, 'quantity' => $quantity, 'host' => 'SketchUp Pro'];
}

function softwareCode(array $attributes = []): DiscountCode
{
	return DiscountCode::factory()->create(['code' => 'VIAK-SOFT-0001', 'applies_to' => DiscountScope::Software, 'usage_limit' => null, ...$attributes]);
}

it('takes a percentage off each licence line, with the VAT on what is left', function () {
	softwareCode()->forceFill(['type' => 'percent', 'amount' => '10.00'])->save();

	// 2 × 450.55 = 901.10, less 10 % = 810.99, VAT 8.1 % = 65.69.
	$this->postJson('/api/basket/price', ['licences' => [vray(2)], 'code' => 'VIAK-SOFT-0001'])
		->assertOk()
		->assertJsonPath('data.licences.0.discount', '90.11')
		->assertJsonPath('data.discount', '90.11')
		->assertJsonPath('data.licence_vat', '65.69')
		->assertJsonPath('data.total', '876.68');
});

it('invoices a fixed software code off the net, and the card pays what the basket said', function () {
	softwareCode(['amount' => '100.00']);

	// 450.55 less 100 = 350.55, VAT 28.39, total 378.94.
	$this->actingAs($this->buyer)
		->post('/de/checkout/summary', ['licences' => [vray(1)], 'code' => 'VIAK-SOFT-0001', 'total_shown' => '378.94'])
		->assertSessionHasNoErrors()
		->assertRedirect();

	$order = LicenceOrder::query()->sole();

	expect($order->items->sole()->discount)->toBe('100.00')
		->and($order->invoice->discount)->toBe('100.00')
		->and($order->invoice->grand_total)->toBe('378.94')
		->and($order->discountCode->code)->toBe('VIAK-SOFT-0001')
		->and(DiscountCode::query()->sole()->timesUsed())->toBe(1);
});

it('refuses a course code on a basket of licences only, and a software code on courses only', function () {
	DiscountCode::factory()->create(['code' => 'VIAK-KURS-0001']);
	softwareCode();
	$event = Event::factory()->for(Course::factory()->create(['fee' => '499.00']))->create(['max_participants' => 10]);

	// In German, because the customer reads it (2026-12-14).
	$this->postJson('/api/basket/price', ['licences' => [vray(1)], 'code' => 'VIAK-KURS-0001'])
		->assertStatus(422)->assertJsonValidationErrors(['code' => 'Der Gutschein-Code VIAK-KURS-0001 gilt für keinen Artikel im Warenkorb.']);

	$this->postJson('/api/basket/price', ['licences' => [vray(1)], 'code' => 'VIAK-0000-0000'])
		->assertStatus(422)->assertJsonValidationErrors(['code' => 'Der Gutschein-Code VIAK-0000-0000 ist ungültig, abgelaufen oder bereits eingelöst.']);

	$this->postJson('/api/basket/price', ['items' => [['event' => $event->uuid, 'rental' => 0]], 'code' => 'VIAK-SOFT-0001'])
		->assertStatus(422)->assertJsonValidationErrors('code');
});

it('takes a fixed amount off the software first and the rest off the courses, counted once', function () {
	softwareCode(['applies_to' => DiscountScope::Both, 'amount' => '500.00']);
	$event = Event::factory()->for(Course::factory()->create(['fee' => '499.00']))->create(['max_participants' => 10]);

	// The licence takes all of its 450.55 and is free; 49.45 is left for the course.
	$this->actingAs($this->buyer)
		->post('/de/checkout/summary', [
			'items' => [['event' => $event->uuid, 'rental' => 0]],
			'licences' => [vray(1)],
			'code' => 'VIAK-SOFT-0001',
			'total_shown' => '449.55',
		])
		->assertSessionHasNoErrors()
		->assertRedirect();

	$order = LicenceOrder::query()->sole();
	$checkout = Booking::query()->sole()->checkout;

	expect($order->items->sole()->discount)->toBe('450.55')
		->and($order->invoice)->toBeNull()
		->and($order->isPaid())->toBeTrue()
		->and($checkout->discount_amount)->toBe('49.45')
		->and($order->checkout_id)->toBe($checkout->id)
		->and(DiscountCode::query()->sole()->timesUsed())->toBe(1);
});

it('limits a code to products or to a manufacturer, either one enough', function () {
	$code = softwareCode();
	$code->products()->attach($this->lumion);

	$this->postJson('/api/basket/price', ['licences' => [vray(1)], 'code' => 'VIAK-SOFT-0001'])
		->assertStatus(422);

	$code->manufacturers()->attach($this->vray->product->manufacturer_id);

	$this->postJson('/api/basket/price', ['licences' => [vray(1)], 'code' => 'VIAK-SOFT-0001'])
		->assertOk()
		->assertJsonPath('data.discount', '50.00');
});

it('asks for a code on the payment step of a basket without courses', function () {
	$this->actingAs($this->buyer)->get('/de/checkout/payment')
		->assertOk()
		->assertDontSee('x-show="$store.basket.items.length" class="mt-16', false);
});
