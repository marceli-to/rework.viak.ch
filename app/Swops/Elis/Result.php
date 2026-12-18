<?php

declare(strict_types=1);

namespace App\Swops\Elis;

/**
 * What one run of [[Deliverer]] came to: delivered (now, or already), or not, with the reason code
 * (`Dashboard\Format::REASONS` has its German text) and a detail safe to show (a product and its
 * stock, an eLIS error code; never an answer of eLIS).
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
