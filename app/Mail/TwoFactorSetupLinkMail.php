<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\User;
use App\Support\TwoFactorSetupLink;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * *Zwei-Faktor-Anmeldung einrichten*: the link for an admin whose role rests
 * ([[TwoFactorSetupLink]], [[21-security]], *Two-factor for admins*). New, no
 * legacy counterpart; worded as the other account mails are. The link is made
 * when the mail is written, so a queued mail carries a link that still works.
 */
class TwoFactorSetupLinkMail extends VIAKMail
{
	public function __construct(public readonly User $user)
	{
		parent::__construct();
	}

	public function envelope(): Envelope
	{
		return new Envelope(subject: 'Zwei-Faktor-Anmeldung einrichten '.config('app.name'));
	}

	public function content(): Content
	{
		return new Content(markdown: 'mail.user.two-factor-setup', with: [
			'setupUrl' => TwoFactorSetupLink::url($this->user),
			'minutes' => TwoFactorSetupLink::MINUTES,
		]);
	}
}
