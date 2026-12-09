<?php

declare(strict_types=1);

namespace App\Swops\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A shop sku mapped to its ComLine article number. Closest Python counterpart is the article table of `flow/articles.py`.
 */
final class SupplierArticle extends Model
{
	protected $table = 'swops_supplier_articles';

	protected $guarded = [];

	protected function casts(): array
	{
		return [
			'created_at' => 'datetime',
			'updated_at' => 'datetime',
			'checked' => 'boolean',
		];
	}
}
