<?php

declare(strict_types=1);

namespace App\Swops\Domain;

/**
 * One item line of a ComLine machine mail. Port of `MailItem` in `flow/comline_mail.py`.
 */
final readonly class MailItem
{
	public function __construct(
		public int $quantity,
		public string $comlineArticle,
		public string $name,
		public string $makerArticle,
		public bool $renewal,
	) {}
}
