<?php

declare(strict_types=1);

namespace App\Swops\Elis;

use App\Mail\VIAKMail;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * *eLIS-Lager knapp* to VIAK's own mailbox: a Rhino product in the eLIS warehouse is down to its
 * threshold ([[Stock]]). eLIS's API cannot buy stock, so a person orders the next pack from McNeel
 * Europe. An internal mail, no customer sees it.
 */
class ElisLowStock extends VIAKMail
{
	/** @param  array<string, int>  $low  eLIS product id => licences left */
	public function __construct(public readonly array $low)
	{
		parent::__construct();
	}

	public function envelope(): Envelope
	{
		return new Envelope(subject: 'eLIS-Lager knapp: '.implode(', ', array_keys($this->low)));
	}

	public function content(): Content
	{
		return new Content(markdown: 'swops-elis::low-stock', with: [
			'dashboard' => route('swops.dashboard'),
		]);
	}
}
