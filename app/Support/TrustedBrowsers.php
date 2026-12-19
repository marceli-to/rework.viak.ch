<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\TrustedBrowser;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/**
 * *Diesem Browser vertrauen*: a browser that gave a correct code signs in with
 * the password alone for 30 days ([[21-security]], *Two-factor for admins*).
 *
 * Without it, a session that ends after two idle hours (`SESSION_LIFETIME=120`)
 * would ask the admins who work in the dashboard all day for a code several
 * times a day. The cookie alone spares only the code: a stolen password still
 * needs the app on any other browser.
 *
 * **And the browser stays signed in** for as long as it is trusted (Christoph,
 * 2026-12-19): an account with a second factor is remembered at every sign-in,
 * and the remembered sign-in holds only here ([[RequireTrustedBrowser]]).
 * So a code and the password once a month per browser, nothing between. What
 * that gives up: a stolen pair of cookies is a way in until the trust runs out
 * or the browser is forgotten. What still needs a code from the app: switching
 * the second factor off, new recovery codes, an MCP token.
 *
 * **One cookie per browser, one row per account.** The cookie holds a random
 * token for one account; the row its SHA-256, the browser's User-Agent to tell
 * it apart in the profile, and the expiry. A second account signing in on the
 * same browser gets a row and a cookie of its own and replaces the first's
 * cookie, which only means the first is asked once more.
 *
 * **Forgotten** one by one or all at once in the profile, and all at once on a
 * new password or a second factor set up again or removed ([[User::booted]]).
 * The expiry is fixed at the code: using the browser does not extend it, so a
 * code is asked at least every 30 days.
 */
final class TrustedBrowsers
{
	public const COOKIE = 'viak_trusted_browser';

	/** Whether this request's cookie trusts this browser for this account; marks it used. */
	public static function recognises(Request $request, User $user): bool
	{
		$browser = self::current($request, $user);

		if ($browser === null) {
			return false;
		}

		$browser->forceFill(['last_used_at' => now()])->save();

		return true;
	}

	/** The row this request's cookie names for this account, while it is valid. */
	public static function current(Request $request, User $user): ?TrustedBrowser
	{
		$token = $request->cookie(self::COOKIE);

		if (! is_string($token) || $token === '') {
			return null;
		}

		return $user->trustedBrowsers()->valid()->where('token_hash', hash('sha256', $token))->first();
	}

	/**
	 * Trusts the browser of this request for this account. **The caller puts
	 * the cookie on its response**: a queued cookie reaches a dashboard API
	 * response only when Sanctum counts the request as the SPA's, and an
	 * explicit one always does.
	 */
	public static function trust(Request $request, User $user): SymfonyCookie
	{
		$token = Str::random(64);

		$user->trustedBrowsers()->create([
			'token_hash' => hash('sha256', $token),
			'label' => self::label((string) $request->userAgent()),
			'last_used_at' => now(),
			'expires_at' => now()->addDays(TwoFactor::TRUST_DAYS),
		]);

		return Cookie::make(
			name: self::COOKIE,
			value: $token,
			minutes: TwoFactor::TRUST_DAYS * 24 * 60,
			secure: $request->isSecure() || app()->isProduction(),
			httpOnly: true,
			sameSite: 'lax',
		);
	}

	/** Every trusted browser of the account, everywhere. */
	public static function forgetAll(User $user): void
	{
		$user->trustedBrowsers()->delete();
	}

	/**
	 * What the profile lists the browser as, *Chrome auf Windows*: the user
	 * agent itself reads as noise. Order matters, as Edge and Opera say
	 * Chrome too and Chrome says Safari.
	 */
	public static function label(string $agent): string
	{
		$browser = match (true) {
			str_contains($agent, 'Edg/') => 'Edge',
			str_contains($agent, 'OPR/') => 'Opera',
			str_contains($agent, 'Firefox/') || str_contains($agent, 'FxiOS/') => 'Firefox',
			str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS/') => 'Chrome',
			str_contains($agent, 'Safari/') => 'Safari',
			default => null,
		};

		$system = match (true) {
			str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
			str_contains($agent, 'Android') => 'Android',
			str_contains($agent, 'Windows') => 'Windows',
			str_contains($agent, 'Mac OS X') || str_contains($agent, 'Macintosh') => 'macOS',
			str_contains($agent, 'Linux') => 'Linux',
			default => null,
		};

		return match (true) {
			$browser && $system => "{$browser} auf {$system}",
			(bool) $browser => $browser,
			(bool) $system => "Browser auf {$system}",
			default => 'Unbekannter Browser',
		};
	}
}
