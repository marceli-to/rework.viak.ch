<?php

declare(strict_types=1);

namespace App\Support\Accounting;

use App\Enums\InvoiceItemType;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Support\Documents\QrBill;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Run My Accounts, the real thing ([[AccountingSystem]]).
 *
 * Refuses to exist without credentials rather than falling back to doing
 * nothing — a silent no-op here would mean invoices that a customer has and
 * the books do not, which is worse than an error. The service provider only
 * ever hands this out in production.
 *
 * The payload follows what legacy sent, because the books already contain 569
 * entries in this shape and an export that changes format mid-history is not
 * an export anybody can reconcile:
 *
 * - `invnumber` — `VIAK_000123`, plus `_STORNO` for a reversal
 * - `ordnumber` — the booking number, where there is one. A licence sale has
 *   no booking; the field goes out empty rather than inventing a number.
 * - `description` — what was sold, then a link to the invoice PDF, as legacy
 *   sent it: the bookkeeping checks each entry against its document
 *   ([[DocumentController::publicInvoice]]).
 * - `incomeentries` — **net** amounts, one entry per income account: 3400
 *   (Dienstleistungserlöse) for courses, 3200 (Handelserlöse) for licences,
 *   so an invoice with both is split (VIAK's bookkeeping, 2026-12-15).
 *   Legacy sent the invoice total here, which was only right because it also
 *   sent no VAT; with `taxincluded` false the books add the tax entry on top,
 *   so a gross amount here counts the VAT twice.
 * - `taxentries` — VAT, account 22011 (8.1 %; 2201 is the old 7.7 % account).
 *   Legacy hard-coded "0.00" here, which was true for courses and wrong for
 *   all 29 rentals; this sends the real figure, and a mixed invoice sends the
 *   sum of its taxed lines.
 * - `dcn` — the QR reference the invoice's payment slip carries, 27 digits
 *   and no spaces ([[QrBill::reference]]). Run My Accounts matches a bank
 *   payment to its invoice by this number and the amount; without it a payment
 *   that brings only the reference lands on 1099 *Unklare Beträge* with
 *   «Kein passender OP gefunden». Legacy sent it: VIAK_000612, paid by QR
 *   reference alone on 2026-11-26, was matched the same morning, while
 *   VIAK_000618, the rework's, was not (2026-12-17). A reversal carries none;
 *   nobody pays a Storno.
 */
class RunMyAccounts implements AccountingSystem
{
	/** Dienstleistungserlöse (Schulungen). */
	private const string INCOME_SERVICES = '3400';

	/** Handelserlöse: software licences. */
	private const string INCOME_TRADE = '3200';

	/** MWST 8.1 %. */
	private const string TAX_ACCOUNT = '22011';

	public function __construct(
		private readonly string $baseUrl,
		private readonly string $apiKey,
		private readonly string $createPath,
		private readonly string $statusPath,
		private readonly string $paymentPath = '',
		private readonly string $prefix = 'VIAK_',
	) {
		if ($this->baseUrl === '' || $this->apiKey === '') {
			throw new RuntimeException('Run My Accounts is not configured. Refusing to post invoices nowhere.');
		}
	}

	public function record(Invoice $invoice, bool $cancellation = false): void
	{
		$response = Http::withToken($this->apiKey)
			->acceptJson()
			->post($this->baseUrl.$this->createPath, $this->payload($invoice, $cancellation));

		$response->throw();
	}

	public function statusOf(Invoice $invoice): ?InvoiceStatus
	{
		$url = $this->baseUrl.str_replace('%INVOICE_NO%', $this->number($invoice), $this->statusPath);

		$response = Http::withToken($this->apiKey)->acceptJson()->get($url);

		if (! $response->successful()) {
			return null;
		}

		return InvoiceStatus::tryFrom((string) $response->json('status'));
	}

	/**
	 * Legacy's payload, field for field: the card payments arrive on account
	 * 1107, Stripe's clearing account, not the bank's.
	 */
	public function recordPayment(Invoice $invoice): void
	{
		$url = $this->baseUrl.str_replace('%INVOICE_NO%', $this->number($invoice), $this->paymentPath);

		Http::withToken($this->apiKey)->acceptJson()->post($url, [
			'datepaid' => ($invoice->paid_at ?? now())->toIso8601String(),
			'amount_paid' => (string) $invoice->grand_total,
			'memo' => 'Zahlung via '.$invoice->paidOnlineWith(),
			'payment_accno' => '1107',
		])->throw();
	}

	public function reverse(Invoice $invoice, bool $paid): void
	{
		$this->record($invoice, cancellation: true);

		if ($paid) {
			return;
		}

		$this->close($this->number($invoice).'_STORNO', '-'.$invoice->grand_total);
		$this->close($this->number($invoice), (string) $invoice->grand_total);
	}

	/** Legacy's `CloseInvoice`: a payment on account 1090, memo *STORNO*. */
	private function close(string $number, string $amount): void
	{
		Http::withToken($this->apiKey)->acceptJson()->post($this->baseUrl.str_replace('%INVOICE_NO%', $number, $this->paymentPath), [
			'datepaid' => now()->toIso8601String(),
			'amount_paid' => $amount,
			'memo' => 'STORNO',
			'payment_accno' => '1090',
		])->throw();
	}

	/** @return array<string, mixed> */
	private function payload(Invoice $invoice, bool $cancellation): array
	{
		$invoice->loadMissing('items.itemable', 'user', 'companyCourse');
		$vat = $this->signed((string) $invoice->vat, $cancellation);

		return [
			'invnumber' => $this->number($invoice).($cancellation ? '_STORNO' : ''),
			'ordnumber' => $invoice->items->first()?->reference ?? '',
			'dcn' => $cancellation ? '' : (new QrBill)->reference($invoice),
			'currency' => 'CHF',
			'ar_accno' => '1100',
			'transdate' => $invoice->date->toIso8601String(),
			'duedate' => $invoice->due_at?->toIso8601String(),
			'description' => $invoice->items->map(fn (InvoiceItem $item) => $item->label())->implode('; ').' (<a href="'.route('documents.public-invoice', $invoice).'" target="_blank">Rechnung</a>)',
			'taxincluded' => 'false',
			'customer' => [
				'customernumber' => $this->customerNumber($invoice),
				'name' => $this->customerName($invoice),
			],
			'incomeentries' => [
				'incomeentry' => $this->incomeEntries($invoice, $cancellation),
			],
			'taxentries' => [
				'taxentry' => [
					'amount' => $vat,
					'tax_accno' => self::TAX_ACCOUNT,
				],
			],
		];
	}

	/**
	 * The net of the lines, summed per income account. One account goes out
	 * as a single entry, the shape every invoice so far was posted in; only
	 * an invoice with both kinds of line sends a list.
	 *
	 * @return array<string, string>|list<array<string, string>>
	 */
	private function incomeEntries(Invoice $invoice, bool $cancellation): array
	{
		$sums = [];

		foreach ($invoice->items as $item) {
			$account = $this->incomeAccount($item->type);
			$sums[$account] = bcadd($sums[$account] ?? '0.00', $item->taxableAmount(), 2);
		}

		// No lines to go by: the total less its VAT, as a service.
		if ($sums === []) {
			$sums[self::INCOME_SERVICES] = bcsub((string) $invoice->grand_total, (string) $invoice->vat, 2);
		}

		$entries = [];

		foreach ($sums as $account => $amount) {
			$entries[] = [
				'amount' => $this->signed($amount, $cancellation),
				'income_accno' => (string) $account,
				'description' => '',
			];
		}

		return count($entries) === 1 ? $entries[0] : $entries;
	}

	/**
	 * A licence is goods sold on; everything else VIAK bills is its own
	 * service. The laptop rental and a Firmenkurs's extra lines stay on 3400,
	 * where they have always been posted.
	 */
	private function incomeAccount(InvoiceItemType $type): string
	{
		return match ($type) {
			InvoiceItemType::Licence => self::INCOME_TRADE,
			InvoiceItemType::Course, InvoiceItemType::Rental, InvoiceItemType::Other => self::INCOME_SERVICES,
		};
	}

	/** Negated for a reversal. */
	private function signed(string $amount, bool $cancellation): string
	{
		return $cancellation ? bcsub('0.00', $amount, 2) : $amount;
	}

	/**
	 * The account's id, as legacy filed every customer; a Firmenkurs is its own
	 * customer, the company being a one-off address, with an `F` in front so
	 * it can never meet an account's number ([[16-firmenkurse]]).
	 */
	private function customerNumber(Invoice $invoice): string
	{
		return $invoice->company_course_id !== null ? $this->prefix.'F'.$invoice->company_course_id : $this->prefix.$invoice->user_id;
	}

	/**
	 * The account's company where it has one, as the bookkeeping names the
	 * customers it files itself; the person otherwise (Christoph, 2026-12-17).
	 * The account's and not the invoice address's: the number is the
	 * account's, and one account billed to its employer and then to a RAV
	 * would change names from entry to entry. `name` holds 64 characters.
	 */
	private function customerName(Invoice $invoice): string
	{
		$company = trim((string) $invoice->user?->company);

		return mb_substr($company !== '' ? $company : (string) $invoice->customerName(), 0, 64);
	}

	private function number(Invoice $invoice): string
	{
		return $this->prefix.$invoice->number;
	}
}
