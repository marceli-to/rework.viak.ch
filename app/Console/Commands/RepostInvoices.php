<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Support\Accounting\AccountingSystem;
use Illuminate\Console\Command;

/**
 * Posts an invoice to the books a second time ([[AccountingSystem]]).
 *
 * For an entry that went out wrong and was **deleted in Run My Accounts**:
 * first used for the licence invoices of 2026-12-15, posted gross on the
 * wrong accounts ([[03-invoices]]). The invoice is posted as it would be
 * today, and its card payment after it, where it had one.
 *
 * Refuses an invoice the books still answer for, because a second entry
 * under the same number is the one thing this must not produce. Run by hand,
 * in production; anywhere else the fake takes it and nothing is posted.
 */
class RepostInvoices extends Command
{
	protected $signature = 'invoices:repost {numbers* : Invoice numbers, with or without the VIAK_ prefix}';

	protected $description = 'Post invoices to the accounting system again, after their entries were deleted there';

	public function handle(AccountingSystem $accounting): int
	{
		$prefix = (string) config('services.run_my_accounts.prefix');
		$failed = false;

		foreach ($this->argument('numbers') as $given) {
			$number = str_starts_with($given, $prefix) ? substr($given, strlen($prefix)) : $given;
			$invoice = Invoice::where('number', $number)->first();

			$refusal = match (true) {
				$invoice === null => 'no such invoice',
				$invoice->isCancelled() => 'cancelled here, not posted',
				$accounting->statusOf($invoice) !== null => 'still in the books, delete the entry there first',
				default => null,
			};

			if ($refusal !== null) {
				$this->components->error("{$given}: {$refusal}.");
				$failed = true;

				continue;
			}

			$accounting->record($invoice);
			$paid = filled($invoice->card_payment);

			if ($paid) {
				$accounting->recordPayment($invoice);
			}

			$this->components->info("{$invoice->number}: posted, {$invoice->grand_total}".($paid ? ', with its payment via '.$invoice->paidOnlineWith() : ', no card payment').'.');
		}

		return $failed ? self::FAILURE : self::SUCCESS;
	}
}
