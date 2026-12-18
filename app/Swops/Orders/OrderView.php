<?php

declare(strict_types=1);

namespace App\Swops\Orders;

use App\Models\LicenceOrder;
use App\Swops\Domain\ShopNumber;
use App\Swops\Models\SwopsHistory;
use App\Swops\Models\SwopsOrder;
use App\Swops\Support\AppTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * One app order seen by Software Ops: the `LicenceOrder` joined with its `SwopsOrder`. Port of
 * `Order` in `core/models.py` and of `is_frozen` in `core/status.py` (the app has no refund).
 */
final class OrderView
{
	/** @var list<LineView> */
	private readonly array $lines;

	/** @param  list<LineView>  $lines */
	public function __construct(private readonly LicenceOrder $order, private readonly SwopsOrder $state, array $lines)
	{
		$this->lines = $lines;
	}

	public function order(): LicenceOrder
	{
		return $this->order;
	}

	public function state(): SwopsOrder
	{
		return $this->state;
	}

	/** The app's six digits. */
	public function number(): string
	{
		return (string) $this->order->number;
	}

	public function numberInt(): int
	{
		return ShopNumber::normalize($this->number());
	}

	public function date(): CarbonImmutable
	{
		return CarbonImmutable::instance($this->order->created_at);
	}

	public function customerName(): string
	{
		$company = $this->order->invoice_address['company'] ?? null;

		return filled($company) ? (string) $company : (string) $this->order->user?->name;
	}

	public function customerEmail(): string
	{
		return (string) $this->order->user?->email;
	}

	public function deliveryEmail(): ?string
	{
		$email = $this->order->deliveryEmail();

		return $email === '' ? null : $email;
	}

	/** `paid`, `open` or `cancelled`; the app's `free` counts as paid. */
	public function payment(): string
	{
		$payment = $this->order->payment();

		return $payment === 'free' ? 'paid' : $payment;
	}

	public function isPaid(): bool
	{
		return $this->payment() === 'paid';
	}

	public function frozen(): bool
	{
		return $this->state->frozen || $this->order->cancelled_at !== null || $this->payment() === 'cancelled';
	}

	public function invoiceNumber(): ?string
	{
		return $this->order->invoice?->number;
	}

	public function grandTotal(): ?string
	{
		return $this->order->grandTotal();
	}

	/** @return list<LineView> */
	public function lines(): array
	{
		return $this->lines;
	}

	/** @return list<LineView> */
	public function comlineLines(): array
	{
		return array_values(array_filter($this->lines, fn (LineView $l) => $l->supplierPath() === 'comline' && ! $l->freeLine()));
	}

	/** @return list<LineView> the lines delivered out of McNeel's eLIS warehouse (`App\Swops\Elis`) */
	public function elisLines(): array
	{
		return array_values(array_filter($this->lines, fn (LineView $l) => $l->supplierPath() === 'elis' && ! $l->freeLine()));
	}

	public function line(string $uuid): ?LineView
	{
		foreach ($this->lines as $line) {
			if ($line->uuid() === $uuid) {
				return $line;
			}
		}

		return null;
	}

	/** @return Collection<int, SwopsHistory> */
	public function history(): Collection
	{
		return SwopsHistory::where('licence_order_id', $this->order->id)->orderBy('occurred_at')->orderBy('id')->get();
	}

	/** A history row; `$mode` is null for a real fact, else the mode of Software Ops' own decision or action. */
	public function addHistory(CarbonImmutable $at, string $actor, string $kind, string $text, ?string $mode = null): void
	{
		SwopsHistory::create([
			'licence_order_id' => $this->order->id,
			'occurred_at' => AppTime::of($at),
			'actor' => $actor,
			'kind' => $kind,
			'text' => $text,
			'mode' => $mode,
		]);
	}
}
