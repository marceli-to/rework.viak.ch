<?php

declare(strict_types=1);

namespace Tests\Feature\Swops\Support;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\LicenceOrder;
use App\Models\LicenceOrderItem;
use App\Models\LicenceProduct;
use App\Models\LicenceVariant;
use App\Models\Manufacturer;
use App\Models\User;
use App\Support\Slug;
use App\Swops\Domain\ComLineMail;
use App\Swops\Domain\ShopNumber;
use App\Swops\Engine\Engine;
use App\Swops\Models\SupplierArticle;
use App\Swops\Models\SwopsLine;
use App\Swops\Models\SwopsMail;
use App\Swops\Orders\Orders;
use App\Swops\Support\AppTime;
use App\Swops\Support\State;
use App\Swops\Tools\ToolDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Unit\Swops\Fixtures\ComLineBodies;

/**
 * Static test helpers over the app's models, mirroring the top of `flow/tests/test_engine.py`
 * (`raw_order`, `setup`, `ordered`, `bought_ahead`, `with_items`, `mk`, `viak_mail`, `invoice`,
 * `confirmation`, `status`, `at`) and of `core/tests/test_tools.py` (`staging`, `moment`,
 * `toolMails`). They are static methods, not global functions, because Pest loads every test file
 * in one process.
 */
final class Fixtures
{
	public const MXO_CONF = '1/ZS-653192/100,00/Maxon One Renewal (NFL) (1Y) */R-MXO-Y';

	public const CHAOS_CONF = '2/ZS-670008/200,00/Chaos V-Ray Premium Annual */CS00PRANSCL001';

	public const MXO_STATUS = '1/ZS-653192/Maxon One Renewal (NFL) (1Y) */R-MXO-Y';

	public const CHAOS_STATUS = '2/ZS-670008/Chaos V-Ray Premium Annual */CS00PRANSCL001';

	/** uuid, sku, article no, quantity */
	public const MXO = ['u-mxo', 'MXO-1', 'MXO-Y', 1];

	public const CHAOS = ['u-chaos', 'CHA-1', 'CS00PRANSCL001', 2];

	private const SUPPLIER_ADDRESS = 'wiesbaden@comline-shop.de';

	/** The staging line title of `staging_order` in `core/tests/test_standin.py`. */
	public const STAGING_TITLE = 'V-Ray, Einzelpersonen, Jahresmietlizenz, Einzelplatz (named)';

	/** Manufacturer, product and variant for `MXO-1`, `CHA-1` and `ENS-1`, plus their supplier articles. Safe to call again. */
	public static function products(): void
	{
		foreach ([['Maxon', 'MXO-1', 'MXO-Y'], ['Chaos', 'CHA-1', 'CS00PRANSCL001'], ['Chaos', 'ENS-1', 'ENS-1Y']] as [$maker, $sku, $article]) {
			self::product($maker, $sku, $article);
		}
	}

	/** Manufacturer, product and variant for `$sku`, plus its supplier article when `$article` is given. Safe to call again. */
	public static function product(string $maker, string $sku, ?string $article): void
	{
		if ($article !== null) {
			SupplierArticle::updateOrCreate(['sku' => $sku], ['article_no' => $article, 'checked' => true]);
		}
		if (LicenceVariant::withTrashed()->where('sku', $sku)->exists()) {
			return;
		}
		$manufacturer = Manufacturer::query()->get()->first(fn (Manufacturer $m) => $m->getTranslation('title', 'de') === $maker)
			?? Manufacturer::create(['title' => ['de' => $maker], 'order' => 0, 'publish' => true]);
		$product = LicenceProduct::factory()->create([
			'manufacturer_id' => $manufacturer->id,
			'title' => ['de' => $sku],
			'slug' => Slug::forTitles(['de' => $sku]),
		]);
		LicenceVariant::factory()->create(['licence_product_id' => $product->id, 'sku' => $sku, 'price' => '450.00']);
	}

	/** `MOMENT` of `core/tests/test_standin.py`: Tuesday 10.11.2026, 09:00 UTC. */
	public static function moment(): CarbonImmutable
	{
		return CarbonImmutable::create(2026, 11, 10, 9, 0, 0, 'UTC');
	}

