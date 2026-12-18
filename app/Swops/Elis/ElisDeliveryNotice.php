<?php

declare(strict_types=1);

namespace App\Swops\Elis;

use App\Mail\VIAKMail;
use App\Models\LicenceOrder;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * *Deine Rhino-Lizenz – Bestellung …* to the licence delivery address, right after eLIS delivered
 * ([[Deliverer]]). **It carries no licence key**: eLIS's own mail does, from `sales@mcneel.com`,
 * and that mail is what gets caught in spam filters. Ours says where the licence came from and
 * where to look, and points to the Rhino course, as the team's hand-written mail did.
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
		return new Envelope(subject: 'Deine Rhino-Lizenz – Bestellung '.$this->order->number);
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
}
