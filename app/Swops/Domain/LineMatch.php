<?php

declare(strict_types=1);

namespace App\Swops\Domain;

/**
 * Result of matching mail items to order lines. Port of `LineMatch` in `flow/articles.py`.
 */
final readonly class LineMatch
{
	/**
	 * @param  array<string, int>  $lines  line uuid => quantity
	 */
	public function __construct(
		public array $lines,
		public ?string $reason,
		public string $detail = '',
	) {}
}
