<?php

declare(strict_types=1);

namespace App\Swops\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The stock of one eLIS product as Software Ops last read it (`valid` at `read_at`), and when a
 * low-stock warning went out for it (`alerted_at`, cleared once the stock is above the threshold
 * again). No Python counterpart.
 */
final class ElisStock extends Model
{
	protected $table = 'swops_elis_stock';

	protected $primaryKey = 'product_id';

	protected $keyType = 'string';

	public $incrementing = false;

	protected $guarded = [];

	protected function casts(): array
	{
		return [
			'valid' => 'integer',
			'read_at' => 'datetime',
			'alerted_at' => 'datetime',
			'created_at' => 'datetime',
			'updated_at' => 'datetime',
		];
	}
}
