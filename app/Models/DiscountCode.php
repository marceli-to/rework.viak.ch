<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiscountScope;
use App\Enums\DiscountType;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DiscountCode extends Model
{
	use HasFactory;
	use HasUuid;
	use SoftDeletes;

	protected $fillable = ['code', 'type', 'applies_to', 'amount', 'usage_limit', 'valid_from', 'valid_to', 'remarks', 'booking_id'];

	protected function casts(): array
	{
		return [
			'type' => DiscountType::class,
			'applies_to' => DiscountScope::class,
			'amount' => 'decimal:2',
			'usage_limit' => 'integer',
			'valid_from' => 'date',
			'valid_to' => 'date',
		];
	}

	/** The cancelled seat this code credits, if it is a credit ([[IssueCreditCode]]). */
	public function creditFor(): BelongsTo
	{
		return $this->belongsTo(Booking::class, 'booking_id');
	}

	public function bookings(): HasMany
	{
		return $this->hasMany(Booking::class);
	}

	public function checkouts(): HasMany
	{
		return $this->hasMany(Checkout::class);
	}

	/** Licence orders placed with the code ([[PlaceLicenceOrder]]). */
	public function licenceOrders(): HasMany
	{
		return $this->hasMany(LicenceOrder::class);
	}

	/** A software code limited to these products… */
	public function products(): BelongsToMany
	{
		return $this->belongsToMany(LicenceProduct::class);
	}

	/** …or to these manufacturers' products. Neither picked: all software. */
	public function manufacturers(): BelongsToMany
	{
		return $this->belongsToMany(Manufacturer::class);
	}

	/**
	 * Whether the code takes money off this licence ([[PriceBasket]]): a
	 * software code, and either no limit or the product or its manufacturer
	 * picked. One of the two is enough (VIAK, 2026-12-03: «auf bestimmte
	 * Produkte oder auf die Produkte eines Herstellers»).
	 */
	public function covers(LicenceVariant $variant): bool
	{
		if (! $this->applies_to->coversSoftware()) {
			return false;
		}

		$products = $this->products->modelKeys();
		$manufacturers = $this->manufacturers->modelKeys();

		if ($products === [] && $manufacturers === []) {
			return true;
		}

		$product = $variant->product;

		return in_array($product?->id, $products, true)
			|| ($product?->manufacturer_id !== null && in_array($product->manufacturer_id, $manufacturers, true));
	}

	/**
	 * How many times this code has been spent.
	 *
	 * A checkout is one use however many courses it covered — that is what
	 * "the code discounts the order" means. Ported bookings have no checkout,
	 * so they are counted directly; cancelled ones still count, because the
	 * code was spent when it was accepted.
	 */
	public function timesUsed(): int
	{
		// Counted in the query already, for a list of them ([[scopeWithUsage]]).
		if (array_key_exists('checkouts_count', $this->attributes) && array_key_exists('unlinked_bookings_count', $this->attributes)) {
			return (int) $this->checkouts_count + (int) $this->unlinked_bookings_count + (int) ($this->attributes['own_licence_orders_count'] ?? 0);
		}

		return $this->checkouts()->count()
			+ $this->bookings()->whereNull('checkout_id')->count()
			// A licence order counts on its own only without courses beside
			// it: in a mixed basket its checkout already counted the use.
			+ $this->licenceOrders()->whereNull('checkout_id')->count();
	}

	/** [[timesUsed]] counted in the query, so a list of codes asks once. */
	public function scopeWithUsage(Builder $query): void
	{
		$query->withCount([
			'checkouts',
			'bookings as unlinked_bookings_count' => fn (Builder $q) => $q->whereNull('checkout_id'),
			'licenceOrders as own_licence_orders_count' => fn (Builder $q) => $q->whereNull('checkout_id'),
		]);
	}

	/**
	 * Is the code valid *and* still available, on a given day?
	 *
	 * Two questions legacy could not ask separately. `isSingle()` returned true
	 * exactly when a code had no validity window, so the usage limit and the
	 * date range were the same two columns — and `isValid()` only checked the
	 * window when **both** dates were set, meaning a code with one date would
	 * have been valid forever. No row has one date, which is luck rather than
	 * design, and the rework does not rely on it.
	 */
	public function isRedeemableOn(\DateTimeInterface $date): bool
	{
		if ($this->trashed()) {
			return false;
		}

		if ($this->valid_from !== null && $this->valid_from->greaterThan($date)) {
			return false;
		}

		if ($this->valid_to !== null && $this->valid_to->lessThan($date)) {
			return false;
		}

		return $this->usage_limit === null || $this->timesUsed() < $this->usage_limit;
	}

	/**
	 * Open-ended at either end: a null `valid_from` means "always has been",
	 * a null `valid_to` means "still is". 48 of 107 codes have neither.
	 */
	public function scopeValidOn(Builder $query, \DateTimeInterface $date): void
	{
		$query
			->where(fn (Builder $q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $date))
			->where(fn (Builder $q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $date));
	}

	/** Discount in francs off a given course fee. */
	public function amountOff(string $fee): string
	{
		return $this->type->applyTo((string) $this->amount, $fee);
	}
}
