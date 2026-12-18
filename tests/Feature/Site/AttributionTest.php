<?php

declare(strict_types=1);

use App\Actions\Bookings\CompleteCheckout;
use App\Actions\Bookings\PriceBasket;
use App\Models\Checkout;
use App\Models\Country;
use App\Models\Course;
use App\Models\Event;
use App\Models\LicenceOrder;
use App\Models\LicenceProduct;
use App\Models\LicenceVariant;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Where a visit came from, step 3 of [[11-tracking]] ([[Attribution]]): noted
 * on the first page of a session, replaced by a new ad click and by nothing
 * else, and copied onto the checkout, the licence order and the account.
 */
beforeEach(function () {
	Country::query()->firstOrCreate(['code' => 'ch'], ['name' => ['de' => 'Schweiz'], 'order' => 1]);
});

function fromGoogleAds(): array
{
	return ['Referer' => 'https://www.google.com/search?q=rhino+kurs'];
}

it('notes the click, the campaign, the landing page and who linked here', function () {
	$this->get('/de/kontakt?gclid=Cj0KCQ&utm_source=google&utm_medium=cpc&utm_campaign=Bildung&other=1', fromGoogleAds())
		->assertOk();

	expect(session('attribution'))->toMatchArray([
		'landing' => '/de/kontakt',
		// The host, not the search somebody typed.
		'referrer' => 'www.google.com',
		'utm_source' => 'google',
		'utm_medium' => 'cpc',
		'utm_campaign' => 'Bildung',
		'gclid' => 'Cj0KCQ',
	])
		->and(session('attribution'))->not->toHaveKeys(['other', 'utm_term', 'fbclid'])
		->and(session('attribution.at'))->toBeString();
});

it('notes a visit from nowhere too, so that it is told from a row made before this existed', function () {
	$this->get('/de/kontakt')->assertOk();

	expect(session('attribution'))->toHaveKeys(['landing', 'at'])->not->toHaveKey('referrer');
});

it('keeps the first page of a visit through the pages after it', function () {
	$this->get('/de/kontakt?gclid=Cj0KCQ', fromGoogleAds());
	$this->get('/de', ['Referer' => 'https://'.config('site.canonical_host').'/de/kontakt']);
	// A link from elsewhere in the middle of a visit is not a new one.
	$this->get('/de', ['Referer' => 'https://www.bing.com/']);

	expect(session('attribution'))->toMatchArray(['landing' => '/de/kontakt', 'referrer' => 'www.google.com', 'gclid' => 'Cj0KCQ']);
});

it('lets a second ad click replace the first', function () {
	$this->get('/de/kontakt?gclid=Cj0KCQ&utm_campaign=Bildung', fromGoogleAds());
	$this->get('/de?fbclid=IwAR0&utm_source=meta&utm_medium=paid_social', ['Referer' => 'https://l.instagram.com/']);

	expect(session('attribution'))->toMatchArray(['landing' => '/de', 'referrer' => 'l.instagram.com', 'fbclid' => 'IwAR0', 'utm_source' => 'meta'])
		->and(session('attribution'))->not->toHaveKeys(['gclid', 'utm_campaign']);
});

it('takes the same click again for a reload, not for a new visit', function () {
	$this->get('/de/kontakt?gclid=Cj0KCQ', fromGoogleAds());
	$this->get('/de?gclid=Cj0KCQ', ['Referer' => 'https://'.config('site.canonical_host').'/de/kontakt']);

	expect(session('attribution'))->toMatchArray(['landing' => '/de/kontakt', 'referrer' => 'www.google.com']);
});

it('does not take one of our own hosts, or the way back from Stripe, for a referrer', function (string $referrer) {
	$this->get('/de/kontakt', ['Referer' => $referrer])->assertOk();

	expect(session('attribution'))->not->toHaveKey('referrer');
})->with([
	'https://visualisierungs-akademie.ch/de',
	'https://www.visualisierungs-akademie.ch/de',
	'https://3d-software.ch/public/',
	'https://checkout.stripe.com/c/pay/cs_live_a1',
	'not a url',
]);

it('reads nothing but a string out of the URL, and not all of a long one', function () {
	$this->get('/de/kontakt?gclid[]=a&utm_source=%20&utm_campaign='.str_repeat('x', 900))->assertOk();

	expect(session('attribution'))->not->toHaveKeys(['gclid', 'utm_source'])
		->and(mb_strlen(session('attribution.utm_campaign')))->toBe(500);
});

