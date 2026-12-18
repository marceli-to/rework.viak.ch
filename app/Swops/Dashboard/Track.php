<?php

declare(strict_types=1);

namespace App\Swops\Dashboard;

use App\Models\User;
use App\Swops\Elis\Elis;
use App\Swops\Orders\LineStatus;
use App\Swops\Orders\LineView;
use App\Swops\Orders\OrderView;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The steps of a line, real state only. A ComLine line has five (Bezahlt, Bestellt, Bestätigt,
 * Lizenz, Geliefert); a line on another path has Bezahlt, one block done by hand, and Geliefert.
 * While the eLIS path is on, an eLIS line has the step Freigabe in place of that block.
 *
 * The later steps follow `LineStatus::of()`: a step is done when the line's status has reached it,
 * with no time when its own mark is missing (a line ticked «Versendet» without ComLine marks). The
 * first step not done is the one waiting, unless it is Bestellt or Geliefert on an unpaid order:
 * those wait for the payment. A frozen order shows nobody on turn. No Python counterpart.
 */
final class Track
{
	private const RANK = ['open' => 0, 'paid' => 1, 'ordered' => 2, 'confirmed' => 3, 'issued' => 4, 'delivered' => 5];

	/** @return list<Step> */
	public function line(OrderView $o, LineView $l, Signals $s): array
	{
		$frozen = $o->frozen();
		$paid = $o->isPaid();
		$pay = $paid
			? new Step('paid', 'done', $this->payer($o), $this->paidAt($o))
			: ($frozen ? new Step('paid', 'todo') : new Step('paid', $s->overdue($o) ? 'stuck' : 'wait', 'Kunde'));
		$ops = $s->byOps($o, $l);
		// a step whose own mark is missing is done, but nobody can say by whom or when
		$done = fn (string $key, string $actor, ?CarbonInterface $at) => match (true) {
			in_array($key, $ops, true) => new Step($key, 'so', 'Software Ops', self::time($at)),
			$at === null => new Step($key, 'done'),
			default => new Step($key, 'done', $actor, self::time($at)),
		};

		if ($l->supplierPath() !== 'comline') {
			$at = $l->dispatchedAt();
			$delivered = match (true) {
				$at !== null => $done('delivered', 'Team', $at),
				$frozen || ! $paid => new Step('delivered', 'todo'),
				default => new Step('delivered', $s->stuck($o, $l) ? 'stuck' : 'wait', 'Team'),
			};

			if ($l->supplierPath() === 'elis' && ! $l->freeLine() && Elis::on()) {
				// not delivered: the line waits in its Freigabe, Geliefert is not yet anybody's turn
				return [$pay, $this->approval($o, $l, $s, $frozen, $paid),
					$at === null ? new Step('delivered', 'todo') : ($this->deliveredByElis($o, $l) ?? $delivered)];
			}

			return [$pay, new Step('manual', 'manual'), $delivered];
		}

		$rank = self::RANK[LineStatus::of($o, $l)];
		$state = $l->state();
		$steps = [$pay];
		$waiting = false;
		foreach ([
			['ordered', 2, 'Team', $state->supplier_ordered_at],
			['confirmed', 3, 'ComLine', $state->confirmed_at],
			['issued', 4, 'ComLine', self::ownIssue($state->issued_at, $state->delivered_at)],
			['delivered', 5, 'Team', $l->dispatchedAt()],
		] as [$key, $r, $actor, $at]) {
			if ($rank >= $r) {
				$steps[] = $done($key, $actor, $at);
			} elseif ($waiting || $frozen || (! $paid && in_array($key, ['ordered', 'delivered'], true))) {
				$waiting = true;
				$steps[] = new Step($key, 'todo');
			} else {
				$waiting = true;
				$steps[] = new Step($key, $s->stuck($o, $l) ? 'stuck' : 'wait', $actor);
			}
		}

		return $steps;
	}

	/**
	 * The Freigabe of an eLIS line: the approval of the delivery Software Ops proposes. Done by the
	 * person who pressed the button, by Software Ops in the mode `alone`, or with nobody named when
	 * the line was ticked by hand (delivered in the eLIS app).
	 */
	private function approval(OrderView $o, LineView $l, Signals $s, bool $frozen, bool $paid): Step
	{
		$state = $o->state();
		if ($l->dispatchedAt() !== null) {
			return match (true) {
				$state->elis_delivered_at === null => new Step('approval', 'done'),
				$state->elis_delivered_by === null => new Step('approval', 'so', 'Software Ops', self::time($state->elis_delivered_at)),
				default => new Step('approval', 'done', User::find($state->elis_delivered_by)?->name ?? 'Team', self::time($state->elis_delivered_at)),
			};
		}
		if ($frozen || ! $paid) {
			return new Step('approval', 'todo');
		}

		return new Step('approval', $s->stuck($o, $l) ? 'stuck' : 'wait', 'Team');
	}

	/** The Geliefert step of a line eLIS delivered through Software Ops; null for any other line. */
	private function deliveredByElis(OrderView $o, LineView $l): ?Step
	{
		$state = $o->state();
		if ($l->dispatchedAt() === null || $state->elis_delivered_at === null) {
			return null;
		}

		return new Step('delivered', $state->elis_delivered_by === null ? 'so' : 'done', 'eLIS', self::time($state->elis_delivered_at));
	}

	/** Who took the payment: TWINT or Kreditkarte online, RMA for a QR invoice, Gratis without one. */
	private function payer(OrderView $o): string
	{
		$invoice = $o->order()->invoice;

		return match (true) {
			$invoice === null => 'Gratis',
			(bool) $invoice->card_payment => Format::method($invoice),
			default => 'RMA',
		};
	}

	private function paidAt(OrderView $o): ?CarbonImmutable
	{
		return self::time($o->state()->paid_at ?? $o->order()->paid_at ?? $o->order()->invoice?->paid_at);
	}

	/**
	 * ComLine's own licence mark, or null. A person's delivery (the app's «Versendet» tick) sets
	 * `issued_at` to its own moment when ComLine's Lieferstatus is missing (`Engine::onPerson`), so
	 * an `issued_at` equal to `delivered_at` is the tick, not ComLine.
	 */
	public static function ownIssue(?CarbonInterface $issued, ?CarbonInterface $delivered): ?CarbonInterface
	{
		return $issued !== null && $delivered !== null && $issued->equalTo($delivered) ? null : $issued;
	}

	private static function time(?CarbonInterface $at): ?CarbonImmutable
	{
		return $at === null ? null : CarbonImmutable::instance($at);
	}
}
