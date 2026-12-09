<?php

declare(strict_types=1);

namespace App\Swops\Domain;

/**
 * A parsed ComLine machine mail (confirmation, status or invoice). Port of `MachineMail` in
 * `flow/comline_mail.py`. `shopNumber` is normalised to an integer (see `ShopNumber`).
 */
final readonly class MachineMail
{
	/**
	 * @param  list<MailItem>  $items
	 */
	public function __construct(
		public string $kind,
		public string $messageId,
		public string $reference,
		public ?int $shopNumber,
		public ?string $comlineOrderNo,
		public ?string $invoiceNo,
		public array $items,
		public ?string $shipping,
	) {}
}
