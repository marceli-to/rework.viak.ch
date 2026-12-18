<?php

declare(strict_types=1);

namespace App\Swops\Models;

use App\Models\LicenceOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The automation fields of one app order: when it was paid, whether Software Ops froze it, when it was handed to a person. Closest Python counterpart is the automation fields of `Order` in `core/models.py`.
 */
final class SwopsOrder extends Model
{
	protected $table = 'swops_orders';

	protected $guarded = [];

	protected function casts(): array
	{
		return [
			'paid_at' => 'datetime',
			'other_handed_at' => 'datetime',
			'elis_attempted_at' => 'datetime',
			'elis_delivered_at' => 'datetime',
			'elis_mail_at' => 'datetime',
			'created_at' => 'datetime',
			'updated_at' => 'datetime',
			'frozen' => 'boolean',
		];
	}

	public function order(): BelongsTo
	{
		return $this->belongsTo(LicenceOrder::class, 'licence_order_id');
	}
}
