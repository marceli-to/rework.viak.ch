<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Mail\TwoFactorSetupLinkMail;
use App\Models\TrustedBrowser;
use App\Models\User;
use App\Support\TrustedBrowsers;
use App\Support\TwoFactorSetupLink;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two-factor sign-in for admins (TASK-9, [[21-security]], *Two-factor for
 * admins*): the code at sign-in, the trusted browser, the recovery codes, the
 * switch date and the mailed setup for an admin whose role rests.
 */
function totp(string $secret = UserFactory::TWO_FACTOR_SECRET): string
{
	return app(Google2FA::class)->getCurrentOtp($secret);
}

function signIn(User $user): TestResponse
{
	return test()->post('/login', ['email' => $user->email, 'password' => 'password']);
}

/** A trusted browser row for the account, and the cookie value that names it. */
function trustedToken(User $user, int $daysLeft = 30): string
{
	$token = Str::random(64);
	$user->trustedBrowsers()->create([
		'token_hash' => hash('sha256', $token),
		'label' => 'Testbrowser',
		'last_used_at' => now(),
		'expires_at' => now()->addDays($daysLeft),
	]);

	return $token;
}

beforeEach(function () {
	config(['security.two_factor.required_from' => null]);
});

// --- The code at sign-in -------------------------------------------------

it('signs an account without a second factor in with the password alone', function () {
	$admin = User::factory()->admin()->create();

	signIn($admin)->assertRedirect(route('dashboard'));
	$this->assertAuthenticatedAs($admin);
});

it('asks an account with a second factor for its code, and signs in only with it', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();

	signIn($admin)->assertRedirect(route('two-factor.login'));
	$this->assertGuest();
	$this->get('/login/code')->assertOk()->assertSee('Code eingeben');

	$this->post('/login/code', ['code' => '000000'])
		->assertRedirect(route('two-factor.login'))
		->assertSessionHasErrors('code');
	$this->assertGuest();

	$this->post('/login/code', ['code' => totp()])->assertRedirect(route('dashboard'));
	$this->assertAuthenticatedAs($admin);
});

it('does not ask for a code where the setup was never confirmed', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create(['two_factor_confirmed_at' => null]);

	signIn($admin)->assertRedirect(route('dashboard'));
});

it('sends the code page back to the login without a password first', function () {
	$this->get('/login/code')->assertRedirect(route('login'));
});

it('takes each recovery code once', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();

	signIn($admin);
	$this->post('/login/code', ['recovery_code' => UserFactory::RECOVERY_CODES[0]])->assertRedirect(route('dashboard'));
	$this->assertAuthenticatedAs($admin);

	$this->post('/logout');
	signIn($admin);
	$this->post('/login/code', ['recovery_code' => UserFactory::RECOVERY_CODES[0]])->assertSessionHasErrors('recovery_code');
	$this->assertGuest();

	expect($admin->fresh()->recoveryCodes())->not->toContain(UserFactory::RECOVERY_CODES[0])
		->toHaveCount(2);
});

it('limits the code to five tries a minute for the account', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();
	signIn($admin);

	foreach (range(1, 5) as $try) {
		$this->post('/login/code', ['code' => '000000'])->assertRedirect();
	}

	$this->post('/login/code', ['code' => totp()])->assertTooManyRequests();
	$this->assertGuest();
});

// --- The trusted browser --------------------------------------------------

it('trusts the browser for 30 days after a correct code', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();
	signIn($admin);

	$response = $this->post('/login/code', ['code' => totp()]);

	$cookie = $response->getCookie(TrustedBrowsers::COOKIE);
	$browser = $admin->trustedBrowsers()->sole();

	expect($cookie)->not->toBeNull()
		->and($cookie->isHttpOnly())->toBeTrue()
		->and(hash('sha256', $cookie->getValue()))->toBe($browser->token_hash)
		->and($browser->expires_at->isSameDay(now()->addDays(30)))->toBeTrue();
});

it('signs a trusted browser in with the password alone', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();
	$token = trustedToken($admin);

	$this->withCookie(TrustedBrowsers::COOKIE, $token);
	signIn($admin)->assertRedirect(route('dashboard'));

	$this->assertAuthenticatedAs($admin);
});

