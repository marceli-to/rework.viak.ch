<?php

declare(strict_types=1);

use App\Enums\Gender;
use App\Enums\Role;
use App\Http\Middleware\SignOutDeactivated;
use App\Models\Country;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Features;

/**
 * Login, registration and the password screens ([[08-accounts]]).
 *
 * Fortify was installed with chunk 08 and left without views, so every one of
 * these routes was a **500** until the provider bound them — the checkout sits
 * behind `auth`, so this is what unblocks it ([[09-public-site]]).
 *
 * The forms are legacy's, field for field. What is asserted here is the part
 * that is not layout: that the routes render, that a registration produces the
 * user legacy's would, and that the two rules legacy got wrong are right.
 */
beforeEach(function () {
	Country::firstOrCreate(['code' => 'ch'], ['name' => 'Schweiz', 'order' => 1]);
});

function registration(array $overrides = []): array
{
	return [
		'gender' => Gender::Female->value,
		'first_name' => 'Ada',
		'last_name' => 'Lovelace',
		'phone' => '+41 44 000 00 00',
		'street' => 'Bahnhofstrasse',
		'street_no' => '1',
		'zip' => '8001',
		'city' => 'Zürich',
		'country_code' => 'ch',
		'email' => 'ada@example.test',
		'email_confirmation' => 'ada@example.test',
		'password' => 'a-long-enough-password',
		'password_confirmation' => 'a-long-enough-password',
		'accept_tos' => '1',
		...$overrides,
	];
}

/**
 * **At legacy's URLs, not Fortify's.** The live site registers at
 * `/de/registration` and resets at `/password/reset`; Fortify would serve both
 * somewhere else, and `config/fortify.php`'s `paths` moves them.
 */
it('renders every screen at the URL the live site uses', function (string $url) {
	$this->get($url)->assertOk();
})->with(['/login', '/de/registration', '/password/reset']);

/** Indexable on the live site until the audit of 2026-12-16, under the default description. */
it('keeps the sign-in screens and the basket out of search engines', function (string $url) {
	$this->get($url)->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
})->with(['/login', '/de/registration', '/password/reset', '/de/checkout/basket']);

it('leaves a public page indexable', function () {
	$this->get('/de/kontakt')->assertOk()->assertDontSee('name="robots"', false);
});

it('keeps legacy’s redirect from the unprefixed register URL', function () {
	$this->get('/register')->assertRedirect('/de/registration');
});

it('does not answer on Fortify’s own paths, which the live site never had', function (string $url) {
	$this->get($url)->assertNotFound();
})->with(['/forgot-password', '/reset-password/some-token']);

it('signs an existing student in and sends them home', function () {
	$user = User::factory()->create(['email' => 'kundin@example.test', 'password' => Hash::make('the-right-password')]);

	$this->post('/login', ['email' => 'kundin@example.test', 'password' => 'the-right-password'])
		->assertRedirect('/de');

	expect(auth()->id())->toBe($user->id);
});

/** The message is German, not the `auth.failed` key — `lang/de/auth.php` is legacy's. */
it('refuses a wrong password in German, without saying which half was wrong', function () {
	User::factory()->create(['email' => 'kundin@example.test', 'password' => Hash::make('the-right-password')]);

	$this->from('/login')
		->post('/login', ['email' => 'kundin@example.test', 'password' => 'nope'])
		->assertRedirect('/login')
		->assertSessionHasErrors([
			'email' => 'Diese Kombination aus Zugangsdaten wurde nicht in unserer Datenbank gefunden.',
		]);

	expect(auth()->check())->toBeFalse();
});

it('registers a student with every field legacy asks for', function () {
	$this->post('/de/registration', registration())->assertRedirect('/de');

	$user = User::firstWhere('email', 'ada@example.test');

	expect($user)->not->toBeNull()
		->and($user->name)->toBe('Ada Lovelace')
		->and($user->gender)->toBe(Gender::Female)
		->and($user->zip)->toBe('8001')
		->and($user->country_code)->toBe('ch')
		->and($user->subscribe_newsletter)->toBeFalse();

	// Everyone who signs up here is a customer, which takes no role.
	expect($user->roles())->toBeEmpty();
});

