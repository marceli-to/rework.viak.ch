<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use InvalidArgumentException;

/**
 * *Zwei-Faktor-Anmeldung* asked of an admin before the switch date: when the
 * date is set, a week before it, and the day before ([[RemindTwoFactor]],
 * [[21-security]], *Two-factor for admins*; TASK-9). New, no legacy
 * counterpart; worded as [[TwoFactorSetupLinkMail]] is.
 */
class TwoFactorReminderMail extends VIAKMail
{
	/** As soon as a date is set. */
	public const ANNOUNCE = 'announce';

	/** A week before the date. */
	public const WEEK = 'week';

	/** The day before the date. */
	public const DAY = 'day';

	public const KINDS = [self::ANNOUNCE, self::WEEK, self::DAY];

	/** @param  CarbonImmutable  $date  the first day the admin role rests without a second factor */
	public function __construct(public readonly User $user, public readonly string $kind, public readonly CarbonImmutable $date)
	{
		in_array($kind, self::KINDS, true) || throw new InvalidArgumentException("Unknown two-factor reminder [{$kind}].");

		parent::__construct();
	}

	public function envelope(): Envelope
	{
		$subject = match ($this->kind) {
			self::ANNOUNCE => 'Ab '.$this->date->format('d.m.Y').': Zwei-Faktor-Anmeldung für Dein Admin-Konto',
			self::WEEK => 'In einer Woche: Zwei-Faktor-Anmeldung für Dein Admin-Konto',
			self::DAY => 'Morgen: Zwei-Faktor-Anmeldung für Dein Admin-Konto',
		};

		return new Envelope(subject: $subject.' '.config('app.name'));
	}

	public function content(): Content
	{
		return new Content(markdown: 'mail.user.two-factor-reminder', with: [
			'day' => $this->date->format('d.m.Y'),
			'profileUrl' => url('/dashboard/profil'),
		]);
	}
}
