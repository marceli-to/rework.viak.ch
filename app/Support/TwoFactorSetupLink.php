<?php

declare(strict_types=1);

namespace App\Support;

use App\Mail\TwoFactorSetupLinkMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;

/**
 * The link an admin whose role rests sets up two-factor with
 * ([[TwoFactorSetupController]], [[21-security]], *Two-factor for admins*).
 *
 * **Password and mailbox.** The link is signed, lives an hour, and opens only
 * for the account it names *while that account is signed in*: the password got
 * them signed in, the link proves the mailbox. Either alone sets up nothing.
 * A link that signed in by itself would hand the account to whoever reads the
 * mail.
 *
 * **Sent by the page, at most every two minutes**: reaching
 * [[TwoFactorSetupController::required]] sends it, and so does its button.
 */
final class TwoFactorSetupLink
{
	public const MINUTES = 60;

	private const EVERY_SECONDS = 120;

	public static function url(User $user): string
	{
		return URL::temporarySignedRoute('two-factor.setup', now()->addMinutes(self::MINUTES), ['account' => $user->uuid]);
	}

	/** Sends the link unless one went out in the last two minutes; whether it was sent. */
	public static function send(User $user): bool
	{
		$key = 'two-factor-setup-link:'.$user->getKey();

		if (RateLimiter::tooManyAttempts($key, 1)) {
			return false;
		}

		RateLimiter::hit($key, self::EVERY_SECONDS);

		Mail::to($user)->send(new TwoFactorSetupLinkMail($user));

		return true;
	}
}