	/**
	 * Port of `staging_order` (`core/tests/test_standin.py`) as `make_ctx` (`core/tests/test_tools.py`)
	 * leaves it: an order for "Muster AG" whose licences go to `lizenz@example.test`, and each line with
	 * `supplier_order_no` CL-4711, `licence_end_estimated`, nothing ordered and no licence end. Each line
	 * is `[uuid, sku, title, quantity]`. The article no comes from the supplier map, so the reference's
	 * per-line article nos are skus here: `CHA-1001` (Chaos, V-RAY-1Y), `CHA-1002` (Chaos, none),
	 * `MAX-1` (Maxon, C4D-1Y) and `RHI-1` (McNeel, so the path is elis). The invoice number is `R8`
	 * for `000008` (the app's column holds six characters).
	 *
	 * @param  list<array{0: string, 1: string, 2: string, 3: int}>  $lines
	 */
	public static function staging(array $lines = [['l-o-1', 'CHA-1001', self::STAGING_TITLE, 1]], string $number = '000008', string $payment = 'paid'): LicenceOrder
	{
		foreach ([['Chaos', 'CHA-1001', 'V-RAY-1Y'], ['Chaos', 'CHA-1002', null], ['Maxon', 'MAX-1', 'C4D-1Y'], ['McNeel', 'RHI-1', null]] as [$maker, $sku, $article]) {
			self::product($maker, $sku, $article);
		}
		$order = self::order((string) ShopNumber::normalize($number), array_map(fn (array $l) => [$l[0], $l[1], null, $l[3]], $lines), $payment);
		$order->update(['delivery_email' => 'lizenz@example.test']);
		foreach ($lines as [$uuid, , $title]) {
			$item = $order->items->firstWhere('uuid', $uuid);
			$item->update(['title' => $title]);
			SwopsLine::create(['licence_order_item_id' => $item->id, 'supplier_order_no' => 'CL-4711', 'licence_end_estimated' => true]);
		}

		return $order->refresh();
	}

	/**
	 * The `MAILS` of `core/tests/test_tools.py` (invented): a customer's question and her reply, and
	 * ComLine's status mail with VIAK's answer in its thread. The quoted writer in m1 is "Verkauf".
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function toolMails(): array
	{
		return [
			'm1' => ['id' => 'm1', 'date' => '2026-11-09T08:00:00+00:00', 'from' => 'Anna <anna@example.test>',
				'to' => ['hallo@example.test'], 'cc' => [], 'subject' => 'Frage', 'thread_id' => 't1', 'reply_to' => null,
				'body' => "Grüezi\nWo ist meine Lizenz?\n\nAm 08.11.2026 schrieb Verkauf:\n> alt\nalter Text"],
			'm2' => ['id' => 'm2', 'date' => '2026-11-10T08:00:00+00:00', 'from' => 'anna@example.test',
				'to' => ['hallo@example.test'], 'cc' => [], 'subject' => 'Re: Frage', 'thread_id' => 't1',
				'reply_to' => 'Anna Privat <anna.privat@example.test>', 'body' => "Danke\n> zitat"],
			'c1' => ['id' => 'c1', 'date' => '2026-11-09T09:00:00+00:00', 'from' => 'ComLine <wiesbaden@comline-shop.de>',
				'to' => ['3d@example.test'], 'cc' => [], 'subject' => 'Lieferstatus zu Ihrem ComLine-Auftrag 40000001 (Shop 000008)',
				'thread_id' => 't2', 'reply_to' => null, 'body' => 'Ihr Auftrag wurde ausgeliefert.'],
			'c2' => ['id' => 'c2', 'date' => '2026-11-09T10:00:00+00:00', 'from' => 'Shop <3d@example.test>',
				'to' => ['wiesbaden@comline-shop.de'], 'cc' => [], 'subject' => 'AW: Lieferstatus', 'thread_id' => 't2',
				'reply_to' => null, 'body' => 'Danke'],
		];
	}

	/**
	 * An app order for "Muster AG", placed at the reference's staging date (01.11.2026, 10:15 UTC,
	 * `staging_order` in `core/tests/test_standin.py`), so VIAK's order mails of the tests are dated
	 * after it (R89). Each line is `[uuid, sku, article no, quantity]`; the article no is not stored on
	 * the order (it comes from the supplier map). `$payment` is `open`, `paid` or `cancelled`.
	 *
	 * @param  list<array{0: string, 1: ?string, 2: ?string, 3: int}>  $lines
	 */
	public static function order(string $number = '91001', array $lines = [self::MXO], string $payment = 'open'): LicenceOrder
	{
		self::products();
		$user = User::query()->where('email', 'kunde@example.test')->first()
			?? User::factory()->create(['first_name' => 'Muster', 'last_name' => 'AG', 'email' => 'kunde@example.test']);
		$net = array_reduce($lines, fn (string $sum, array $l) => bcadd($sum, bcmul('450.00', (string) $l[3], 2), 2), '0.00');
		$invoice = Invoice::factory()->create([
			'number' => 'R'.$number,
			'user_id' => $user->id,
			'status' => match ($payment) {
				'paid' => InvoiceStatus::Paid,
				'cancelled' => InvoiceStatus::Cancelled,
				default => InvoiceStatus::Open,
			},
			'net' => $net,
			'grand_total' => $net,
		]);
		$order = new LicenceOrder([
			'number' => ShopNumber::pad(ShopNumber::normalize($number)),
			'user_id' => $user->id,
			'invoice_id' => $invoice->id,
			'delivery_email' => 'kunde@example.test',
		]);
		$order->created_at = AppTime::of(CarbonImmutable::parse('2026-11-01T10:15:00+00:00'));
		$order->save();
		foreach (array_values($lines) as $i => [$uuid, $sku, , $quantity]) {
			$item = new LicenceOrderItem;
			$item->forceFill([
				'uuid' => $uuid,
				'licence_order_id' => $order->id,
				'licence_variant_id' => $sku === null ? null : LicenceVariant::where('sku', $sku)->value('id'),
				'title' => $sku === null ? 'Freie Position' : "{$sku} Jahresmietlizenz",
				'sku' => $sku,
				'price' => '450.00',
				'quantity' => $quantity,
				'position' => $i + 1,
			])->save();
		}

		return $order->refresh();
	}

