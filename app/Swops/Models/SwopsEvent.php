<?php

declare(strict_types=1);

namespace App\Swops\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One row of the inbox (paid, person_ordered, person_delivered, person_undelivered, mail, daily) that the processor feeds to the engine in time order. Closest Python counterpart is the event list built by `_events` in `flow/replay.py`.
 */
final class SwopsEvent extends Model
{
	protected $table = 'swops_events';

	protected $guarded = [];

	protected function casts(): array
	{
		return [
			'occurred_at' => 'datetime',
			'processed_at' => 'datetime',
			'failed_at' => 'datetime',
			'created_at' => 'datetime',
			'updated_at' => 'datetime',
			'payload' => 'array',
			'priority' => 'integer',
		];
	}
}
