<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Models\User;
use App\Support\TrustedBrowsers;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;

/**
 * The login pipeline's two-factor step ([[FortifyServiceProvider]],
 * [[21-security]], *Two-factor for admins*).
 *
 * Fortify's own, with one difference: **a browser trusted for this account
 * goes on without the code** ([[TrustedBrowsers]]). The password has been
 * checked by then (`validateCredentials`, with Fortify's timebox and its
 * failed-attempt counting), so the cookie spares the code and nothing else.
 *
 * An account with a secret that no code has confirmed yet is not asked: the
 * setup was not finished, and its owner has no working app to answer with.
 */
class ChallengeUnlessTrusted extends RedirectIfTwoFactorAuthenticatable
{
	public function handle($request, $next)
	{
		$user = $this->validateCredentials($request);

		if (! $user instanceof User || ! $user->hasTwoFactor()) {
			return $next($request);
		}

		// Stays signed in: Fortify passes this on to the login, after the
		// code too. It holds only on a trusted browser ([[RequireTrustedBrowser]]).
		$request->merge(['remember' => true]);

		if (TrustedBrowsers::recognises($request, $user)) {
			return $next($request);
		}

		return $this->twoFactorChallengeResponse($request, $user);
	}
}
