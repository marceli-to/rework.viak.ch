<?php

declare(strict_types=1);

namespace App\Swops\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One decision of the engine as a row: event, rule, kind, reason, route and items. Port of the `_event_rows` rows in `flow/replay.py`; a follow-up is its own row of kind `follow_up`.
 */
final class SwopsOutcome extends Model
{
	protected $table = 'swops_outcomes';

	protected $guarded = [];

	protected function casts(): array
	{
		return [
			'time' => 'datetime',
			'created_at' => 'datetime',
			'updated_at' => 'datetime',
			'item_uuids' => 'array',
			'rule' => 'integer',
		];
	}
}
