<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\LicenceOrderItem;
use App\Support\RentalRenewals;
use App\Support\RichText;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * *Deine Jahresmietlizenz läuft bald ab* to the customer, sent by hand from
 * *Mietlizenzen, die bald auslaufen* ([[RentalRenewals]], #83). New: neither
 * legacy nor the shop reminded anyone. A renewal is ordering again, so the
 * link opens the licence's block on its Angebot's licence page, or the
 * software list where the line has no variant on the site.
 *
 * **The admin reads the text before it goes, and may change it** (2026-12-17):
 * {@see suggestion()} fills the dashboard's editor and what comes back,
 * cleaned ([[MessageHtml]]), is the whole mail. So the text is only what the
 * editor can write: lines and a link, where it had a table and a button.
 *
 * `$text`, not `$body`: a public property wins over the view's own key
 * ([[VIAKMail]]).
 */
class RentalRenewalReminder extends VIAKMail
{
	public const SUBJECT = 'Deine Jahresmietlizenz läuft bald ab';

	public function __construct(public readonly string $text)
	{
		parent::__construct();
	}

	/** The text the admin starts from, as the editor's HTML. */
	public static function suggestion(LicenceOrderItem $item): string
	{
		$order = $item->order;

		return trim(view('mail.licence.renewal-text', [
			'title' => self::SUBJECT,
			'user' => $order->user,
			'line' => $item->description(),
			'number' => $order->number,
			'ordered' => $order->created_at->format('d.m.Y'),
			'ends' => RentalRenewals::endsOn($item)->format('d.m.Y'),
			'renew' => RentalRenewals::renewUrl($item),
		])->render());
	}

	public function envelope(): Envelope
	{
		return new Envelope(subject: self::SUBJECT);
	}

	public function content(): Content
	{
		// The editor's HTML is one long line, and the plain-text part only strips
		// its tags: a line break after each block and `<br>` keeps its words apart.
		$text = preg_replace('#</p>|<br\s*/?>#', "$0\n", $this->text);

		return new Content(markdown: 'mail.licence.renewal', with: ['body' => RichText::render($text)]);
	}
}
