<?php

declare(strict_types=1);

use App\Models\User;
use App\Swops\Elis\ElisClient;
use App\Swops\Elis\ElisDeliveryNotice;
use App\Swops\Elis\FakeElisClient;
use App\Swops\Models\SwopsOrder;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Swops\Support\Fixtures;

// «Über eLIS liefern»: the dashboard's first write. The press is the approval and makes the real delivery.

beforeEach(function () {
	Mail::fake();
	Fixtures::manage();
	config(['swops.mode' => 'shadow', 'swops.elis.key' => 'test-key']);
	$this->fake = new FakeElisClient;
	app()->instance(ElisClient::class, $this->fake);
	$this->order = Fixtures::rhinoOrder();
	$this->admin = User::factory()->admin()->create(['email_verified_at' => now()]);
	$this->url = '/software-ops/bestellung/091001/elis';
});

it('sends a guest to the login and delivers nothing', function () {
	$this->post($this->url)->assertRedirect(route('login'));

	expect($this->fake->calls)->toBe([]);
});

it('refuses a signed-in user who is no admin and delivers nothing', function () {
	$this->actingAs(User::factory()->create(['email_verified_at' => now()]))->post($this->url)->assertForbidden();

	expect($this->fake->calls)->toBe([]);
});

it('delivers when an admin presses the button, and says so on the order page', function () {
	$this->actingAs($this->admin)->post($this->url)
		->assertRedirect(route('swops.dashboard.order', '091001'))
		->assertSessionHas('swops_ok', 'Über eLIS geliefert: 2× R90U. McNeel schickt die Lizenz, unsere Hinweis-Mail ist unterwegs.');

	expect($this->fake->calls)->toHaveCount(1)->and($this->order->items[0]->refresh()->dispatched_by)->toBe($this->admin->id);
	Mail::assertQueued(ElisDeliveryNotice::class, 1);

	$this->actingAs($this->admin)->withSession(['swops_ok' => 'Über eLIS geliefert: 2× R90U.'])
		->get('/software-ops/bestellung/091001')->assertSee('Über eLIS geliefert: 2× R90U.');
});

// 013178, 2026-12-18: delivered and ticked by hand a minute before the press, on a page loaded before that.
it('says an order ticked by hand was out already, and that nothing was sent', function () {
	$this->order->items[0]->forceFill(['dispatched_at' => now(), 'dispatched_by' => $this->admin->id])->save();

	$this->actingAs($this->admin)->post($this->url)
		->assertSessionHas('swops_ok', 'War schon geliefert (von Hand abgehakt): 2× R90U. Nichts an eLIS geschickt, keine Hinweis-Mail.');

	expect($this->fake->calls)->toBe([]);
	Mail::assertNothingQueued();
});

it('says a second press on its own delivery sent nothing new', function () {
	$this->actingAs($this->admin)->post($this->url);

	$this->actingAs($this->admin)->post($this->url)
		->assertSessionHas('swops_ok', 'War schon über eLIS geliefert: 2× R90U. Nichts Neues geschickt.');

	expect($this->fake->calls)->toHaveCount(1);
	Mail::assertQueued(ElisDeliveryNotice::class, 1);
});

it('says when our mail did not go out', function () {
	Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));

	$this->actingAs($this->admin)->post($this->url)
		->assertSessionHas('swops_error', 'Über eLIS geliefert: 2× R90U. McNeel schickt die Lizenz, aber unsere Hinweis-Mail ging nicht hinaus: nochmals drücken, um sie zu senden.');

	expect($this->fake->calls)->toHaveCount(1);
});

it('says the next press sent the missing mail, and nothing else', function () {
	$this->actingAs($this->admin)->post($this->url);
	SwopsOrder::where('licence_order_id', $this->order->id)->update(['elis_mail_at' => null]);

	$this->actingAs($this->admin)->post($this->url)
		->assertSessionHas('swops_ok', 'War schon über eLIS geliefert: 2× R90U. Unsere Hinweis-Mail ist jetzt unterwegs.');

	expect($this->fake->calls)->toHaveCount(1);
	Mail::assertQueued(ElisDeliveryNotice::class, 2);
});

it('says why nothing was delivered', function () {
	$this->fake->stock['R90U'] = 1;

	$this->actingAs($this->admin)->post($this->url)
		->assertRedirect(route('swops.dashboard.order', '091001'))
		->assertSessionHas('swops_error', 'Nicht geliefert. Kein Lager: R90U (1)');

	expect($this->fake->calls)->toBe([])->and($this->order->items[0]->refresh()->dispatched_at)->toBeNull();

	$this->actingAs($this->admin)->withSession(['swops_error' => 'Nicht geliefert. Kein Lager: R90U (1)'])
		->get('/software-ops/bestellung/091001')->assertSee('Nicht geliefert. Kein Lager: R90U (1)');
});

it('shows only the code when eLIS refuses the key, never its answer', function () {
	$this->fake->failNext = 'error_security_invalid_api_key';

	$response = $this->actingAs($this->admin)->post($this->url)->assertRedirect();

	expect(session('swops_error'))->toBe('Nicht geliefert. eLIS hat nicht geantwortet, es wurde nichts geliefert: error_security_invalid_api_key')
		->and(json_encode(session()->all()))->not->toContain('API Key');
});

it('does nothing while the eLIS path is off', function () {
	config(['swops.elis.key' => null]);    // no key: the eLIS path is off

	$this->actingAs($this->admin)->post($this->url)->assertSessionHas('swops_error', 'Nicht geliefert. Der eLIS-Weg ist ausgeschaltet');

	expect($this->fake->calls)->toBe([])->and(SwopsOrder::count())->toBe(0);
});

it('answers 404 for an order Software Ops does not manage', function () {
	$this->actingAs($this->admin)->post('/software-ops/bestellung/999999/elis')->assertNotFound();
});

it('does not deliver on a GET', function () {
	$this->actingAs($this->admin)->get($this->url)->assertStatus(405);

	expect($this->fake->calls)->toBe([]);
});

it('needs the form token', function () {
	// the route is in the web group: a POST without the token is refused outside the test environment
	$middleware = app('router')->getRoutes()->getByName('swops.dashboard.elis')->gatherMiddleware();

	expect($middleware)->toContain('web')->toContain('auth')->toContain('role:admin');
});
