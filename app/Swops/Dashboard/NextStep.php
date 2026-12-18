<?php

declare(strict_types=1);

namespace App\Swops\Dashboard;

use App\Swops\Domain\Deadlines;
use App\Swops\Elis\Elis;
use App\Swops\Orders\LineStatus;
use App\Swops\Orders\LineView;
use App\Swops\Orders\OrderView;
use Carbon\CarbonImmutable;

/**
 * The next step of an order: one fixed text per state of its most urgent open line (hängt first,
 * then the team's turn, then waiting for others; ties go to the line waiting longest), never
 * written by a person or by Claude. The texts are the table in `dashboard-design.md`, "The next
 * step". No Python counterpart.
 */
final class NextStep
{
	public function for(OrderView $o, Signals $s): Next
	{
		if ($o->order()->cancelled_at !== null) {
			return new Next(null, 'Storniert', null, false, 0, null, null);
		}
		$open = array_values(array_filter($o->lines(), fn (LineView $l) => $l->dispatchedAt() === null));
		if ($open === []) {
			$at = array_reduce($o->lines(), fn (?CarbonImmutable $max, LineView $l) => $max === null || $l->dispatchedAt()->greaterThan($max) ? $l->dispatchedAt() : $max);

			return new Next(null, 'Geliefert', null, false, 0, null, $at ?? $o->date());
		}
		if ($o->frozen()) {
			$why = $o->payment() === 'cancelled' ? 'die Rechnung ist storniert' : 'sie ist angehalten';

			return new Next('Team', 'Von Hand prüfen', "Software Ops führt diese Bestellung nicht weiter: {$why}.", true, count($open) - 1, null, null);
		}
		$nexts = $this->lines($o, $s, $open);
		usort($nexts, fn (Next $a, Next $b) => self::rank($a) <=> self::rank($b) ?: self::sinceKey($a) <=> self::sinceKey($b));

		$first = $nexts[0];
		// the payment is the order's: other lines that only wait for it are not "weitere Positionen"
		$more = $first->who === 'Kunde' ? count(array_filter($nexts, fn (Next $n) => $n->who !== 'Kunde')) : count($nexts) - 1;

		return new Next($first->who, $first->text, $first->context, $first->stuck, $more, $first->since, null);
	}

	/** @return list<string> `erledigt`, or `offen` plus `haengt`, `zahlung`, `lieferant` */
	public function groups(OrderView $o, Next $n, Signals $s): array
	{
		if ($n->done()) {
			return ['erledigt'];
		}
		$groups = ['offen'];
		// an overdue invoice hangs the order, also when its lines wait on ComLine (bought ahead)
		if ($n->stuck || $s->overdue($o)) {
			$groups[] = 'haengt';
		}
		if ($o->frozen()) {
			return $groups;
		}
		if (! $o->isPaid()) {
			$groups[] = 'zahlung';
		}
		$open = array_values(array_filter($o->lines(), fn (LineView $l) => $l->dispatchedAt() === null));
		if (array_filter($this->lines($o, $s, $open), fn (Next $x) => $x->who === 'ComLine') !== []) {
			$groups[] = 'lieferant';
		}

		return $groups;
	}

	/** 0 hängt, 1 the team's turn, 2 waiting for others: the list's "dringend zuerst". */
	public static function rank(Next $n): int
	{
		return $n->stuck ? 0 : ($n->who === 'Team' ? 1 : 2);
	}

	private static function sinceKey(Next $n): int
	{
		return $n->since?->getTimestamp() ?? PHP_INT_MAX;
	}

	/**
	 * @param  list<LineView>  $open
	 * @return list<Next>
	 */
	private function lines(OrderView $o, Signals $s, array $open): array
	{
		$multi = count($o->lines()) > 1;

		return array_map(fn (LineView $l) => $this->line($o, $l, $s, $multi ? $l->title() : null), $open);
	}

