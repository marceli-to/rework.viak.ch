<?php

declare(strict_types=1);

use App\Enums\InvoiceItemType;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use App\Support\Accounting\RunMyAccounts;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * What goes to the books, entry by entry ([[RunMyAccounts]]).
 *
 * The first licence sales from the new shop (2026-12-15) arrived as
 * 1'167.48 + 87.48 VAT on 3400/2201: the gross total as income with the VAT
 * on top, on the service account and the 7.7 % tax account. VIAK_000617 is
 * the first test here, with its real figures.
 *
 * No database: the invoice is built in memory and the HTTP client is faked,
 * so nothing here can reach Run My Accounts.
 */
function invoiceForTheBooks(array $lines): Invoice
{
	$items = collect($lines)->map(function (array $line, int $position) {
		$item = new InvoiceItem([
			'type' => $line[0],
			'description' => 'Line '.$position,
			'reference' => $line[3] ?? null,
			'position' => $position,
			'quantity' => $line[4] ?? 1,
			'net' => $line[1],
			'discount' => $line[2] ?? '0.00',
			'vat_rate' => $line[0]->vatRate(),
		]);

		return $item->computeAmounts()->setRelation('itemable', null);
	});

	$sum = fn (string $column) => $items->reduce(fn (string $carry, InvoiceItem $item) => bcadd($carry, (string) $item->{$column}, 2), '0.00');

	$invoice = new Invoice([
		'number' => '000617',
		'user_id' => 2711,
		'date' => '2026-12-15',
		'due_at' => '2026-12-25',
		'net' => $sum('net'),
		'discount' => $sum('discount'),
		'vat' => $sum('vat'),
		'grand_total' => $sum('total'),
	]);

	return $invoice
		->forceFill(['uuid' => '0b1f6c1e-5f0a-4c53-9d0e-2f7a1d6f3c11'])
		->setRelation('items', $items)
		->setRelation('user', new User(['firstname' => 'Test', 'name' => 'Kunde']))
		->setRelation('companyCourse', null);
}

function postedToTheBooks(Invoice $invoice, bool $cancellation = false): array
{
	Http::fake(['*' => Http::response([], 200)]);

	$books = new RunMyAccounts(
		baseUrl: 'https://books.test',
		apiKey: 'not-a-real-key',
		createPath: '/invoices',
		statusPath: '/invoices/%INVOICE_NO%',
		paymentPath: '/invoices/%INVOICE_NO%/payments',
	);

	$books->record($invoice, $cancellation);

	$payload = [];
	Http::assertSent(function (Request $request) use (&$payload) {
		$payload = $request->data();

		return $request->url() === 'https://books.test/invoices';
	});

	return $payload;
}

it('posts a licence sale net on 3200, with the VAT on 22011', function () {
	// VIAK_000617: 3 × Rhino upgrade, 1'080.00 + 87.48 = 1'167.48.
	$payload = postedToTheBooks(invoiceForTheBooks([[InvoiceItemType::Licence, '1080.00']]));

	expect($payload['taxincluded'])->toBe('false')
		->and($payload['incomeentries']['incomeentry'])->toBe([
			'amount' => '1080.00',
			'income_accno' => '3200',
			'description' => '',
		])
		->and($payload['taxentries']['taxentry'])->toBe([
			'amount' => '87.48',
			'tax_accno' => '22011',
		]);
});

it('posts a course on 3400, without VAT', function () {
	$payload = postedToTheBooks(invoiceForTheBooks([[InvoiceItemType::Course, '1450.00']]));

	expect($payload['incomeentries']['incomeentry'])->toMatchArray(['amount' => '1450.00', 'income_accno' => '3400'])
		->and($payload['taxentries']['taxentry']['amount'])->toBe('0.00');
});

it('keeps a course and its laptop rental on 3400, in one entry', function () {
	$payload = postedToTheBooks(invoiceForTheBooks([
		[InvoiceItemType::Course, '1450.00'],
		[InvoiceItemType::Rental, '80.00'],
	]));

	expect($payload['incomeentries']['incomeentry'])->toMatchArray(['amount' => '1530.00', 'income_accno' => '3400'])
		->and($payload['taxentries']['taxentry']['amount'])->toBe('6.48');
});