it('still asks on a browser whose trust ran out, or that was trusted for another account', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();
	$expired = trustedToken($admin, daysLeft: -1);
	$othersToken = trustedToken(User::factory()->admin()->withTwoFactor()->create());

	$this->withCookie(TrustedBrowsers::COOKIE, $expired);
	signIn($admin)->assertRedirect(route('two-factor.login'));

	$this->withCookie(TrustedBrowsers::COOKIE, $othersToken);
	signIn($admin)->assertRedirect(route('two-factor.login'));

	$this->assertGuest();
});

it('still wants the password on a trusted browser', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();

	$this->withCookie(TrustedBrowsers::COOKIE, trustedToken($admin));
	$this->post('/login', ['email' => $admin->email, 'password' => 'wrong-password'])->assertSessionHasErrors('email');

	$this->assertGuest();
});

it('forgets every trusted browser on a new password or a second factor changed', function (Closure $change) {
	$admin = User::factory()->admin()->withTwoFactor()->create();
	trustedToken($admin);
	trustedToken($admin);

	$change($admin);

	expect(TrustedBrowser::query()->where('user_id', $admin->id)->count())->toBe(0);
})->with([
	'password' => [fn (User $user) => $user->forceFill(['password' => 'ein-ganz-neues-passwort'])->save()],
	'switched off' => [fn (User $user) => $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save()],
]);

// --- Staying signed in on a trusted browser --------------------------------

function recallerName(): string
{
	return Auth::guard('web')->getRecallerName();
}

/** The value of Laravel's remember cookie for the account, as its login sets it. */
function recaller(User $user): string
{
	$user->forceFill(['remember_token' => Str::random(60)])->save();

	return $user->id.'|'.$user->remember_token.'|'.$user->password;
}

it('remembers the sign-in of an account with a second factor, for as long as the browser is trusted', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();
	signIn($admin);

	$cookie = $this->post('/login/code', ['code' => totp()])->getCookie(recallerName());

	expect($cookie)->not->toBeNull()
		->and(abs($cookie->getExpiresTime() - now()->addDays(30)->getTimestamp()))->toBeLessThan(60);
});

it('remembers a password-only sign-in on a trusted browser too', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();
	$this->withCookie(TrustedBrowsers::COOKIE, trustedToken($admin));

	expect(signIn($admin)->getCookie(recallerName()))->not->toBeNull();
});

it('remembers nobody without a second factor', function () {
	$customer = User::factory()->create();

	$response = signIn($customer);

	$this->assertAuthenticatedAs($customer);
	expect($response->getCookie(recallerName()))->toBeNull();
});

it('keeps a remembered browser signed in where it is trusted', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();

	$this->withCookie(recallerName(), recaller($admin))
		->withCookie(TrustedBrowsers::COOKIE, trustedToken($admin))
		->get('/dashboard')
		->assertOk();

	$this->assertAuthenticatedAs($admin);
});

it('signs a remembered browser out where it is not trusted', function (Closure $trust) {
	$admin = User::factory()->admin()->withTwoFactor()->create();
	$token = $trust($admin);

	$request = $this->withCookie(recallerName(), recaller($admin));
	if ($token !== null) {
		$request->withCookie(TrustedBrowsers::COOKIE, $token);
	}

	$response = $request->get('/dashboard')->assertRedirect(route('login'));

	$this->assertGuest();
	expect($response->getCookie(recallerName())?->getExpiresTime())->toBeLessThan(time());
})->with([
	'never trusted' => [fn (User $user) => null],
	'trust ran out' => [fn (User $user) => trustedToken($user, daysLeft: -1)],
	'forgotten in the profile' => [function (User $user) {
		$token = trustedToken($user);
		$user->trustedBrowsers()->delete();

		return $token;
	}],
	'trusted for another account' => [fn (User $user) => trustedToken(User::factory()->admin()->withTwoFactor()->create())],
	'second factor switched off since' => [function (User $user) {
		$token = trustedToken($user);
		$user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();

		return $token;
	}],
]);

