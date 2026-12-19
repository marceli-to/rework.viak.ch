<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Carbon\CarbonImmutable;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

/**
 * Two-factor sign-in for admins: the rules in one place ([[21-security]],
 * *Two-factor for admins*; TASK-9).
 *
 * **Fortify's two-factor *feature* is off** (`config/fortify.php`), on
 * purpose. Turned on, it registers `/user/two-factor-*`: routes that set up,
 * confirm, show and switch off a second factor behind the password alone. That
 * is exactly the door the switch date has to keep shut (an admin whose rights
 * rest must not set up an app with nothing but the password). So its trait,
 * its actions and its challenge controller are used, and its routes are not:
 * the challenge is registered in `routes/web.php`, the setup lives in the
 * dashboard ([[TwoFactorController]]) and behind a mailed link
 * ([[TwoFactorSetupController]]).
 *
 * **The switch is a date**, `security.two_factor.required_from`. Until then
 * two-factor is offered; from its first moment in Zurich an admin without it
 * keeps the role, and the role grants nothing ([[User::adminRightsRest]]).
 */
final class TwoFactor
{
	/** A browser that gave a correct code signs in with the password alone for this long ([[TrustedBrowsers]]). */
	public const TRUST_DAYS = 30;

	/** A personal MCP token lives this long ([[McpTokenController]], [[McpAccess]]). */
	public const TOKEN_DAYS = 90;

	/** The first moment the switch holds, or null while no date is set. */
	public static function requiredFrom(): ?CarbonImmutable
	{
		$date = config('security.two_factor.required_from');

		if (! is_string($date) || trim($date) === '') {
			return null;
		}

		return CarbonImmutable::createFromFormat('!Y-m-d', trim($date), 'Europe/Zurich');
	}

	/** Whether the switch holds now. */
	public static function required(): bool
	{
		$from = self::requiredFrom();

		return $from !== null && ! CarbonImmutable::now()->lessThan($from);
	}

	/**
	 * A six-digit code from the person's app, against their secret. Fortify's
	 * provider refuses a code used once already within its window, so a code
	 * read over a shoulder does not sign in a second time.
	 */
	public static function verify(User $user, ?string $code): bool
	{
		$code = preg_replace('/\s+/', '', (string) $code);

		if ($code === '' || empty($user->two_factor_secret)) {
			return false;
		}

		return app(TwoFactorAuthenticationProvider::class)->verify(
			Fortify::currentEncrypter()->decrypt($user->two_factor_secret),
			$code,
		);
	}
}