/**
 * `MustVerifyEmail` is on the model, and legacy signs a new account in while
 * leaving `email_verified_at` null and enforcing nothing.
 */
it('leaves a new account unverified', function () {
	$this->post('/de/registration', registration());

	expect(User::firstWhere('email', 'ada@example.test')->email_verified_at)->toBeNull();
});

it('will not take a mistyped email confirmation', function () {
	$this->from('/de/registration')
		->post('/de/registration', registration(['email_confirmation' => 'adaa@example.test']))
		->assertSessionHasErrors('email');

	expect(User::where('email', 'ada@example.test')->exists())->toBeFalse();
});

it('requires the terms', function () {
	$this->from('/de/registration')->post('/de/registration', registration(['accept_tos' => null]))
		->assertSessionHasErrors('accept_tos');

	expect(User::where('email', 'ada@example.test')->exists())->toBeFalse();
});

/**
 * Legacy has none at all, and one account-takeover hole is already on record.
 *
 * The sixth attempt is a bare **429**, not a redirect carrying
 * `auth.throttle` — Fortify throttles through route middleware rather than
 * through the validator, so legacy's German throttle message never gets a
 * chance to render. Worth a friendly 429 view; noted in `Open-Questions.md`.
 */
it('rate limits login attempts after five, back on the form with the wait in German', function () {
	User::factory()->create(['email' => 'kundin@example.test', 'password' => Hash::make('the-right-password')]);

	// The clock stands still, so the wait reads a whole minute. Since Fortify
	// 1.45 a failed login takes 200 ms whatever the reason (its `Timebox`, so
	// the time taken does not say whether the account exists): five of them
	// are a second, and the message counted down to 59 (2026-12-18).
	$this->freezeTime();

	foreach (range(1, 5) as $attempt) {
		$this->from('/login')
			->post('/login', ['email' => 'kundin@example.test', 'password' => 'nope'])
			->assertRedirect('/login');
	}

	$this->from('/login')
		->post('/login', ['email' => 'kundin@example.test', 'password' => 'the-right-password'])
		->assertRedirect('/login')
		->assertSessionHasErrors(['email' => 'Zu viele Loginversuche. Versuche es bitte in 60 Sekunden nochmal.'])
		->assertSessionHasInput('email', 'kundin@example.test');
	$this->assertGuest();

	$this->postJson('/login', ['email' => 'kundin@example.test', 'password' => 'nope'])->assertStatus(429);
});

it('keeps two-factor and passkeys off, as the live site has neither', function () {
	expect(config('fortify.features'))
		->not->toContain(Features::twoFactorAuthentication())
		->and(collect(config('fortify.features'))->flatten()->all())
		->not->toContain('two-factor-authentication');

	$this->get('/two-factor-challenge')->assertNotFound();
});

it('writes no role_user row at registration: a customer has no role', function () {
	$this->post('/de/registration', registration());

	$user = User::firstWhere('email', 'ada@example.test');

	expect(DB::table('role_user')->where('user_id', $user->id)->count())->toBe(0);
});

/**
 * **The `guest` middleware ignores `fortify.home`.** It hunts for a route named
 * `dashboard` (`RedirectIfAuthenticated::defaultRedirectUri()`) and this app has
 * one — the SPA shell — so a signed-in student who opened `/login` was thrown
 * into the admin dashboard, which then landed on `/dashboard/termine`.
 */
it('sends a signed-in student away from the login page to the public site', function () {
    $student = User::factory()->create();

    $this->actingAs($student)->get('/login')->assertRedirect('/de');
    $this->actingAs($student)->get('/de/registration')->assertRedirect('/de');
});

it('sends signed-in staff to the dashboard instead', function () {
    $admin = User::factory()->create();
    DB::table('role_user')->insert(['user_id' => $admin->id, 'role' => Role::Admin->value]);

    $this->actingAs($admin)->get('/login')->assertRedirect('/dashboard');
});

