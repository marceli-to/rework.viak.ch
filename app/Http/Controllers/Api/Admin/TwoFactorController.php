<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\TrustedBrowser;
use App\Models\User;
use App\Support\TrustedBrowsers;
use App\Support\TwoFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Fortify;

/**
 * *Zwei-Faktor-Anmeldung* on *Mein Profil* ([[21-security]], *Two-factor for
 * admins*; [[TwoFactor]]).
 *
 * For an admin whose rights hold: before the switch date, or with a factor
 * already. An admin whose role rests cannot reach this (`role:admin`) and sets
 * up through the mailed link instead ([[TwoFactorSetupController]]).
 *
 * **Changing a factor that exists asks for a current code**, not the
 * password: switching it off and a new set of recovery codes. The session got
 * here through the code or a trusted browser, and the password alone is what
 * two-factor exists not to trust.
 *
 * The trusted browsers are listed here too, and forgotten one by one or all
 * at once ([[TrustedBrowsers]]).
 */
class TwoFactorController extends Controller
{
	private const WRONG_CODE = 'Dieser Code gilt nicht. Gib den aktuellen Code aus Deiner App ein.';

	public function show(Request $request): JsonResponse
	{
		return $this->answer($request);
	}

	/** Starts a setup: a new secret, its QR code and its key. Nothing is asked at sign-in until a code confirms it. */
	public function store(Request $request, EnableTwoFactorAuthentication $enable): JsonResponse
	{
		$user = $request->user();

		abort_if($user->hasTwoFactor(), 409, 'Die Zwei-Faktor-Anmeldung ist schon eingerichtet.');

		$enable($user, force: true);

		return response()->json(['data' => [
			'qr_code' => $user->twoFactorQrCodeSvg(),
			'secret' => Fortify::currentEncrypter()->decrypt($user->two_factor_secret),
		]]);
	}

	/** The first code: confirms the setup, trusts this browser, and gives the recovery codes, once. */
	public function confirm(Request $request): JsonResponse
	{
		$user = $request->user();

		abort_if($user->hasTwoFactor(), 409, 'Die Zwei-Faktor-Anmeldung ist schon eingerichtet.');
		abort_if(empty($user->two_factor_secret), 409, 'Starte die Einrichtung zuerst.');

		$this->requireCode($request, $user);

		$user->forceFill(['two_factor_confirmed_at' => now()])->save();
		TwoFactorAuthenticationConfirmed::dispatch($user);

		$cookie = TrustedBrowsers::trust($request, $user);

		return $this->answer($request, ['recovery_codes' => $user->recoveryCodes()])->withCookie($cookie);
	}

	/** A new set of recovery codes, the old ones void; shown once. */
	public function recoveryCodes(Request $request, GenerateNewRecoveryCodes $generate): JsonResponse
	{
		$user = $request->user();

		abort_unless($user->hasTwoFactor(), 409, 'Die Zwei-Faktor-Anmeldung ist nicht eingerichtet.');

		$this->requireCode($request, $user);
		$generate($user);

		return $this->answer($request, ['recovery_codes' => $user->fresh()->recoveryCodes()]);
	}

	/**
	 * Switches it off. **From the switch date on, an admin's rights rest from
	 * this moment** ([[User::adminRightsRest]]); the dashboard says so before
	 * it asks.
	 */
	public function destroy(Request $request, DisableTwoFactorAuthentication $disable): Response
	{
		$user = $request->user();

		if ($user->hasTwoFactor()) {
			$this->requireCode($request, $user);
		}

		$disable($user);

		return response()->noContent();
	}

	public function forgetBrowser(Request $request, int $browser): Response
	{
		$request->user()->trustedBrowsers()->whereKey($browser)->firstOrFail()->delete();

		return response()->noContent();
	}

	public function forgetBrowsers(Request $request): Response
	{
		TrustedBrowsers::forgetAll($request->user());

		return response()->noContent();
	}

	private function requireCode(Request $request, User $user): void
	{
		$request->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => 'Code']);

		if (! TwoFactor::verify($user, $request->string('code')->value())) {
			throw ValidationException::withMessages(['code' => self::WRONG_CODE]);
		}
	}

	/** @param array<string, mixed> $extra */
	private function answer(Request $request, array $extra = []): JsonResponse
	{
		$user = $request->user()->fresh();
		$current = TrustedBrowsers::current($request, $user);
		$requiredFrom = TwoFactor::requiredFrom();

		return response()->json(['data' => [
			'enabled' => $user->hasTwoFactor(),
			// The date VIAK named, and whether it has come ([[TwoFactor]]).
			'required_from' => $requiredFrom?->format('d.m.Y'),
			'required' => TwoFactor::required(),
			'recovery_codes_left' => $user->hasTwoFactor() ? count($user->recoveryCodes()) : 0,
			'trusted_browsers' => $user->trustedBrowsers()->valid()->latest('last_used_at')->get()
				->map(fn (TrustedBrowser $browser) => [
					'id' => $browser->id,
					'label' => $browser->label,
					'last_used_at' => $browser->last_used_at->format('d.m.Y H:i'),
					'expires_at' => $browser->expires_at->format('d.m.Y'),
					'current' => $current?->is($browser) ?? false,
				])->values(),
		] + $extra]);
	}
}