	/** uuid, sku, article no (none: eLIS has no ComLine article), quantity */
	public const RHINO_UPGRADE = ['u-r90u', 'RHN-1013', null, 2];

	public const RHINO_FULL = ['u-r90', 'RHN-1003', null, 1];

	public const RHINO_EDU = ['u-r90e', 'RHN-1091', null, 1];

	public const RHINO_LAB = ['u-lab', 'RHN-1093', null, 1];

	/** McNeel's products of the eLIS tests: Rhino 9 upgrade and full version, EDU and Lab (both marked as education). Safe to call again. */
	public static function rhino(): void
	{
		foreach (['RHN-1013', 'RHN-1003', 'RHN-1091', 'RHN-1093'] as $sku) {
			self::product('McNeel', $sku, null);
		}
		LicenceVariant::whereIn('sku', ['RHN-1091', 'RHN-1093'])->update(['education' => true]);
	}

	/**
	 * An order of Rhino lines (path eLIS), paid unless said otherwise; other lines may be mixed in.
	 *
	 * @param  list<array{0: string, 1: ?string, 2: ?string, 3: int}>  $lines
	 */
	public static function rhinoOrder(string $number = '91001', array $lines = [self::RHINO_UPGRADE], string $payment = 'paid'): LicenceOrder
	{
		self::rhino();

		return self::order($number, $lines, $payment);
	}

	/** Sets the invoice to paid and saves it, as the app does before a payment event. */
	public static function paid(LicenceOrder $order): void
	{
		$order->invoice->status = InvoiceStatus::Paid;
		$order->invoice->save();
	}

	/**
	 * The engine of `setup()` in `flow/tests/test_engine.py`, over the real tools or a double. The
	 * reference's `setup()` also builds the orders: here they are `order()` calls.
	 */
	public static function engine(bool $requireDkim = true, ?string $maxOrderChf = null, ?ToolDispatcher $tools = null): Engine
	{
		return new Engine($tools ?? new ToolDispatcher, $requireDkim, $maxOrderChf);
	}

	/**
	 * `ordered()`: each order paid (the app is paid before the event) and sent to ComLine by rule 1
	 * at day 0.
	 */
	public static function ordered(Engine $engine, LicenceOrder ...$orders): Engine
	{
		foreach ($orders as $order) {
			self::paid($order);
			expect($engine->onPaid($order->number, 'pay:'.$order->number, self::at(0))->kind)->toBe('act');
		}

		return $engine;
	}

	/** `bought_ahead()`: every line ordered from ComLine at day 0, before the payment (R30); not paid. */
	public static function boughtAhead(LicenceOrder ...$orders): void
	{
		foreach ($orders as $order) {
			foreach ((new Orders)->find($order->number)->lines() as $line) {
				$line->state()->update(['supplier_ordered_at' => AppTime::of(self::at(0))]);
			}
		}
	}

	/** No delivery address: neither the order's nor the account's e-mail (the app falls back to it). */
	public static function noDeliveryAddress(LicenceOrder $order): void
	{
		$order->update(['delivery_email' => null]);
		$order->user->update(['email' => '']);
	}

