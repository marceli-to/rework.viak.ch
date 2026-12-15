<?php

declare(strict_types=1);

namespace App\Swops\Console;

use App\Swops\Domain\ViakOrderMail;
use App\Swops\Gmail\GmailClient;
use App\Swops\Gmail\GmailMessageMapper;
use App\Swops\Intake\MailIntake;
use App\Swops\Models\SwopsMail;
use App\Swops\Orders\ManagedScope;
use App\Swops\Support\State;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * `swops:fetch-mail`: reads the VIAK mailbox (read-only) and stores the ComLine-related mails
 * Software Ops does not know yet through `MailIntake::storeMany`; drafts are never stored. The search
 * starts `overlap_days` before the start of the last successful fetch (`State::MAIL_FETCH`, which the
 * processor waits for), or 7 days before `managed_since` before the first one. Counterpart of the export loop of `mailbox-mcp/gmail_reader.py`, which writes a file instead.
 */
final class FetchMail extends Command
{
	protected $signature = 'swops:fetch-mail';

	protected $description = 'Fetch new mails of the VIAK mailbox (read-only) into Software Ops';

	public function handle(GmailClient $gmail, MailIntake $intake): int
	{
		$gmail->assertMailbox();
		$start = $this->start();
		if ($start === null) {
			$this->error('managed_since not set');

			return self::FAILURE;
		}

		$started = CarbonImmutable::now();    // the mails stored below were all in the mailbox by now
		$ids = $gmail->listIds(self::query($start));
		$known = SwopsMail::whereIn('gmail_id', $ids)->pluck('gmail_id')->all();
		$mails = [];
		foreach (array_diff($ids, $known) as $id) {
			$message = $gmail->get($id);
			if (in_array('DRAFT', $message['labelIds'] ?? [], true)) {
				continue;    // a draft is never stored, even if the search let one through
			}
			$mails[] = GmailMessageMapper::toMail($message);
		}
		$intake->storeMany($mails);
		State::put(State::MAIL_FETCH, $started);    // only after a complete fetch; a failure stores nothing
		$this->line(count($mails).' new mails');

		return self::SUCCESS;
	}

	/**
	 * The Gmail search: only mail from, to or copied to a ComLine domain, sent after `$start`, outside
	 * spam, trash and drafts. Software Ops reads nothing else of the mailbox.
	 */
	public static function query(CarbonImmutable $start): string
	{
		$terms = [];
		foreach (['from', 'to', 'cc'] as $field) {
			foreach (ViakOrderMail::COMLINE_DOMAINS as $domain) {
				$terms[] = "{$field}:{$domain}";
			}
		}

		return '{'.implode(' ', $terms)."} after:{$start->getTimestamp()} -in:spam -in:trash -in:draft";
	}

	private function start(): ?CarbonImmutable
	{
		$last = State::get(State::MAIL_FETCH);
		if ($last !== null) {
			return $last->subDays((int) config('swops.gmail.overlap_days', 2));
		}

		return ManagedScope::since()?->subDays(7);
	}
}
