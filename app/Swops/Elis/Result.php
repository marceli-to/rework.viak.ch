<?php

declare(strict_types=1);

namespace App\Swops\Elis;

/**
 * What one run of [[Deliverer]] came to: delivered (now, or already), or not, with the reason code
 * (`Dashboard\Format::REASONS` has its German text) and a detail safe to show (a product and its
 * stock, an eLIS error code; never an answer of eLIS).
 *
 * Delivered comes with a reason too unless it was delivered now and our mail went out:
 * `elis_mail_failed` (delivered, our mail did not go out), `elis_already_ticked` (a person had
 * ticked every eLIS line: by hand, nothing sent), `elis_already_ours` (Software Ops delivered it
 * before, nothing sent), `elis_mail_now` (delivered before, our missing mail sent now).
 */
final readonly class Result
{
	public function __construct(
		public bool $delivered,
		public ?string $reason = null,
		public string $detail = '',
		public ?string $elisOrderId = null,
	) {}
}
