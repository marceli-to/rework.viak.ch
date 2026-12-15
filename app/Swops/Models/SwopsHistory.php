<?php

declare(strict_types=1);

namespace App\Swops\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One line of an order's history (actor, kind, text). Closest Python counterpart is `add_event` in `core/standin.py`. The table has no `updated_at`.
 */
final class SwopsHistory extends Model
{
	protected $table = 'swops_history';

	protected $guarded = [];

	public const UPDATED_AT = null;

	protected function casts(): array
	{
		return [
			'occurred_at' => 'datetime',
			'created_at' => 'datetime',
		];
	}
}
