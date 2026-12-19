<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * *Zwei-Faktor-Anmeldung eingerichtet* or *ausgeschaltet*: sent to the
 * account's own address on every change of its second factor
 * ([[SendTwoFactorNotices]], [[21-security]], *Two-factor for admins*; TASK-9).
 * Whoever got in with the password alone and set up their own app, or
 * switched the factor off, is told to the mailbox they do not hold. New, no
 * legacy counterpart.
 */
class TwoFactorNoticeMail extends VIAKMail
{
	/** @param  bool  $enabled  true when a factor was confirmed, false when it was switched off */
	public function __construct(public readonly User $user, public readonly bool $enabled, public readonly CarbonImmutable $at)
	{
		parent::__construct();
	}

	public function envelope(): Envelope
	{
		return new Envelope(subject: 'Zwei-Faktor-Anmeldung '.($this->enabled ? 'eingerichtet' : 'ausgeschaltet').' '.config('app.name'));
	}

	public function content(): Content
	{
		return new Content(markdown: 'mail.user.two-factor-notice', with: [
			'when' => $this->at->setTimezone('Europe/Zurich')->format('d.m.Y \u\m H:i'),
		]);
	}
}
