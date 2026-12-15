<?php

declare(strict_types=1);

namespace Tests\Feature\Swops\Replay;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\LicenceOrder;
use App\Models\LicenceOrderItem;
use App\Models\LicenceProduct;
use App\Models\LicenceVariant;
use App\Models\Manufacturer;
use App\Models\User;
use App\Support\Slug;
use App\Swops\Domain\ShopNumber;
use App\Swops\Models\SupplierArticle;
use App\Swops\Models\SwopsLine;
use App\Swops\Models\SwopsOrder;
use App\Swops\Support\AppTime;
use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Builds the world of a reference trace in the app's tables (test database only): the products of
 * `products.json` with their supplier articles, and the orders of `world.json`, which are
 * `order_to_json` of `core/models.py` at the replay's start (`_world` in `flow/replay.py`), with the
 * automation fields as `SwopsOrder` and `SwopsLine` rows. Counterpart of the `StandIn(world, …)` of
 * `run_replay`. Every order is managed: `swops.managed_since` is the earliest order date.
 */
final class TraceSeeder
{
	/** `invoices.number`: `R` and five digits fit. */
	private const INVOICE_NUMBER_LENGTH = 6;

	public static function seed(string $folder): void
	{
		$products = self::json("{$folder}/products.json");
		$world = self::json("{$folder}/world.json");
		foreach ($world as $order) {
			$number = (string) ($order['invoice']['number'] ?? '');
			if (mb_strlen($number) > self::INVOICE_NUMBER_LENGTH) {
				throw new RuntimeException("invoice number {$number} of order {$order['number']} does not fit invoices.number");
			}
		}
		foreach ($products as $sku => $product) {
			self::product((string) $sku, $product);
		}
		$earliest = null;
		foreach ($world as $order) {
			$created = self::order($order);
			$earliest = $earliest === null || $created->lessThan($earliest) ? $created : $earliest;
		}
		config([
			'swops.enabled' => true,    // the observers turn the driver's payments into events
			'swops.managed_since' => $earliest?->format('Y-m-d H:i:s'),    // app time, as the column stores it
			'swops.require_dkim' => false,    // the export has no DKIM result
			'swops.mode' => 'simulate',    // the replay plays Software Ops alone, as the Python reference does
		]);
	}

	/** @param  array<string, mixed>  $p */
	private static function product(string $sku, array $p): void
	{
		$maker = (string) $p['manufacturer'];
		$manufacturer = Manufacturer::query()->get()->first(fn (Manufacturer $m) => $m->getTranslation('title', 'de') === $maker)
			?? Manufacturer::create(['title' => ['de' => $maker], 'order' => 0, 'publish' => true]);
		fake()->unique(true);    // the factory draws a unique default title from eight, a trace has more products
		$product = LicenceProduct::factory()->create([
			'manufacturer_id' => $manufacturer->id,
			'title' => ['de' => (string) $p['title']],
			'slug' => Slug::forTitles(['de' => "{$p['title']} {$sku}"]),
		]);
		LicenceVariant::factory()->create(['licence_product_id' => $product->id, 'sku' => $sku]);
		if (($p['supplier_article_no'] ?? null) !== null) {
			SupplierArticle::create(['sku' => $sku, 'article_no' => (string) $p['supplier_article_no'], 'checked' => true]);
		}
	}

	/**
	 * One trace order with its invoice, customer, lines and automation fields; returns its creation
	 * time as stored (to the second).
	 *
	 * @param  array<string, mixed>  $o
	 */
	private static function order(array $o): CarbonImmutable
	{
		$email = (string) $o['customer']['email'];
		$user = User::query()->where('email', $email)->first() ?? User::factory()->create(['email' => $email]);
		$invoice = null;
		if ($o['invoice'] !== null) {
			$invoice = Invoice::factory()->create([
				'number' => (string) $o['invoice']['number'],
				'user_id' => $user->id,
				'status' => InvoiceStatus::from((string) $o['invoice']['status']),
				'grand_total' => (string) $o['invoice']['grand_total'],
			]);
		}
		$order = new LicenceOrder([
			'number' => ShopNumber::pad(ShopNumber::normalize((string) $o['number'])),
			'user_id' => $user->id,
			'invoice_id' => $invoice?->id,
			'delivery_email' => $o['delivery_email'],
			'cancelled_at' => self::time($o['cancelled_at']),
			'entered_by' => null,
		]);
		$order->created_at = self::time($o['date']);
		$order->save();
		SwopsOrder::create([
			'licence_order_id' => $order->id,
			'paid_at' => self::time($o['automation']['paid_at']),
			'frozen' => (bool) $o['automation']['frozen'] || $o['refund'] !== null,
		]);
		foreach (array_values($o['items']) as $i => $line) {
			$item = new LicenceOrderItem;
			$item->forceFill([
				'uuid' => (string) $line['uuid'],
				'licence_order_id' => $order->id,
				'licence_variant_id' => $line['sku'] === null ? null : LicenceVariant::where('sku', $line['sku'])->value('id'),
				'title' => (string) $line['title'],
				'sku' => $line['sku'],
				'host' => $line['host'],
				'price' => (string) $line['price'],
				'quantity' => (int) $line['quantity'],
				'position' => $i + 1,
				'dispatched_at' => self::time($line['dispatched_at']),
			])->save();
			$a = $line['automation'];
			SwopsLine::create([
				'licence_order_item_id' => $item->id,
				'supplier_ordered_at' => self::time($a['supplier_ordered_at']),
				'confirmed_at' => self::time($a['confirmed_at']),
				'issued_at' => self::time($a['issued_at']),
				'supplier_order_no' => $a['supplier_order_no'],
				'licence_id' => $a['licence_id'],
				'licence_end' => $a['licence_end'],
				'licence_end_estimated' => (bool) $a['licence_end_estimated'],
				'renews_end' => $a['renews_end'],
			]);
		}

		return CarbonImmutable::instance($order->refresh()->created_at);
	}

	private static function time(?string $iso): ?CarbonImmutable
	{
		return $iso === null ? null : AppTime::of(CarbonImmutable::parse($iso));
	}

	/** @return array<array-key, mixed> */
	private static function json(string $file): array
	{
		return json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
	}
}
