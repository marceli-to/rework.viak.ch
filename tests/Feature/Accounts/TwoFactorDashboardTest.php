<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Mcp\McpAccess;
use App\Support\TrustedBrowsers;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two-factor on *Mein Profil*, the MCP tokens behind a code, and the mark in
 * the customer list (TASK-9, [[TwoFactorController]], [[McpTokenController]]).
 */
function currentCode(string $secret = UserFactory::TWO_FACTOR_SECRET): string
{
	return app(Google2FA::class)->getCurrentOtp($secret);
}

beforeEach(function () {
	config(['security.two_factor.required_from' => null]);

	// `/mcp` reads Passport's keys even for a personal token (McpOAuthTest makes them too).
	if (! file_exists(storage_path('oauth-private.key'))) {
		Artisan::call('passport:keys');
	}
});

it('sets up a second factor from the profile, with the first code confirming it', function () {
	$admin = User::factory()->admin()->create();
	$this->actingAs($admin);

	$this->getJson('/api/admin/profile/two-factor')->assertOk()->assertJsonPath('data.enabled', false);

	$started = $this->postJson('/api/admin/profile/two-factor')->assertOk();
	expect($started->json('data.qr_code'))->toContain('<svg')
		->and($admin->fresh()->hasTwoFactor())->toBeFalse();

	$this->postJson('/api/admin/profile/two-factor/confirm', ['code' => '000000'])->assertJsonValidationErrors('code');

	$confirmed = $this->postJson('/api/admin/profile/two-factor/confirm', ['code' => currentCode($started->json('data.secret'))])
		->assertOk()
		->assertJsonPath('data.enabled', true);

	expect($confirmed->json('data.recovery_codes'))->toHaveCount(8)
		->and($confirmed->getCookie(TrustedBrowsers::COOKIE, decrypt: false))->not->toBeNull()
		->and($admin->fresh()->hasTwoFactor())->toBeTrue();

	// Shown once: the status does not carry them.
	expect($this->getJson('/api/admin/profile/two-factor')->json('data'))->not->toHaveKey('recovery_codes');
	$this->postJson('/api/admin/profile/two-factor')->assertStatus(409);
});

it('says the date VIAK named', function () {
	config(['security.two_factor.required_from' => '2026-12-23']);

	$this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/profile/two-factor')
		->assertJsonPath('data.required_from', '23.12.2026');
});

it('asks a current code to switch it off or to make new recovery codes', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();
	$this->actingAs($admin);

	$this->deleteJson('/api/admin/profile/two-factor')->assertJsonValidationErrors('code');
	$this->postJson('/api/admin/profile/two-factor/recovery-codes', ['code' => '000000'])->assertJsonValidationErrors('code');

	$new = $this->postJson('/api/admin/profile/two-factor/recovery-codes', ['code' => currentCode()])->assertOk();
	expect($new->json('data.recovery_codes'))->toHaveCount(8)->not->toContain(UserFactory::RECOVERY_CODES[0]);
});

it('switches it off with a code', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();

	$this->actingAs($admin)->deleteJson('/api/admin/profile/two-factor', ['code' => currentCode()])->assertNoContent();

	expect($admin->fresh()->hasTwoFactor())->toBeFalse();
});

it('lists the trusted browsers and forgets one or all, the account’s own only', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();
	$make = fn (User $user) => $user->trustedBrowsers()->create([
		'token_hash' => hash('sha256', Str::random(64)), 'label' => 'Firefox', 'last_used_at' => now(), 'expires_at' => now()->addDays(30),
	]);
	$one = $make($admin);
	$make($admin);
	$others = $make(User::factory()->admin()->create());
	$this->actingAs($admin);

	$this->getJson('/api/admin/profile/two-factor')->assertJsonCount(2, 'data.trusted_browsers');

	$this->deleteJson("/api/admin/profile/trusted-browsers/{$others->id}")->assertNotFound();
	$this->deleteJson("/api/admin/profile/trusted-browsers/{$one->id}")->assertNoContent();
	expect($admin->trustedBrowsers()->count())->toBe(1);

	$this->deleteJson('/api/admin/profile/trusted-browsers')->assertNoContent();
	expect($admin->trustedBrowsers()->count())->toBe(0)
		->and($others->fresh())->not->toBeNull();
});

it('keeps all of it to admins', function () {
	$this->actingAs(User::factory()->create())->getJson('/api/admin/profile/two-factor')->assertForbidden();
});

// --- MCP tokens -----------------------------------------------------------------

it('makes a personal MCP token only after a code, and for 90 days', function () {
	$withoutFactor = User::factory()->admin()->create();
	$this->actingAs($withoutFactor)->postJson('/api/admin/profile/mcp-tokens', ['name' => 'Laptop', 'code' => '123456'])
		->assertJsonValidationErrors('code');

	$admin = User::factory()->admin()->withTwoFactor()->create();
	$this->actingAs($admin);

	$this->postJson('/api/admin/profile/mcp-tokens', ['name' => 'Laptop'])->assertJsonValidationErrors('code');
	$this->postJson('/api/admin/profile/mcp-tokens', ['name' => 'Laptop', 'code' => '000000'])->assertJsonValidationErrors('code');

	$this->postJson('/api/admin/profile/mcp-tokens', ['name' => 'Laptop', 'code' => currentCode()])
		->assertCreated()
		->assertJsonPath('data.expires_at', now()->addDays(90)->format('d.m.Y'));

	expect($admin->tokens()->sole()->expires_at->isSameDay(now()->addDays(90)))->toBeTrue();
});

it('ends a token made before, without an end, 90 days after the date', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();
	$token = $admin->createToken('alt', [McpAccess::ABILITY])->accessToken;

	expect(McpAccess::expiresAt($token))->toBeNull();

	config(['security.two_factor.required_from' => '2026-12-23']);
	expect(McpAccess::expiresAt($token)->format('Y-m-d'))->toBe('2027-03-23');
});

it('refuses a token past its end at /mcp', function () {
	$admin = User::factory()->admin()->withTwoFactor()->create();
	$plain = $admin->createToken('alt', [McpAccess::ABILITY])->plainTextToken;
	config(['security.two_factor.required_from' => now()->subDays(91)->format('Y-m-d')]);

	$this->withToken($plain)
		->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
		->assertUnauthorized();
});

it('refuses the token of an admin whose role rests', function () {
	$admin = User::factory()->admin()->create();
	$plain = $admin->createToken('alt', [McpAccess::ABILITY])->plainTextToken;
	config(['security.two_factor.required_from' => now()->format('Y-m-d')]);

	$this->withToken($plain)
		->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
		->assertUnauthorized();
});

// --- The customer list ------------------------------------------------------------

it('marks in the customer list whether an admin has a second factor', function () {
	$with = User::factory()->admin()->withTwoFactor()->create(['last_name' => 'Aaa']);
	$without = User::factory()->admin()->create(['last_name' => 'Bbb']);
	$customer = User::factory()->create(['last_name' => 'Ccc']);

	$rows = collect($this->actingAs($with)->getJson('/api/admin/customers')->assertOk()->json('data'))->keyBy('uuid');

	expect($rows[$with->uuid]['two_factor'])->toBeTrue()
		->and($rows[$without->uuid]['two_factor'])->toBeFalse()
		->and($rows[$customer->uuid]['two_factor'])->toBeNull();
});
