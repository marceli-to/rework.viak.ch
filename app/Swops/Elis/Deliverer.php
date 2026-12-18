<?php

declare(strict_types=1);

namespace App\Swops\Elis;

use App\Models\User;
use App\Swops\Domain\ShopNumber;
use App\Swops\Engine\Outcome;
use App\Swops\Engine\OutcomeLog;
use App\Swops\Models\SwopsAction;
use App\Swops\Orders\LineView;
use App\Swops\Orders\Orders;
use App\Swops\Orders\OrderView;
use App\Swops\Support\AppTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The write operation `deliver_elis`: hands the licences of an order's eLIS lines from VIAK's
 * warehouse to the customer, with one `POST /orders`, all lines or none (`.rework/20-elis.md`, *The
 * design*). The only code that delivers. It is called by a person's button on the order page
 * (`$by`: that press is the approval) and, in the mode `alone`, by Software Ops itself (`$by` null),
 * which then delivers only what [[Plan]] calls automatic.
 *
 * What keeps a licence from going out twice:
 *
 * - one run per order at a time (a cache lock);
 * - the order's invoice number is eLIS's `invoiceNumber` ([[Plan]]`::number`, the number the team
 *   types in the eLIS app), which eLIS takes once per warehouse;
 * - before every delivery that number is looked up in eLIS. Found, and no attempt of ours on record:
 *   someone delivered it in the eLIS app, nothing is delivered (`elis_already_delivered`);
 * - `elis_attempted_at` is saved before the call. A call whose answer was lost
 *   (`elis_unconfirmed`) is never repeated by code: the next run finds the number in eLIS, and
 *   counts it as delivered only if products and quantities equal the order's (else `elis_mismatch`).
 *   While eLIS shows nothing under the number, a new call waits five minutes after the lost one.
 *
 * After a delivery every eLIS line is ticked «Versendet» as the dashboard's tick does, the eLIS
 * order id is stored, and our own short mail goes out ([[ElisDeliveryNotice]]); eLIS itself sends
 * the licence. No licence key is read, stored or logged, and of an eLIS error only its code.
 * Every run that gets as far as the order writes an outcome row of rule 6 and a history row.
 */
final class Deliverer
{
	private const LOCK_SECONDS = 300;

	/** After a call without an answer, no new call for this long while eLIS shows nothing under the order number. */
	private const RETRY_MINUTES = 5;

	public function __construct(private readonly ElisClient $client, private readonly Stock $stock) {}

	public function deliver(string $number, ?User $by, CarbonImmutable $at): Result
	{
		if (! Elis::on()) {
			return new Result(false, 'elis_off');
		}
		// the lock first, then the order: a run never works on a view older than the run before it.
		// It outlasts the slowest run (three calls of 20 s and our own writes) by a wide margin.
		$lock = Cache::lock('swops:elis:'.ShopNumber::pad(ShopNumber::normalize($number)), self::LOCK_SECONDS);
		if (! $lock->get()) {
			return new Result(false, 'elis_busy');
		}
		try {
			$orders = new Orders;
			$order = $orders->find($number);
			if ($order === null) {
				return new Result(false, $orders->exists($number) ? 'order_not_managed' : 'order_not_found');
			}

			return $this->run($order, $by, $at);
		} finally {
			$lock->release();
		}
	}

	/**
	 * A run that died without saying how far it got (the queued job killed or failed): on record as
	 * `elis_unconfirmed`, so the order is a person's and the next press looks in eLIS first.
	 */
	public function died(string $number, CarbonImmutable $at): void
	{
		$order = (new Orders)->find($number);
		if ($order !== null && ! Plan::for($order)->delivered()) {
			$this->refuse($order, Plan::for($order), null, $at, 'elis_unconfirmed', 'abgebrochen');
		}
	}

