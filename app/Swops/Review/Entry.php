<?php

declare(strict_types=1);

namespace App\Swops\Review;

use App\Swops\Support\AppTime;
use Carbon\CarbonImmutable;

/**
 * One decision of Software Ops for one order line and step, as `Decisions` builds it. `effective` says
 * whether the decision took effect (a shadow action did not), `realAt` when the real step happened.
 * No Python counterpart.
 */
final readonly class Entry
{
	/**
	 * @param  ?array{kind: string, to: ?array<int, string>, subject: ?string, body: ?string, data: ?array<string, mixed>}  $action
	 */
	public function __construct(
		public CarbonImmutable $moment,
		public ?int $rule,
		public string $kind,
		public ?string $reason,
		public ?string $route,
		public ?string $mode,
		public string $eventType,
		public string $eventId,
		public ?string $orderNumber,
		public ?string $itemUuid,
		public ?string $step,
		public bool $effective,
		public ?array $action,
		public ?CarbonImmutable $realAt,
		public ?string $detail,
	) {}

	/** @return array<string, mixed> times as ISO 8601 in app time */
	public function toArray(): array
	{
		return [
			'moment' => AppTime::of($this->moment)->toIso8601String(),
			'rule' => $this->rule,
			'kind' => $this->kind,
			'reason' => $this->reason,
			'route' => $this->route,
			'mode' => $this->mode,
			'event_type' => $this->eventType,
			'event_id' => $this->eventId,
			'order_number' => $this->orderNumber,
			'item_uuid' => $this->itemUuid,
			'step' => $this->step,
			'effective' => $this->effective,
			'action' => $this->action,
			'real_at' => $this->realAt === null ? null : AppTime::of($this->realAt)->toIso8601String(),
			'detail' => $this->detail,
		];
	}
}