	/**
	 * A fresh world inside one test, like a second `setup()` of the reference: the app's licence
	 * orders and their invoices, the users left without an e-mail, and every Software Ops row are
	 * deleted. Products, supplier articles and the customer stay.
	 */
	public static function fresh(): void
	{
		foreach (['swops_outcomes', 'swops_events', 'swops_actions', 'swops_alerts', 'swops_state', 'swops_mails', 'licence_orders', 'invoices'] as $table) {
			DB::table($table)->delete();
		}
		DB::table('users')->where('email', '')->delete();
	}

	/** @param  array<string, mixed>  $mail */
	public static function stored(array $mail): SwopsMail
	{
		return SwopsMail::fromMailArray($mail);
	}

	public static function manage(): void
	{
		config([
			'swops.managed_since' => '2000-01-01',
			'swops.enabled' => true,
			'swops.mode' => 'simulate',    // the ported reference tests expect the reference behaviour
		]);
	}

	/** A fetch just covered everything up to now: the processor handles every event up to now. */
	public static function fetched(): void
	{
		State::put(State::MAIL_FETCH, CarbonImmutable::now()->addSeconds((int) config('swops.gmail.lag_seconds')));
	}

	/** Day 0 is Monday 16.11.2026, in UTC as in the reference tests. */
	public static function at(int $day, int $hour = 9, int $minute = 0): CarbonImmutable
	{
		return CarbonImmutable::create(2026, 11, 16, $hour, $minute, 0, 'UTC')->addDays($day);
	}

	/**
	 * @param  array<string, mixed>  $extra
	 * @return array<string, mixed>
	 */
	public static function mk(string $mid, string $subject, string $body, string $sender = ComLineMail::LOGISTICS, array $extra = []): array
	{
		return array_merge([
			'id' => $mid, 'date' => '2026-11-16T10:00:00+00:00', 'from' => "ComLine <{$sender}>",
			'to' => 'hallo@example.test', 'subject' => $subject, 'body' => $body, 'thread_id' => 't-'.$mid,
			'dkim' => 'pass',
		], $extra);
	}

	/**
	 * A mail VIAK sent (a VIAK domain is what makes it VIAK's), by default to ComLine's order address.
	 *
	 * @return array<string, mixed>
	 */
	public static function viakMail(string $mid, string $subject, string $to = self::SUPPLIER_ADDRESS, string $sender = 'Verkauf <verkauf@viak.ch>', ?CarbonImmutable $when = null): array
	{
		return [
			'id' => $mid, 'date' => ($when ?? self::at(0, 8))->toIso8601String(), 'from' => $sender, 'to' => $to,
			'subject' => $subject, 'body' => "Grüezi\nbitte bestellen.", 'thread_id' => 't-'.$mid,
		];
	}

	/** @return array<string, mixed> */
	public static function invoice(string $mid, string $invoiceNo = '38000001', string $shop = '91001'): array
	{
		return self::mk(
			$mid,
			"Ihre ComLine Rechnung {$invoiceNo} | 15000001 | {$shop}",
			str_replace('91001', $shop, ComLineBodies::INVOICE_BODY),
			ComLineMail::INVOICES,
		);
	}

	/**
	 * @param  list<string>  $items
	 * @return array<string, mixed>
	 */
	public static function confirmation(string $mid, string $shop = '91001', string $orderNo = '57000001', array $items = [self::MXO_CONF]): array
	{
		$body = self::withItems(ComLineBodies::CONFIRMATION_BODY, $items);
		$body = str_replace(['91001 / Muster AG', '57000001'], ["{$shop} / Muster AG", $orderNo], $body);

		return self::mk($mid, ComLineBodies::CONF_SUBJECT, $body);
	}

	/**
	 * @param  list<string>  $items
	 * @return array<string, mixed>
	 */
	public static function status(string $mid, string $shop = '91001', string $orderNo = '57000001', array $items = [self::MXO_STATUS]): array
	{
		$body = str_replace('Bestellnummer: 91001', "Bestellnummer: {$shop}", self::withItems(ComLineBodies::STATUS_BODY, $items));

		return self::mk($mid, "Lieferstatus zu Ihrem ComLine-Auftrag {$orderNo}", $body);
	}

	/** Replaces the item lines under the "Menge/Artikel/" header (up to the next empty line). */
	public static function withItems(string $body, array $itemLines): string
	{
		$lines = explode("\r", $body);
		$start = null;
		foreach ($lines as $i => $line) {
			if (str_starts_with($line, 'Menge/Artikel/')) {
				$start = $i + 1;
				break;
			}
		}
		$end = $start;
		while ($lines[$end] !== '') {
			$end++;
		}

		return implode("\r", [...array_slice($lines, 0, $start), ...$itemLines, ...array_slice($lines, $end)]);
	}
}