	private function run(OrderView $order, ?User $by, CarbonImmutable $at): Result
	{
		$plan = Plan::for($order);
		if ($plan->delivered()) {
			$state = $order->state();
			if ($state->elis_delivered_at === null) {
				// a person ticked every eLIS line: delivered by hand, nothing of ours to do (013178, 2026-12-18)
				return new Result(true, 'elis_already_ticked', $plan->text());
			}
			// delivered through eLIS before: our mail goes out now if it did not then, nothing else
			$reason = $state->elis_mail_at !== null ? 'elis_already_ours' : ($this->notify($order, $plan, $at) ? 'elis_mail_now' : 'elis_mail_failed');

			return new Result(true, $reason, $plan->text(), $state->elis_order_id);
		}
		if ($plan->blocker !== null) {
			return $this->refuse($order, $plan, $by, $at, $plan->blocker, $plan->detail);
		}
		if ($by === null && (Elis::mode() !== 'alone' || ! $plan->automatic())) {
			return $this->refuse($order, $plan, $by, $at, Elis::mode() !== 'alone' ? 'elis_needs_approval' : $plan->needsPerson[0]);
		}

		try {
			$found = $this->client->deliveredUnder($plan->number);
		} catch (ElisError $e) {
			return $this->refuse($order, $plan, $by, $at, 'elis_unreachable', $e->error);
		}
		if ($found !== []) {
			return $this->foundInElis($order, $plan, $by, $at, $found);
		}
		// a call of ours without an answer may still be at work in eLIS: no second call so soon after it
		$attempted = $order->state()->elis_attempted_at;
		if ($attempted !== null && $at->lessThan(CarbonImmutable::instance($attempted)->addMinutes(self::RETRY_MINUTES))) {
			return $this->refuse($order, $plan, $by, $at, 'elis_unconfirmed', 'in eLIS noch nichts sichtbar, in '.self::RETRY_MINUTES.' Minuten nochmals');
		}

		try {
			$stock = $this->stock->refresh();
		} catch (ElisError $e) {
			return $this->refuse($order, $plan, $by, $at, 'elis_unreachable', $e->error);
		}
		$short = [];
		foreach ($plan->quantities as $product => $quantity) {
			if ($quantity > ($stock[$product] ?? 0)) {
				$short[] = "{$product} (".($stock[$product] ?? 0).')';
			}
		}
		if ($short !== []) {
			return $this->refuse($order, $plan, $by, $at, 'elis_stock_short', implode(', ', $short));
		}

		// on record before the call, so a call whose answer is lost is known to be ours
		$order->state()->elis_attempted_at = AppTime::of($at);
		$order->state()->save();
		try {
			$id = $this->client->deliver($plan->quantities, Customer::for($order), $plan->number);
		} catch (ElisError $e) {
			if ($e->duplicate()) {    // another run of ours got there between the lookup and the call
				try {
					return $this->foundInElis($order, $plan, $by, $at, $this->client->deliveredUnder($plan->number));
				} catch (ElisError $again) {
					return $this->refuse($order, $plan, $by, $at, 'elis_unconfirmed', $again->error);
				}
			}
			if ($e->unknownOutcome()) {
				return $this->refuse($order, $plan, $by, $at, 'elis_unconfirmed', $e->error);
			}
			// a definite no: nothing was delivered, so a later delivery by hand is not ours
			$order->state()->elis_attempted_at = null;
			$order->state()->save();

			return $this->refuse($order, $plan, $by, $at, 'elis_refused', $e->error);
		}

		return $this->finish($order, $plan, $by, $at, $id);
	}

	/**
	 * eLIS holds licences under the order's number ([[Plan]]`::number`): ours when we tried and they equal the order.
	 *
	 * @param  array<string, int>  $found
	 */
	private function foundInElis(OrderView $order, Plan $plan, ?User $by, CarbonImmutable $at, array $found): Result
	{
		ksort($found);
		$text = implode(', ', array_map(fn (string $p, int $n) => "{$n}× {$p}", array_keys($found), $found));
		if ($order->state()->elis_attempted_at === null) {
			return $this->refuse($order, $plan, $by, $at, 'elis_already_delivered', $text);
		}
		if ($found !== $plan->quantities) {
			return $this->refuse($order, $plan, $by, $at, 'elis_mismatch', "in eLIS: {$text}");
		}

		return $this->finish($order, $plan, $by, $at, null);
	}

