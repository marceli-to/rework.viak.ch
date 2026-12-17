<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A line's quantity and unit price ([[03-invoices]], *Quantity on the line, and the VAT number*).
 *
 * Until now a licence line said `3 × Rhino, Upgrade` in its description and
 * carried the total alone. The invoice prints *Anzahl*, *Einzelpreis* and
 * *Preis* in columns of their own, so both are frozen on the line as the
 * description is. `unit_price` is null where a line is one thing at its net.
 *
 * **The licence lines already issued are moved over**: the `3 × ` leaves the
 * description and becomes the quantity, read off the order item the line was
 * made from. Only where the text and the amount agree with that item, so a
 * line that says anything else stays as it is. The PDFs already sent are
 * files and do not change; [[InvoiceItem::label]] still says `3 × …` wherever
 * a line is one text.
 */
return new class extends Migration
{
	private const LICENCE_ITEM = 'App\\Models\\LicenceOrderItem';

	public function up(): void
	{
		Schema::table('invoice_items', function (Blueprint $table) {
			$table->unsignedSmallInteger('quantity')->default(1)->after('position');
			$table->decimal('unit_price', 8, 2)->nullable()->after('quantity');
		});

		foreach ($this->licenceLines() as $line) {
			$prefix = $line->quantity.' × ';

			if (! str_starts_with($line->description, $prefix)
				|| bccomp(bcmul((string) $line->price, (string) $line->quantity, 2), (string) $line->net, 2) !== 0) {
				continue;
			}

			DB::table('invoice_items')->where('id', $line->id)->update([
				'description' => substr($line->description, strlen($prefix)),
				'quantity' => $line->quantity,
				'unit_price' => $line->price,
			]);
		}
	}

	public function down(): void
	{
		foreach (DB::table('invoice_items')->where('quantity', '>', 1)->get(['id', 'description', 'quantity']) as $line) {
			DB::table('invoice_items')->where('id', $line->id)->update([
				'description' => $line->quantity.' × '.$line->description,
			]);
		}

		Schema::table('invoice_items', function (Blueprint $table) {
			$table->dropColumn(['quantity', 'unit_price']);
		});
	}

	/** Issued licence lines of more than one, with the order item's own figures. */
	private function licenceLines(): iterable
	{
		return DB::table('invoice_items')
			->join('licence_order_items', 'licence_order_items.id', '=', 'invoice_items.itemable_id')
			->where('invoice_items.itemable_type', self::LICENCE_ITEM)
			->where('licence_order_items.quantity', '>', 1)
			->get([
				'invoice_items.id', 'invoice_items.description', 'invoice_items.net',
				'licence_order_items.quantity', 'licence_order_items.price',
			]);
	}
};
