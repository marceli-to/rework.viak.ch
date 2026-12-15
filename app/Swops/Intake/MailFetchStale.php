<?php

declare(strict_types=1);

namespace App\Swops\Intake;

use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Warning, as the processor reports it: no mail fetch has succeeded for a while (or ever), so
 * events wait. The last fetch is the log context. No Python counterpart.
 */
final class MailFetchStale extends RuntimeException
{
	public function __construct(public readonly ?CarbonImmutable $lastFetch)
	{
		parent::__construct($lastFetch === null
			? 'Software Ops: no successful mail fetch yet; events wait'
			: "Software Ops: no successful mail fetch since {$lastFetch->toIso8601String()}; events wait");
	}

	/** @return array{last_fetch: ?string} */
	public function context(): array
	{
		return ['last_fetch' => $this->lastFetch?->toIso8601String()];
	}
}
