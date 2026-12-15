<?php

declare(strict_types=1);

namespace App\Swops\Intake;

use App\Models\LicenceOrder;
use App\Swops\Domain\ShopNumber;
use App\Swops\Domain\ViakOrderMail;
use App\Swops\Models\SwopsMail;
use App\Swops\Orders\ManagedScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Stores mails of the VIAK mailbox and derives the events they carry. Port of the mail events of
 * `_events` in `flow/replay.py` (a mail from ComLine is an event for the engine) and of
 * `real_orderings` / `_orderings` (VIAK's first order mail to ComLine for a shop order is a person's
 * ordering, `person_ordered`). Only a newly stored mail that Software Ops did not send itself and
 * that is dated at or after `swops.managed_since` records events (an older one, or any mail while no
 * cutoff is set, is stored as context only); the mail row and its events are written in one
 * transaction, so a mail is never stored without them.
 */
final class MailIntake
{
	public function __construct(private readonly Inbox $inbox) {}

	/**
	 * Stores a mail in the domain shape (`SwopsMail::fromMailArray`) and records its events. A mail
	 * without an id is not stored (null): the id is what keeps the store idempotent.
	 *
	 * @param  array<string, mixed>  $mail
	 */
	public function store(array $mail): ?SwopsMail
	{
		if (blank($mail['id'] ?? null)) {
			return null;
		}

		return DB::transaction(function () use ($mail): SwopsMail {
			$stored = SwopsMail::fromMailArray($mail);
			// a mail dated before the managed scope (or with no cutoff set) is context only
			if (! $stored->wasRecentlyCreated || $stored->own || ! ManagedScope::covers($stored->sent_at)) {
				return $stored;
			}
			$at = CarbonImmutable::instance($stored->sent_at);
			if ($stored->from_comline) {
				$this->inbox->record((string) $stored->gmail_id, 'mail', $at, ['swops_mail_id' => $stored->id]);
			}
			if ($stored->viak_sent && $stored->to_comline) {
				foreach ($this->orderings($stored) as $number) {
					$this->inbox->record("person_ordered:{$number}", 'person_ordered', $at, ['order_number' => $number]);
				}
			}

			return $stored;
		});
	}

	/**
	 * Stores a batch oldest first, so a mail and the answer to it reach the inbox in their order
	 * (Gmail lists newest first). A mail without a readable date goes last. Each mail is stored on its
	 * own: one that throws is reported and skipped, so it cannot block the newer mails of every fetch.
	 *
	 * @param  list<array<string, mixed>>  $mails
	 */
	public function storeMany(array $mails): void
	{
		usort($mails, fn (array $a, array $b): int => self::timestamp($a) <=> self::timestamp($b));
		foreach ($mails as $mail) {
			try {
				$this->store($mail);
			} catch (Throwable $e) {
				report($e);
			}
		}
	}

	/**
	 * `_orderings` for one mail: the managed orders (six digits) this VIAK mail to ComLine orders,
	 * i.e. every five- or six-digit token of its subject that names a managed app order, passes
	 * `ViakOrderMail::matches` and has no earlier stored VIAK mail matching it (only the first order
	 * mail is the ordering).
	 *
	 * @return list<string>
	 */
	private function orderings(SwopsMail $mail): array
	{
		preg_match_all('/(?<!\d)\d{5,6}(?!\d)/', (string) $mail->subject, $tokens);
		$numbers = [];
		foreach (array_unique(array_map(ShopNumber::normalize(...), $tokens[0])) as $n) {
			$order = LicenceOrder::query()->where('number', ShopNumber::pad($n))->first();
			if ($order === null || ! ManagedScope::isManaged($order)) {
				continue;
			}
			$date = CarbonImmutable::instance($order->created_at);
			if (ViakOrderMail::matches($mail->toMailArray(), $n, $date) && ! $this->orderedBefore($mail, $n, $date)) {
				$numbers[] = ShopNumber::pad($n);
			}
		}

		return $numbers;
	}

	/** A VIAK mail to ComLine stored before `$mail` (by date, then by id) already orders shop order `$n`. */
	private function orderedBefore(SwopsMail $mail, int $n, CarbonImmutable $orderDate): bool
	{
		$earlier = SwopsMail::where('viak_sent', true)->where('to_comline', true)->whereKeyNot($mail->id)
			->where(fn ($q) => $q->where('sent_at', '<', $mail->sent_at)
				->orWhere(fn ($q) => $q->where('sent_at', $mail->sent_at)->where('id', '<', $mail->id)))
			->where('subject', 'like', "%{$n}%")    // cheap filter; the detector decides
			->get();

		return $earlier->contains(fn (SwopsMail $m) => ViakOrderMail::matches($m->toMailArray(), $n, $orderDate));
	}

	/** @param  array<string, mixed>  $mail */
	private static function timestamp(array $mail): int
	{
		try {
			return blank($mail['date'] ?? null) ? PHP_INT_MAX : CarbonImmutable::parse((string) $mail['date'])->getTimestamp();
		} catch (Throwable) {
			return PHP_INT_MAX;
		}
	}
}
