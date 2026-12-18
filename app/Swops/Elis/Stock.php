<?php

declare(strict_types=1);

namespace App\Swops\Elis;

use App\Swops\Models\ElisStock;
use App\Swops\Support\AppTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The stock of VIAK's eLIS warehouse as Software Ops knows it, and the warning when a product runs
 * low. No call buys stock: a pack is a person's order with McNeel Europe, so somebody has to be told
 * in time. The counts are read from eLIS before every delivery and once a day (`swops:elis-stock`)
 * and stored, so the dashboard shows them without calling eLIS.
 *
 * A watched product (`swops.elis.low_stock`, product => threshold) at or under its threshold gets
 * one warning mail to `swops.elis.alert_to`; the next one only after its stock was above the
 * threshold again.
 */
final class Stock
{
	public function __construct(private readonly ElisClient $client) {}

	/**
	 * Reads eLIS, stores the counts and sends the warnings that are due.
	 *
	 * @return array<string, int> licences in stock per product id
	 *
	 * @throws ElisError
	 */
	public function refresh(): array
	{
		$stock = $this->client->inventory();
		$now = AppTime::of(CarbonImmutable::now());
		// a product eLIS does not list has none in stock
		foreach ($stock + array_fill_keys(array_keys($this->watched()), 0) as $product => $valid) {
			ElisStock::updateOrCreate(['product_id' => (string) $product], ['valid' => max(0, $valid), 'read_at' => $now]);
		}
		$this->warn();

		return $stock;
	}

	/**
	 * The counts as last stored.
	 *
	 * @return array<string, array{valid: int, read_at: CarbonImmutable}>
	 */
	public function known(): array
	{
		$known = [];
		foreach (ElisStock::orderBy('product_id')->get() as $row) {
			$known[$row->product_id] = ['valid' => $row->valid, 'read_at' => CarbonImmutable::instance($row->read_at)];
		}

		return $known;
	}

	/**
	 * The counts, read from eLIS when the stored ones are older than `$seconds`. When eLIS does not
	 * answer, the stored ones as they are (none before the first read): a page must not fail on it.
	 *
	 * @return array<string, array{valid: int, read_at: CarbonImmutable}>
	 */
	public function recent(int $seconds = 60): array
	{
		$last = ElisStock::max('read_at');
		if ($last === null || CarbonImmutable::parse((string) $last, config('app.timezone'))->lessThan(CarbonImmutable::now()->subSeconds($seconds))) {
			try {
				$this->refresh();
			} catch (ElisError) {
				// the stored counts stand
			}
		}

		return $this->known();
	}

	/**
	 * Takes a delivery off the stored counts, so the warning does not wait for the next read.
	 *
	 * @param  array<string, int>  $quantities
	 */
	public function took(array $quantities): void
	{
		foreach ($quantities as $product => $quantity) {
			$row = ElisStock::find($product);
			$row?->update(['valid' => max(0, $row->valid - $quantity)]);
		}
		$this->warn();
	}

	/**
	 * The watched products at or under their threshold, by the stored counts.
	 *
	 * @return array<string, int> product id => licences left
	 */
	public function low(): array
	{
		$low = [];
		$rows = ElisStock::whereIn('product_id', array_keys($this->watched()))->get()->keyBy('product_id');
		foreach ($this->watched() as $product => $threshold) {
			if (isset($rows[$product]) && $rows[$product]->valid <= $threshold) {
				$low[$product] = $rows[$product]->valid;
			}
		}

		return $low;
	}

	/** One mail for the products that just fell to their threshold; a product above it may warn again. */
	private function warn(): void
	{
		$watched = $this->watched();
		$due = [];
		foreach (ElisStock::whereIn('product_id', array_keys($watched))->get() as $row) {
			$low = $row->valid <= $watched[$row->product_id];
			if ($low && $row->alerted_at === null) {
				$due[$row->product_id] = $row->valid;
				$row->update(['alerted_at' => AppTime::of(CarbonImmutable::now())]);
			} elseif (! $low && $row->alerted_at !== null) {
				$row->update(['alerted_at' => null]);
			}
		}
		$to = config('swops.elis.alert_to');
		if ($due !== [] && filled($to)) {
			ksort($due);
			try {
				Mail::to((string) $to)->send(new ElisLowStock($due));
			} catch (Throwable $e) {
				report($e);    // a warning that cannot be sent must not stop a delivery or the customer's mail
			}
		}
	}

	/** @return array<string, int> */
	private function watched(): array
	{
		return array_map(intval(...), (array) config('swops.elis.low_stock', []));
	}
}
