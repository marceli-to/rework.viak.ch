<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\TrustedBrowsers;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * An account with a second factor is signed in **only on a browser it
 * trusts** ([[TrustedBrowsers]], [[21-security]], *Two-factor for admins*).
 *
 * Such an account is remembered at every sign-in ([[ChallengeUnlessTrusted]]),
 * so its session outlives the two idle hours; and every way it signs in leaves
 * the browser trusted (the code, or the password on a browser trusted
 * already). So on every request of a session, the restored one and the open
 * one alike, the trusted-browser cookie has to name a valid row for the
 * account. Where it does not, the browser is signed out, on this device only,
 * and the request goes on as a guest: the route's own `auth` sends it to the
 * login (site) or answers 401 (API), a public page just shows.
 *
 * That is what makes *Vergessen* in the profile real: the forgotten browser is
 * out at its next click, not when its session would have ended, which for one
 * in use is never. The same for the trust running out after 30 days, a new
 * password, or the second factor set up again or removed.
 *
 * In `web` and `api` alike, and before `auth` ([[bootstrap/app.php]]): the
 * dashboard's requests are mostly API calls, which Sanctum resolves through
 * the same session guard.
 */
class RequireTrustedBrowser
{
	public function handle(Request $request, Closure $next): Response
	{
		if (! $request->hasSession()) {
			return $next($request);
		}

		$guard = Auth::guard('web');
		$user = $guard->user();

		if ($user === null) {
			return $next($request);
		}

		// Only an account with a second factor is remembered: one remembered
		// without it has switched it off since, and signs in again.
		if (! $user->hasTwoFactor()) {
			return $guard->viaRemember() ? $this->signOut($request, $next) : $next($request);
		}

		$browser = TrustedBrowsers::current($request, $user);

		if ($browser !== null) {
			// *zuletzt* in the profile, without a write on every request.
			if ($browser->last_used_at === null || $browser->last_used_at->lt(now()->subHour())) {
				$browser->forceFill(['last_used_at' => now()])->save();
			}

			return $next($request);
		}

		return $this->signOut($request, $next);
	}

	/** This device only, and on as a guest. */
	private function signOut(Request $request, Closure $next): Response
	{
		Auth::guard('web')->logoutCurrentDevice();
		$request->session()->invalidate();
		$request->session()->regenerateToken();

		return $next($request);
	}
}
