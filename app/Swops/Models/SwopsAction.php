<?php

declare(strict_types=1);

namespace App\Swops\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What a tool would have done in shadow mode (supplier order, delivery mail, update, label, handover, invoice upload, supplier query), in insert order. Closest Python counterpart is `recorded` in `core/standin.py`.
 */
final class SwopsAction extends Model
{
	protected $table = 'swops_actions';

	protected $guarded = [];

	protected function casts(): array
	{
		return [
			'created_at' => 'datetime',
			'updated_at' => 'datetime',
			'occurred_at' => 'datetime',
			'to' => 'array',
			'data' => 'array',
		];
	}
}