it('signs an open session out at its next request once its browser is forgotten', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();
	$this->actingAs($admin)->withCookie(TrustedBrowsers::COOKIE, trustedToken($admin));
	$this->get('/dashboard')->assertOk();

	$admin->trustedBrowsers()->delete();

	$this->get('/dashboard')->assertRedirect(route('login'));
	$this->assertGuest();
});

it('leaves a public page to a signed-out browser rather than sending it to the login', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();

	$this->withCookie(recallerName(), recaller($admin))->get('/de')->assertOk();

	$this->assertGuest();
});

it('holds the same on the dashboard API, whose first request is often the one that finds the session gone', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();
	$recaller = recaller($admin);
	$token = trustedToken($admin);
	$stateful = ['Referer' => config('app.url').'/dashboard', 'Accept' => 'application/json'];

	$this->withCookie(recallerName(), $recaller)
		->get('/api/admin/profile/two-factor', $stateful)
		->assertUnauthorized();

	Auth::forgetGuards();
	$this->flushSession();

	$this->withCookie(recallerName(), $recaller)
		->withCookie(TrustedBrowsers::COOKIE, $token)
		->get('/api/admin/profile/two-factor', $stateful)
		->assertOk();
});

// --- The switch date --------------------------------------------------------

it('keeps an admin without a second factor an admin until the date', function () {
	config(['security.two_factor.required_from' => now()->addDay()->format('Y-m-d')]);
	$admin = User::factory()->admin()->create();

	expect($admin->isAdmin())->toBeTrue()->and($admin->adminRightsRest())->toBeFalse();
	$this->actingAs($admin)->getJson('/api/admin/profile')->assertOk();
});

it('lets the role rest from the date on, for an admin without a second factor only', function () {
	config(['security.two_factor.required_from' => now()->format('Y-m-d')]);
	$resting = User::factory()->admin()->expert()->create();
	$ready = User::factory()->admin()->withTwoFactor()->create();

	expect($resting->adminRightsRest())->toBeTrue()
		->and($resting->isAdmin())->toBeFalse()
		->and($resting->holdsRole(Role::Admin))->toBeTrue()
		->and($resting->isExpert())->toBeTrue()
		->and($ready->isAdmin())->toBeTrue();

	$this->actingAs($resting)->getJson('/api/admin/profile')->assertForbidden();
	$this->get('/dashboard')->assertRedirect(route('two-factor.required'));
});

it('sends an admin whose role rests from the sign-in to the page that mails the link', function () {
	Mail::fake();
	config(['security.two_factor.required_from' => now()->subDay()->format('Y-m-d')]);
	$admin = User::factory()->admin()->create();

	$this->get('/dashboard');
	signIn($admin)->assertRedirect(route('two-factor.required'));

	$this->get('/zwei-faktor')->assertOk()->assertSee('ruhen')->assertSee($admin->email);
	Mail::assertQueued(TwoFactorSetupLinkMail::class, fn ($mail) => $mail->hasTo($admin->email));

	// A second visit within two minutes sends nothing more.
	$this->get('/zwei-faktor')->assertOk();
	Mail::assertQueuedCount(1);
});

it('shows the page only to an admin whose role rests', function () {
	$this->actingAs(User::factory()->admin()->create())->get('/zwei-faktor')->assertRedirect(route('dashboard'));
});

// --- The mailed setup -------------------------------------------------------

it('sets up the second factor through the link, and gives the rights back at once', function () {
	config(['security.two_factor.required_from' => now()->format('Y-m-d')]);
	$admin = User::factory()->admin()->create();
	$this->actingAs($admin);

	$page = $this->get(TwoFactorSetupLink::url($admin))->assertOk()->assertSee('<svg', false);
	$secret = $page->viewData('secret');

	$done = $this->post('/zwei-faktor/einrichten', ['code' => totp($secret)])->assertOk()->assertSee('Wiederherstellungscodes');
	// The browser keeps the cookie the setup trusted it with ([[RequireTrustedBrowser]]).
	$this->withUnencryptedCookie(TrustedBrowsers::COOKIE, $done->getCookie(TrustedBrowsers::COOKIE, decrypt: false)->getValue());

	$admin->refresh();
	expect($admin->hasTwoFactor())->toBeTrue()
		->and($admin->isAdmin())->toBeTrue()
		->and($done->viewData('codes'))->toHaveCount(8)
		->and($admin->trustedBrowsers()->count())->toBe(1);

	$this->get(TwoFactorSetupLink::url($admin))->assertRedirect(route('dashboard'));
});

