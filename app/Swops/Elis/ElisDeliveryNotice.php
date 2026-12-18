<?php

declare(strict_types=1);

namespace App\Swops\Elis;

use App\Mail\VIAKMail;
use App\Models\LicenceOrder;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * *Deine Rhino-Lizenz – Bestellung …* to the licence delivery address, right after eLIS delivered
 * ([[Deliverer]]). **It carries no licence key**: eLIS's own mail does, from `sales@mcneel.com`,
 * and that mail is what gets caught in spam filters. Ours says where the licence came from and
 * where to look, and points to the Rhino course, as the team's hand-written mail did.
 *
 * It comes from the team's mailbox and is answered there (`swops.elis.notice_from`, Günes
 * 2026-12-18), not from the site's no-reply sender: it asks the customer to reply. It still
 * leaves through the site's mailer, so no copy lands in that mailbox; Software Ops keeps its
 * text ([[plainText]]) for the order page's *Mail ansehen*.
 *
 * The wording is a draft until VIAK approves it (`.rework/20-elis.md`, *Our mail to the
 * customer*). It offers no course voucher (VIAK, 2026-12-18).
 */
class ElisDeliveryNotice extends VIAKMail
{
	/** @param  list<int>  $itemIds  the order's lines that eLIS delivered */
	public function __construct(public readonly LicenceOrder $order, public readonly array $itemIds)
	{
		parent::__construct();
	}

	public function envelope(): Envelope
	{
		$team = new Address((string) config('swops.elis.notice_from'), (string) config('mail.from.name'));

		return new Envelope(from: $team, replyTo: [$team], subject: 'Deine Rhino-Lizenz – Bestellung '.$this->order->number);
	}

	public function content(): Content
	{
		return new Content(markdown: 'swops-elis::delivered', with: [
			'user' => $this->order->user,
			'lines' => $this->order->items->whereIn('id', $this->itemIds)->values(),
			'address' => $this->order->deliveryEmail(),
			'course' => config('swops.elis.course_url'),
		]);
	}

	/**
	 * The mail as the customer reads it, in plain text: its body without the layout's styles, a line
	 * per paragraph and table row. What Software Ops keeps of it.
	 */
	public function plainText(): string
	{
		$html = $this->render();
		$body = preg_match('#<body[^>]*>(.*)</body>#si', $html, $m) === 1 ? $m[1] : $html;
		$body = (string) preg_replace('#<(style|script|head)\b[^>]*>.*?</\1>#si', '', $body);
		$body = (string) preg_replace('/\s+/u', ' ', $body);    // the source's line breaks mean nothing in HTML: only the tags below do
		$body = (string) preg_replace('#<br\s*/?>#i', "\n", $body);
		$body = (string) preg_replace('#</(p|h[1-6]|table)>#i', "\n\n", $body);
		$body = (string) preg_replace('#</(tr|li|div)>#i', "\n", $body);
		$body = (string) preg_replace('#</td>#i', '  ', $body);
		$text = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$lines = array_map(fn (string $l) => trim((string) preg_replace('/[ \t]+/', ' ', $l)), explode("\n", $text));

		return trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
	}
}
