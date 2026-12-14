<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\LicenceOrder;
use App\Models\LicenceOrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A licence order's own page ([[05-licences]]): who, where the licences go,
 * the invoice, and each line with who sent it and when.
 *
 * @mixin LicenceOrder
 */
class LicenceOrderResource extends JsonResource
{
	/** `cancelled`, `free` (no invoice, #35), `paid` or `open` ([[LicenceOrder::payment]]). */
	public static function payment(LicenceOrder $order): string
	{
		return $order->payment();
	}

	public function toArray(Request $request): array
	{
		return [
			'uuid' => $this->uuid,
			'number' => $this->number,
			'date' => $this->created_at?->toDateString(),
			'customer' => [
				'uuid' => $this->user->uuid,
				'name' => $this->user->name,
				'city' => $this->user->city,
				'email' => $this->user->email,
			],
			'delivery_email' => $this->deliveryEmail(),
			'entered_by' => $this->enteredBy?->name,
			'cancelled_at' => $this->cancelled_at?->toIso8601String(),
			'cancelled_by' => $this->canceller?->name,
			// Paid and cancelled: the money goes back by hand (Marcel, 2026-10-20).
			'refund' => $this->isCancelled() && $this->isPaid(),
			'payment' => self::payment($this->resource),
			// From 3d-software.ch ([[PortShop]]): the shop's total and the customer's note.
			'shop' => $this->isFromShop() ? ['total' => (string) $this->total] : null,
			'comment' => $this->comment,
			// A software code from the checkout ([[PriceBasket]]) and what it took off the lines.
			'discount_code' => $this->discountCode?->code,
			'discount' => $this->discount(),
			'invoice' => $this->invoice ? [
				'uuid' => $this->invoice->uuid,
				'number' => $this->invoice->number,
				'status' => $this->invoice->status->value,
				'grand_total' => (string) $this->invoice->grand_total,
				'document' => $this->invoice->document ? route('documents.show', $this->invoice->document) : null,
			] : null,
			'items' => $this->items->map(fn (LicenceOrderItem $item) => [
				'uuid' => $item->uuid,
				'title' => $item->title,
				'sku' => $item->sku,
				'host' => $item->host,
				'quantity' => $item->quantity,
				'price' => (string) $item->price,
				'net' => $item->net(),
				'free_line' => $item->licence_variant_id === null && $item->sku === null,
				'dispatched_at' => $item->dispatched_at?->toIso8601String(),
				'dispatched_by' => $item->dispatcher?->name,
			])->all(),
		];
	}
}