it('splits an invoice with a course and a licence between 3400 and 3200', function () {
	$invoice = invoiceForTheBooks([
		[InvoiceItemType::Course, '1450.00'],
		[InvoiceItemType::Licence, '360.00'],
	]);

	$payload = postedToTheBooks($invoice);
	$entries = $payload['incomeentries']['incomeentry'];

	expect($entries)->toBe([
		['amount' => '1450.00', 'income_accno' => '3400', 'description' => ''],
		['amount' => '360.00', 'income_accno' => '3200', 'description' => ''],
	]);

	// What the books add up has to be what the customer was billed.
	$posted = bcadd(bcadd($entries[0]['amount'], $entries[1]['amount'], 2), $payload['taxentries']['taxentry']['amount'], 2);

	expect($posted)->toBe((string) $invoice->grand_total);
});

it('posts the amount after the discount', function () {
	$payload = postedToTheBooks(invoiceForTheBooks([[InvoiceItemType::Licence, '1080.00', '80.00']]));

	expect($payload['incomeentries']['incomeentry']['amount'])->toBe('1000.00')
		->and($payload['taxentries']['taxentry']['amount'])->toBe('81.00');
});

it('negates every entry of a reversal', function () {
	$payload = postedToTheBooks(invoiceForTheBooks([[InvoiceItemType::Licence, '1080.00']]), cancellation: true);

	expect($payload['invnumber'])->toBe('VIAK_000617_STORNO')
		->and($payload['incomeentries']['incomeentry']['amount'])->toBe('-1080.00')
		->and($payload['taxentries']['taxentry']['amount'])->toBe('-87.48');
});

/**
 * The bookkeeping checks each entry against its invoice, so the entry links
 * to the PDF, as legacy's did ([[DocumentController::publicInvoice]]).
 */
it('links the entry to the invoice PDF', function () {
	$payload = postedToTheBooks(invoiceForTheBooks([[InvoiceItemType::Licence, '1080.00']]));

	expect($payload['description'])->toBe(
		'Line 0 (<a href="'.url('/dokumente/rechnung/0b1f6c1e-5f0a-4c53-9d0e-2f7a1d6f3c11').'" target="_blank">Rechnung</a>)'
	);
});

/**
 * Christoph, 2026-12-17: the books showed every shop customer as a person,
 * beside the companies the bookkeeping files itself.
 */
it('names the customer by the company of the account, and by the person where there is none', function () {
	$invoice = invoiceForTheBooks([[InvoiceItemType::Licence, '360.00']]);

	$invoice->setRelation('user', new User(['first_name' => 'Anna', 'last_name' => 'Muster']));
	expect(postedToTheBooks($invoice)['customer'])->toBe(['customernumber' => 'VIAK_2711', 'name' => 'Anna Muster']);

	$invoice->setRelation('user', new User(['first_name' => 'Anna', 'last_name' => 'Muster', 'company' => 'Muster AG']));
	expect(postedToTheBooks($invoice)['customer'])->toBe(['customernumber' => 'VIAK_2711', 'name' => 'Muster AG']);

	// `name` is TEXT(64) in Run My Accounts.
	$invoice->setRelation('user', new User(['company' => str_repeat('Ä', 70)]));
	expect(mb_strlen(postedToTheBooks($invoice)['customer']['name']))->toBe(64);
});

/**
 * VIAK_000618 was paid by QR reference alone on 2026-12-17 and landed on 1099
 * unmatched: the books did not know the reference. It goes with the entry now,
 * exactly as the slip prints and encodes it.
 */
it('gives the books the QR reference of the payment slip, without spaces', function () {
	$invoice = invoiceForTheBooks([[InvoiceItemType::Licence, '1080.00']]);

	expect(postedToTheBooks($invoice)['dcn'])->toBe('000000000000000000000006170')
		->toBe((new App\Support\Documents\QrBill)->reference($invoice))
		->and(postedToTheBooks($invoice, cancellation: true)['dcn'])->toBe('');

	$invoice->number = '000618';
	expect(postedToTheBooks($invoice)['dcn'])->toBe('000000000000000000000006181');
});

/** The quantity is a field of the line now, and the entry's one text still names it ([[InvoiceItem::label]]). */
it('says how many of a line were sold', function () {
	$payload = postedToTheBooks(invoiceForTheBooks([[InvoiceItemType::Licence, '1080.00', '0.00', null, 3]]));

	expect($payload['description'])->toStartWith('3 × Line 0 (');
});
