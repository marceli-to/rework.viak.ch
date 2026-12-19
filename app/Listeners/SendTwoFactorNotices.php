<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Mail\TwoFactorNoticeMail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

/**
 * Every change of a second factor is mailed to the account's own address
 * ([[TwoFactorNoticeMail]], [[21-security]], *Two-factor for admins*). Fortify
 * announces *disabled* only when there was something to switch off.
 */
class SendTwoFactorNotices
{
	public function handleConfirmed(TwoFactorAuthenticationConfirmed $event): void
	{
		Mail::to($event->user)->send(new TwoFactorNoticeMail($event->user, true, CarbonImmutable::now()));
	}

	public function handleDisabled(TwoFactorAuthenticationDisabled $event): void
	{
		Mail::to($event->user)->send(new TwoFactorNoticeMail($event->user, false, CarbonImmutable::now()));
	}
}
