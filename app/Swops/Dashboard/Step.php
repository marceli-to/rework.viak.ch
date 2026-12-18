<?php

declare(strict_types=1);

namespace App\Swops\Dashboard;

use Carbon\CarbonImmutable;

/**
 * One step of a line's track. `key`: `paid`, `ordered`, `confirmed`, `issued`, `delivered`, or
 * `manual` for the block a person does on a path Software Ops does not run, or `approval` for the
 * Freigabe of an eLIS delivery (it takes the same three columns). `state`: `done`, `so`
 * (done by Software Ops), `wait`, `stuck`, `todo` or `manual`. `actor` is who did it, or whose turn
 * it is; `at` is null when the step's mark is missing. No Python counterpart.
 */
final readonly class Step
{
	public function __construct(
		public string $key,
		public string $state,
		public ?string $actor = null,
		public ?CarbonImmutable $at = null,
	) {}

	public function done(): bool
	{
		return $this->state === 'done' || $this->state === 'so';
	}
}