	private function line(OrderView $o, LineView $l, Signals $s, ?string $title): Next
	{
		$now = $s->now();
		$stuck = $s->stuck($o, $l);
		$pre = fn (string $t) => $title === null ? $t : "{$title}: {$t}";

		if ($s->waitsOnCustomer($o, $l)) {
			$invoice = $o->order()->invoice;
			$due = $invoice?->due_at;
			if ($stuck && $due !== null) {
				$n = Format::days($due, $now);

				return new Next('Kunde', 'Zahlung '.$n.' '.($n === 1 ? 'Tag' : 'Tage').' überfällig',
					"Rechnung {$o->invoiceNumber()} war am ".Format::date($due).' fällig. In RMA ist keine Zahlung verbucht.', true, 0, $o->date(), null);
			}

			return new Next('Kunde', $due === null ? 'Zahlung offen' : 'Zahlung offen, fällig '.$due->format('d.m.'),
				Format::method($invoice).", Rechnung {$o->invoiceNumber()} seit ".Format::at($o->date()).'.', $stuck, 0, $o->date(), null);
		}

		$status = LineStatus::of($o, $l);
		$since = LineStatus::since($o, $l);
		$sinceAt = $since === null ? null : Format::at($since);
		$ctx = fn (string $what, string $status) => $sinceAt === null ? null : "{$what} am {$sinceAt}.".($stuck ? ' Die Frist ist '.$this->deadline($status).'.' : '');

		return match ($status) {
			'paid' => $l->supplierPath() === 'comline'
				? new Next('Team', $pre($stuck ? 'Bestellung überfällig' : 'Bei ComLine bestellen'), $ctx('Bezahlt', 'paid'), $stuck, 0, $since, null)
				: $this->byHand($l, $stuck, $title, $sinceAt, $since),
			'ordered' => new Next('ComLine', $pre($stuck && $since !== null ? 'Keine Bestätigung seit '.self::workdaysSince($since, $now) : 'Bestätigung ausstehend'),
				$ctx('Bestellt', 'ordered'), $stuck, 0, $since, null),
			'confirmed' => new Next('ComLine', $pre($stuck && $since !== null ? 'Keine Lizenz seit '.self::daysSince($since, $now) : 'Lizenz ausstehend'),
				$ctx('Bestätigt', 'confirmed'), $stuck, 0, $since, null),
			default => new Next('Team', $pre($stuck ? 'Hinweis-Mail überfällig' : 'Hinweis-Mail senden'), $ctx('Lizenz verbucht', 'issued'), $stuck, 0, $since, null),
		};
	}

	/** A paid line on a path Software Ops does not run: eLIS, Epic, Avangate, direct, or none. */
	private function byHand(LineView $l, bool $stuck, ?string $title, ?string $sinceAt, ?CarbonImmutable $since): Next
	{
		$path = $l->supplierPath();
		$paid = $sinceAt === null ? '' : " Bezahlt am {$sinceAt}.";
		if ($path === null) {
			return new Next('Team', $title === null ? 'Von Hand liefern' : "{$title}: von Hand liefern", 'Ohne Bezugsweg.'.$paid, false, 0, $since, null);
		}
		if ($path === 'elis' && Elis::on()) {
			$text = $stuck ? ($title === null ? '' : "{$title}: ").'eLIS-Lieferung überfällig' : ($title === null ? 'Über eLIS liefern' : "{$title} über eLIS liefern");
			$frist = is_array(config('swops.by_hand_deadlines.elis')) ? ' Frist: '.self::span(config('swops.by_hand_deadlines.elis')).'.' : '';

			return new Next('Team', $text, 'Freigabe auf dieser Seite, Software Ops liefert dann über eLIS.'.$paid.$frist, $stuck, 0, $since, null);
		}
		$short = Format::path($path, short: true);
		$spec = config("swops.by_hand_deadlines.{$path}");
		$frist = is_array($spec) ? ' Frist für '.$short.': '.self::span($spec).'.' : '';
		if ($path === 'direct') {
			$text = $stuck ? 'Lieferung überfällig' : 'Beim Hersteller bestellen';

			return new Next('Team', $title === null ? $text : "{$title}: ".($stuck ? $text : 'beim Hersteller bestellen'),
				'Von Hand, direkt beim Hersteller.'.$paid.$frist, $stuck, 0, $since, null);
		}
		$text = $stuck ? ($title === null ? '' : "{$title}: ")."{$short}-Lieferung überfällig" : ($title === null ? "Über {$short} liefern" : "{$title} über {$short} liefern");

		return new Next('Team', $text, "Von Hand über {$short}.".$paid.$frist, $stuck, 0, $since, null);
	}

	/** "1 Arbeitstag", "2 Arbeitstage", "7 Tage" from Software Ops' own deadline for `$status`. */
	private function deadline(string $status): string
	{
		return self::span(config("swops.deadlines.{$status}") ?? Deadlines::DEFAULTS[$status]);
	}

	/** @param  array{0: string, 1: int}  $spec */
	private static function span(array $spec): string
	{
		[$unit, $n] = $spec;

		return $unit === 'workdays' ? Format::workdayCount($n) : ($n === 1 ? '1 Tag' : "{$n} Tage");
	}

	private static function workdaysSince(CarbonImmutable $since, CarbonImmutable $now): string
	{
		$n = Format::workdays($since, $now);

		return $n === 1 ? '1 Arbeitstag' : "{$n} Arbeitstagen";
	}

	private static function daysSince(CarbonImmutable $since, CarbonImmutable $now): string
	{
		$n = Format::days($since, $now);

		return $n === 1 ? '1 Tag' : "{$n} Tagen";
	}
}
