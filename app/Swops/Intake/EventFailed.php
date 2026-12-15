<?php

declare(strict_types=1);

namespace App\Swops\Intake;

use RuntimeException;
use Throwable;

/**
 * An inbox event the processor could not process, as it reports it: the original throwable is the
 * previous one, and the event id and type are the log context, so an operator sees which event
 * failed (it is not taken again). No Python counterpart; the replay stops on any error.
 */
final class EventFailed extends RuntimeException
{
	public function __construct(public readonly string $eventId, public readonly string $type, Throwable $previous)
	{
		parent::__construct("Software Ops event {$eventId} ({$type}) failed: ".$previous::class.': '.$previous->getMessage(), 0, $previous);
	}

	/** @return array{event_id: string, type: string} */
	public function context(): array
	{
		return ['event_id' => $this->eventId, 'type' => $this->type];
	}
}
