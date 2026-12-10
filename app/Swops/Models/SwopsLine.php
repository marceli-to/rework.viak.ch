<?php

declare(strict_types=1);

namespace App\Swops\Models;

use App\Models\LicenceOrderItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The automation fields of one app order line: the supplier order, confirmation, issue and delivery marks, and the licence term. Closest Python counterpart is the automation fields of `Item` in `core/models.py`. `delivered_at` is Software Ops' own shipped mark, never the app's `dispatched_at` in shadow mode.
 */
final class SwopsLine extends Model
{
	protected $table = 'swops_lines';

	protected $guarded = [];

	protected function casts(): array
	{
		return [
			'supplier_ordered_at' => 'datetime',
			'confirmed_at' => 'datetime',
			'issued_at' => 'datetime',
			'delivered_at' => 'datetime',
			'created_at' => 'datetime',
			'updated_at' => 'datetime',
			'licence_end' => 'date',
			'renews_end' => 'date',
			'licence_end_estimated' => 'boolean',
		];
	}

	public function item(): BelongsTo
	{
		return $this->belongsTo(LicenceOrderItem::class, 'licence_order_item_id');
	}
}
