<?php

declare(strict_types=1);

namespace App\Swops\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A deadline alert already raised for a line, per status and stage, so the daily check raises each only once. Closest Python counterpart is the alert bookkeeping in `flow/engine.py`.
 */
final class SwopsAlert extends Model
{
	protected $table = 'swops_alerts';

	protected $guarded = [];

	protected function casts(): array
	{
		return [
			'at' => 'datetime',
			'created_at' => 'datetime',
			'updated_at' => 'datetime',
		];
	}
}