it('lands a student on the public site after logging in, and staff on the dashboard', function () {
    $student = User::factory()->create(['password' => Hash::make('pw-for-the-student')]);

    $this->post('/login', ['email' => $student->email, 'password' => 'pw-for-the-student'])
        ->assertRedirect('/de');

    auth()->logout();

    $admin = User::factory()->create(['password' => Hash::make('pw-for-the-admin')]);
    DB::table('role_user')->insert(['user_id' => $admin->id, 'role' => Role::Admin->value]);

    $this->post('/login', ['email' => $admin->email, 'password' => 'pw-for-the-admin'])
        ->assertRedirect('/dashboard');
});

/** What carries a guest back to the checkout step that bounced them. */
it('returns to the page that asked for the login', function () {
    $student = User::factory()->create(['password' => Hash::make('pw-for-the-student')]);

    $this->withSession(['url.intended' => '/de/checkout/basket'])
        ->post('/login', ['email' => $student->email, 'password' => 'pw-for-the-student'])
        ->assertRedirect('/de/checkout/basket');
});

/**
 * Three parity defects found on 2026-09-22 while building the portal's profile
 * form, which is this form's twin — and all three confirmed on the live
 * `/de/registration`, which is public ([[09-public-site]]).
 *
 * The gender labels are the one worth pinning. *Frau / Herr / Divers* is
 * defensible as copy — the field exists for the salutation on an invoice
 * ([[Gender]]) — but it was neither measured nor recorded, and the portal's own
 * form would have disagreed with it. Both read `Gender::label()` now.
 */
it('offers the three gender labels production serves, from one place', function () {
	$this->get('/de/registration')
		->assertOk()
		->assertSee('männlich')
		->assertSee('weiblich')
		->assertSee('andere')
		->assertDontSee('Divers');
});

it('splits street/number and zip/city in half, as production does', function () {
	$html = $this->get('/de/registration')->assertOk()->getContent();

	// `span-6` twice, not 9/3 and not 4/8 — 329px each of the 1068 column.
	expect(substr_count($html, 'sm:col-span-6'))->toBe(4)
		->and($html)->not->toContain('sm:col-span-9')
		->and($html)->not->toContain('sm:col-span-3');
});

/**
 * A deactivated address is not reopened by registering again (Marcel,
 * 2026-09-29): the person is told to get in touch, and an admin reactivates.
 */
it('tells a deactivated address to get in touch instead of registering it again', function () {
	User::factory()->create(['email' => 'ada@example.test', 'deactivated_at' => now()]);

	$this->post('/de/registration', registration())
		->assertSessionHasErrors(['email' => SignOutDeactivated::MESSAGE]);

	expect(User::where('email', 'ada@example.test')->count())->toBe(1);
	$this->assertGuest();
});

/**
 * Submitting the reset form was a 500 until go-live night (2026-12-14): the
 * link and the form worked, but no `ResetsUserPasswords` was bound.
 */
it('sets a new password from the reset link', function () {
	$user = User::factory()->create(['email' => 'kundin@example.test', 'password' => Hash::make('the-old-password')]);
	$token = Password::broker()->createToken($user);

	$this->post('/password/reset', [
		'token' => $token,
		'email' => 'kundin@example.test',
		'password' => 'the-new-password',
		'password_confirmation' => 'the-new-password',
	])->assertRedirect()->assertSessionHasNoErrors();

	expect(Hash::check('the-new-password', $user->fresh()->password))->toBeTrue();
});

it('refuses two different new passwords in German', function () {
	$user = User::factory()->create(['email' => 'kundin@example.test']);

	$this->post('/password/reset', [
		'token' => Password::broker()->createToken($user),
		'email' => 'kundin@example.test',
		'password' => 'the-new-password',
		'password_confirmation' => 'another-password',
	])->assertSessionHasErrors(['password' => 'Die beiden Passwörter stimmen nicht überein.']);
});

/** `sign_up` for Google ([[RegisterResponse]], [[19-conversion-tracking]]): on the page the registration lands on. */
it('counts a registration as a sign-up on the page it lands on, once', function () {
	$this->post('/de/registration', registration())->assertRedirect('/de');

	$this->get('/de')->assertSee('"event":"sign_up","method":"email"', false);
	$this->get('/de')->assertDontSee('sign_up', false);
});