it('keeps the secret across a reload of the link, and refuses a wrong code', function () {
	config(['security.two_factor.required_from' => now()->format('Y-m-d')]);
	$admin = User::factory()->admin()->create();
	$this->actingAs($admin);
	$url = TwoFactorSetupLink::url($admin);

	$first = $this->get($url)->viewData('secret');
	expect($this->get($url)->viewData('secret'))->toBe($first);

	$this->post('/zwei-faktor/einrichten', ['code' => '000000'])->assertSessionHasErrors('code');
	expect($admin->fresh()->hasTwoFactor())->toBeFalse();
});

it('wants password and mailbox: no setup without the link, nor with another account’s', function () {
	config(['security.two_factor.required_from' => now()->format('Y-m-d')]);
	$admin = User::factory()->admin()->create();
	$other = User::factory()->admin()->create();

	// The password alone: signed in, no link.
	$this->actingAs($admin)->post('/zwei-faktor/einrichten', ['code' => '123456'])->assertForbidden();
	$this->get(route('two-factor.setup', ['account' => $admin->uuid]))->assertForbidden();

	// Another account's link.
	$this->get(TwoFactorSetupLink::url($other))->assertForbidden();

	// The link alone: not signed in.
	auth()->logout();
	$this->get(TwoFactorSetupLink::url($admin))->assertRedirect(route('login'));
});

it('lets the link run out after an hour', function () {
	$admin = User::factory()->admin()->create();
	$url = TwoFactorSetupLink::url($admin);

	$this->travel(61)->minutes();

	$this->actingAs($admin)->get($url)->assertForbidden();
});

it('keeps Fortify’s own setup routes away, which would want the password alone', function (string $method, string $uri) {
	$this->actingAs(User::factory()->admin()->create())->json($method, $uri)->assertNotFound();
})->with([
	['POST', '/user/two-factor-authentication'],
	['POST', '/user/confirmed-two-factor-authentication'],
	['GET', '/user/two-factor-recovery-codes'],
	['GET', '/user/two-factor-secret-key'],
	['DELETE', '/user/two-factor-authentication'],
]);

it('loads no Tag Manager on the pages that show the key or the codes', function () {
	config(['services.gtm.id' => 'GTM-M3L7WVP', 'security.two_factor.required_from' => now()->format('Y-m-d')]);
	app()->detectEnvironment(fn () => 'production');
	$admin = User::factory()->admin()->create();
	$this->actingAs($admin);

	$setup = $this->get(TwoFactorSetupLink::url($admin))->assertOk()->assertDontSee('googletagmanager.com', false);
	// Outside `testing` the CSRF check runs again; the token is not what this is about.
	$this->withoutMiddleware(PreventRequestForgery::class)
		->post('/zwei-faktor/einrichten', ['code' => totp($setup->viewData('secret'))])
		->assertOk()
		->assertDontSee('googletagmanager.com', false);

	// The page that only says the rights rest is an ordinary one.
	$this->actingAs(User::factory()->admin()->create())->get('/zwei-faktor')->assertSee('googletagmanager.com', false);

	app()->detectEnvironment(fn () => 'testing');
});

it('names a trusted browser by browser and system, not by its user agent', function (string $agent, string $label) {
	expect(TrustedBrowsers::label($agent))->toBe($label);
})->with([
	['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36', 'Chrome auf Windows'],
	['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0', 'Edge auf Windows'],
	['Mozilla/5.0 (Macintosh; Intel Mac OS X 14_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15', 'Safari auf macOS'],
	['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1', 'Safari auf iOS'],
	['Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0', 'Firefox auf Linux'],
	['', 'Unbekannter Browser'],
]);