it('sees a visit arrive on a redirect, and not on a file', function () {
	$this->get('/robots.txt?gclid=Cj0KCQ')->assertOk();
	expect(session('attribution'))->toBeNull();

	$this->get('/?gclid=Cj0KCQ', fromGoogleAds())->assertStatus(301);
	expect(session('attribution'))->toMatchArray(['landing' => '/', 'referrer' => 'www.google.com', 'gclid' => 'Cj0KCQ']);
});

/**
 * Both dropped the query until 2026-12-18, so Google's own tags never saw
 * these clicks either: `/?gclid=…` answered `Location: /de` on production.
 */
it('carries an ad click through the root redirect', function () {
	$this->get('/?gclid=Cj0KCQ&utm_source=google')->assertStatus(301)->assertRedirect('/de?gclid=Cj0KCQ&utm_source=google');
	$this->get('/')->assertStatus(301)->assertRedirect('/de');
});

it('carries an ad click, and only that, through the old shop’s redirect', function () {
	$software = 'https://'.config('site.canonical_host').'/de/angebote/software';

	$this->get('https://3d-software.ch/?gclid=Cj0KCQ&utm_source=google&sort=price&PHPSESSID=1')
		->assertStatus(301)
		->assertRedirect($software.'?utm_source=google&gclid=Cj0KCQ');

	$this->get('https://3d-software.ch/?sort=price')->assertRedirect($software);
});

it('copies it onto the checkout a visit ends in', function () {
	$user = User::factory()->create(['email_verified_at' => now()]);
	$event = Event::factory()->for(Course::factory()->create(['fee' => '499.00']))->create(['max_participants' => 10]);

	$this->get('/de/kontakt?gclid=Cj0KCQ&utm_campaign=Bildung', fromGoogleAds());

	$this->actingAs($user)
		->post('/de/checkout/summary', ['items' => [['event' => $event->uuid]], 'total_shown' => '499.00'])
		->assertRedirect('/de/checkout/confirmation');

	expect(Checkout::query()->sole()->attribution)->toMatchArray([
		'landing' => '/de/kontakt',
		'referrer' => 'www.google.com',
		'gclid' => 'Cj0KCQ',
		'utm_campaign' => 'Bildung',
	]);
});

it('copies it onto a licence order, which has no checkout to hold it', function () {
	Storage::fake('documents');
	Mail::fake();

	$user = User::factory()->create(['email_verified_at' => now()]);
	$variant = LicenceVariant::factory()
		->for(LicenceProduct::factory()->create(['title' => ['de' => 'Enscape'], 'publish' => true]), 'product')
		->create(['title' => ['de' => 'Solo'], 'sku' => 'ENS-1001', 'price' => '100.00', 'listed' => true, 'min_quantity' => 1]);

	$this->get('/de?fbclid=IwAR0&utm_source=meta', ['Referer' => 'https://l.instagram.com/']);

	$this->actingAs($user)
		->post('/de/checkout/summary', ['licences' => [['variant' => $variant->uuid, 'quantity' => 1]], 'total_shown' => '108.10'])
		->assertSessionHasNoErrors()
		->assertRedirect();

	expect(Checkout::query()->count())->toBe(0)
		->and(LicenceOrder::query()->sole()->attribution)->toMatchArray(['landing' => '/de', 'fbclid' => 'IwAR0', 'utm_source' => 'meta']);
});

it('copies it onto the account a visit signs up for', function () {
	$this->get('/de/kontakt?gclid=Cj0KCQ', fromGoogleAds());

	$this->post('/de/registration', [
		'gender' => 'female', 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'phone' => '+41 44 000 00 00',
		'street' => 'Limmatstrasse', 'street_no' => '291', 'zip' => '8005', 'city' => 'Zürich', 'country_code' => 'ch',
		'email' => 'ada@example.test', 'email_confirmation' => 'ada@example.test',
		'password' => 'a-long-password', 'password_confirmation' => 'a-long-password', 'accept_tos' => '1',
	])->assertSessionHasNoErrors();

	expect(User::firstWhere('email', 'ada@example.test')->attribution)
		->toMatchArray(['landing' => '/de/kontakt', 'referrer' => 'www.google.com', 'gclid' => 'Cj0KCQ']);
});

it('leaves a booking VIAK makes for somebody without one', function () {
	$user = User::factory()->create(['email_verified_at' => now()]);
	$event = Event::factory()->for(Course::factory()->create(['fee' => '499.00']))->create(['max_participants' => 10]);

	// The admin's own visit came from somewhere as well.
	$this->get('/de/kontakt?gclid=Cj0KCQ', fromGoogleAds());

	$basket = app(PriceBasket::class)->execute([['event' => $event, 'rental' => false]], null, $user);
	$checkout = app(CompleteCheckout::class)->execute($user, $basket);

	expect($checkout->refresh()->attribution)->toBeNull();
});
