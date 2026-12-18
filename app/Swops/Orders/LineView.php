<?php

declare(strict_types=1);

namespace App\Swops\Orders;

use App\Models\LicenceOrderItem;
use App\Models\LicenceVariant;
use App\Swops\Domain\SupplierPath;
use App\Swops\Models\SupplierArticle;
use App\Swops\Models\SwopsLine;
use Carbon\CarbonImmutable;

/**
 * One order line: the app's `LicenceOrderItem` joined with Software Ops' `SwopsLine`. Port of
 * `Item` in `core/models.py` (`free_line`, `supplier_path`, `supplier_article_no` and the
 * automation fields), read through the app models and never written to them.
 */
final class LineView
{
	private ?LicenceVariant $variant = null;

	private bool $variantLoaded = false;

	private ?string $manufacturer = null;

	private bool $manufacturerLoaded = false;

	private ?string $articleNo = null;

	private bool $articleLoaded = false;

	public function __construct(private readonly LicenceOrderItem $item, private readonly SwopsLine $state) {}

	public function item(): LicenceOrderItem
	{
		return $this->item;
	}

	public function state(): SwopsLine
	{
		return $this->state;
	}

	public function uuid(): string
	{
		return (string) $this->item->uuid;
	}

	public function title(): string
	{
		return (string) $this->item->title;
	}

	public function sku(): ?string
	{
		return blank($this->item->sku) ? null : (string) $this->item->sku;
	}

	public function quantity(): int
	{
		return (int) $this->item->quantity;
	}

	public function price(): string
	{
		return (string) $this->item->price;
	}

	public function net(): string
	{
		return $this->item->net();
	}

	/** A free line (#36): typed title and price, no variant and no SKU. */
	public function freeLine(): bool
	{
		return $this->item->licence_variant_id === null && $this->sku() === null;
	}

	/** The product's manufacturer in German; without a variant, that of the variant with the same SKU. */
	public function manufacturer(): ?string
	{
		if (! $this->manufacturerLoaded) {
			$this->manufacturerLoaded = true;
			$product = $this->variant()?->product()->withTrashed()->first();
			$this->manufacturer = $product?->manufacturer()->withTrashed()->first()?->getTranslation('title', 'de', false);
		}

		return $this->manufacturer;
	}

	/** An education licence (EDU, lab, university), as the catalogue marks the variant. */
	public function education(): bool
	{
		return (bool) $this->variant()?->education;
	}

	public function supplierPath(): ?string
	{
		return SupplierPath::forManufacturer($this->manufacturer());
	}

	public function articleNo(): ?string
	{
		if (! $this->articleLoaded) {
			$this->articleLoaded = true;
			$this->articleNo = $this->sku() === null ? null : SupplierArticle::where('sku', $this->sku())->value('article_no');
		}

		return $this->articleNo;
	}

	/** The app's dispatch tick, else Software Ops' own shipped mark. */
	public function dispatchedAt(): ?CarbonImmutable
	{
		$at = $this->item->dispatched_at ?? $this->state->delivered_at;

		return $at === null ? null : CarbonImmutable::instance($at);
	}

	private function variant(): ?LicenceVariant
	{
		if (! $this->variantLoaded) {
			$this->variantLoaded = true;
			$this->variant = $this->item->variant
				?? ($this->sku() === null ? null : LicenceVariant::withTrashed()->where('sku', $this->sku())->first());
		}

		return $this->variant;
	}
}
