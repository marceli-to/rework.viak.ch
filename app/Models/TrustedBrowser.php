<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A browser that gave a correct two-factor code ([[TrustedBrowsers]]). Only
 * the token's hash is kept; the token itself is in the browser's cookie.
 *
 * @property int $id
 * @property int $user_id
 * @property string $token_hash
 * @property string $label
 * @property Carbon $last_used_at
 * @property Carbon $expires_at
 */
class TrustedBrowser extends Model
{
	protected $guarded = [];

	protected function casts(): array
	{
		return [
			'last_used_at' => 'datetime',
			'expires_at' => 'datetime',
		];
	}

	/** @return BelongsTo<User, $this> */
	public function user(): BelongsTo
	{
		return $this->belongsTo(User::class);
	}

	/** @param Builder<TrustedBrowser> $query */
	public function scopeValid(Builder $query): void
	{
		$query->where('expires_at', '>', now());
	}
}
