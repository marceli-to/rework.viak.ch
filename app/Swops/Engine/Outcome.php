<?php

declare(strict_types=1);

namespace App\Swops\Engine;

/**
 * What the engine decided for one event. Port of `Outcome` in `flow/engine.py`. `rule` is 1 to 5, 0
 * for the daily check, null when no rule is for the event (a mail to the AI, a person event); `kind`
 * is `act`, `done`, `hand_on`, `ai` or `skip`; `orderNumber` is the app's six digits; `followUp` is a
 * reason handed on after the action, routed by `Routing::route($rule, $followUp)`. `mode` is set by
 * an operation with a mode of its own (eLIS); null means the engine's (`swops.mode`). `with()` is
 * Python's `dataclasses.replace`.
 */
final readonly class Outcome
{
	/** @param  list<string>  $itemUuids */
	public function __construct(
		public string $eventId,
		public ?int $rule,
		public string $kind,
		public ?string $reason = null,
		public ?string $orderNumber = null,
		public array $itemUuids = [],
		public string $detail = '',
		public ?string $followUp = null,
		public ?string $mode = null,
	) {}

	/** A copy with the named fields changed, e.g. `$o->with(kind: 'hand_on', reason: 'frozen')`. */
	public function with(mixed ...$changes): self
	{
		return new self(...array_merge(get_object_vars($this), $changes));
	}
}