	/** The delivery is a fact: record it, tick the lines, tell the customer. `$id` is null when it was only found again. */
	private function finish(OrderView $order, Plan $plan, ?User $by, CarbonImmutable $at, ?string $id): Result
	{
		$moment = AppTime::of($at);
		DB::transaction(function () use ($order, $plan, $by, $at, $moment, $id): void {
			$order->state()->fill(['elis_order_id' => $id, 'elis_delivered_at' => $moment, 'elis_delivered_by' => $by?->id])->save();
			foreach ($plan->lines as $line) {
				// the same tick as the dashboard's «Versendet» (`LicenceOrderController::dispatch`)
				$line->item()->forceFill(['dispatched_at' => $moment, 'dispatched_by' => $by?->id])->save();
			}
			SwopsAction::create([
				'kind' => 'elis_delivery',
				'key' => $order->number(),
				'licence_order_id' => $order->order()->id,
				'data' => ['tool' => 'deliver_elis', 'order_number' => $order->number(), 'elis_number' => $plan->number,
					'quantities' => $plan->quantities, 'elis_order_id' => $id, 'by' => $by?->id, 'item_uuids' => self::uuids($plan)],
				'mode' => Elis::mode(),
				'occurred_at' => $moment,
			]);
			$order->addHistory($at, self::actor($by), 'deliver_elis',
				'eLIS-Lieferung'.($id === null ? '' : " {$id}").": {$plan->text()}", mode: Elis::mode());
			OutcomeLog::write($this->outcome($order, $plan, $at, 'act', null, $plan->text()), 'elis_deliver', $at, null);
		});
		$this->stock->took($plan->quantities);
		$mailed = $this->notify($order, $plan, $at);

		return new Result(true, $mailed ? null : 'elis_mail_failed', $plan->text(), $id);
	}

	/** Our own mail, after eLIS's; false when it did not go out. A failure is reported and leaves `elis_mail_at` empty; the delivery stands. */
	private function notify(OrderView $order, Plan $plan, CarbonImmutable $at): bool
	{
		$to = (string) $order->deliveryEmail();
		try {
			$mail = new ElisDeliveryNotice($order->order(), array_map(fn (LineView $l) => $l->item()->id, $plan->lines));
			Mail::to($to)->send($mail);
		} catch (Throwable $e) {
			report($e);
			$order->addHistory($at, 'rule:6', 'deliver_elis', 'Unsere Mail an den Kunden ging nicht hinaus.', mode: Elis::mode());

			return false;
		}
		$order->state()->elis_mail_at = AppTime::of($at);
		$order->state()->save();
		SwopsAction::updateOrCreate(['kind' => 'elis_mail', 'key' => $order->number(), 'mode' => Elis::mode()], [
			'licence_order_id' => $order->order()->id,
			'to' => [$to],
			'subject' => $mail->envelope()->subject,
			// the text for the order page's «Mail ansehen»; the mail left already, so a failure here only loses the text
			'body' => rescue(fn () => $mail->plainText(), null),
			'data' => ['tool' => 'deliver_elis', 'order_number' => $order->number()],
			'occurred_at' => AppTime::of($at),
		]);

		return true;
	}

	private function refuse(OrderView $order, Plan $plan, ?User $by, CarbonImmutable $at, string $reason, string $detail = ''): Result
	{
		$order->addHistory($at, self::actor($by), 'deliver_elis', trim("nicht geliefert: {$reason} {$detail}"), mode: Elis::mode());
		OutcomeLog::write($this->outcome($order, $plan, $at, 'hand_on', $reason, $detail), 'elis_deliver', $at, null);

		return new Result(false, $reason, $detail);
	}

	private function outcome(OrderView $order, Plan $plan, CarbonImmutable $at, string $kind, ?string $reason, string $detail): Outcome
	{
		return new Outcome("elis:{$order->number()}:{$at->getTimestamp()}", ElisRule::RULE, $kind, $reason, $order->number(),
			self::uuids($plan), $detail, mode: Elis::mode());
	}

	/** @return list<string> */
	private static function uuids(Plan $plan): array
	{
		return array_map(fn (LineView $l) => $l->uuid(), $plan->lines);
	}

	/** The person's name, as the contract's log has it, or the rule. */
	private static function actor(?User $by): string
	{
		return $by === null ? 'rule:'.ElisRule::RULE : mb_substr((string) $by->name, 0, 60);
	}
}
