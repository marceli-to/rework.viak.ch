<?php

declare(strict_types=1);

namespace App\Swops\Dashboard;

use Collator;
use Illuminate\Support\Str;

/**
 * The list's state, read from the address: `liste` (offen, erledigt), `zeigen` (alle, haengt,
 * zahlung, lieferant; in Offen only), `sort`, `umgekehrt=1`, `seite` (Erledigt only, 25 a page) and
 * `suche`. A value that isn't known falls back to the default, so a link can't break the page.
 *
 * Each sort has one natural order (▼), and `umgekehrt` turns it round (▲): Nächster Schritt
 * "dringend zuerst" (hängt, then the team's turn, then waiting for others; within that, waiting
 * longest first), Geliefert am and Bestellung newest first, Kunde A–Z, CHF highest first. Ties go
 * to the higher order number. No Python counterpart.
 */
final class Listing
{
	public const PER_PAGE = 25;

	public const FILTERS = ['alle' => 'Alle', 'haengt' => 'Hängt', 'zahlung' => 'Wartet auf Zahlung', 'lieferant' => 'Beim Lieferanten'];

	/** Label, natural order, reversed order, `aria-sort` of the natural order (null: "other"). */
	public const SORTS = [
		'naechster' => ['Nächster Schritt', 'dringend zuerst', 'dringend zuletzt', null],
		'geliefert' => ['Geliefert am', 'neueste zuerst', 'älteste zuerst', 'descending'],
		'bestellung' => ['Bestellung', 'neueste zuerst', 'älteste zuerst', 'descending'],
		'kunde' => ['Kunde', 'A–Z', 'Z–A', 'ascending'],
		'chf' => ['CHF', 'höchster Betrag zuerst', 'tiefster Betrag zuerst', 'descending'],
	];

	private function __construct(
		public readonly string $tab,
		public readonly string $filter,
		public readonly string $sort,
		public readonly bool $reverse,
		public readonly int $page,
		public readonly string $search,
	) {}

	/** @param  array<string, mixed>  $query */
	public static function fromQuery(array $query): self
	{
		$get = fn (string $key) => is_string($query[$key] ?? null) ? $query[$key] : '';
		$tab = $get('liste') === 'erledigt' ? 'erledigt' : 'offen';
		$filter = $tab === 'offen' && isset(self::FILTERS[$get('zeigen')]) ? $get('zeigen') : 'alle';
		$sort = $get('sort');
		$reverse = $get('umgekehrt') === '1';
		if (str_ends_with($sort, '-umgekehrt')) {    // the narrow screen's select sends both in one value
			$sort = substr($sort, 0, -strlen('-umgekehrt'));
			$reverse = true;
		}
		if ($sort === '') {
			$sort = self::sortsFor($tab)[0];    // the default sort, which the address leaves out; `umgekehrt` still counts
		} elseif (! in_array($sort, self::sortsFor($tab), true)) {
			$sort = self::sortsFor($tab)[0];
			$reverse = false;
		}
		$page = ctype_digit($get('seite')) ? max(1, (int) $get('seite')) : 1;
		$search = mb_substr(trim($get('suche')), 0, 100);

		return new self($tab, $filter, $sort, $reverse, $page, $search);
	}

	/** @return list<string> the sorts of a list, its default first */
	public static function sortsFor(string $tab): array
	{
		return [$tab === 'offen' ? 'naechster' : 'geliefert', 'bestellung', 'kunde', 'chf'];
	}

	/** @return list<string> */
	public function sorts(): array
	{
		return self::sortsFor($this->tab);
	}

	/**
	 * The rows of the current list and page, and the counts after the search.
	 *
	 * @param  list<Row>  $rows
	 * @return array{rows: list<Row>, counts: array<string, int>, total: int, page: int, pages: int}
	 */
	public function apply(array $rows): array
	{
		$rows = array_values(array_filter($rows, fn (Row $r) => $this->matches($r)));
		$open = array_values(array_filter($rows, fn (Row $r) => in_array('offen', $r->groups, true)));
		$counts = ['offen' => count($open), 'erledigt' => count($rows) - count($open), 'alle' => count($open)];
		foreach (['haengt', 'zahlung', 'lieferant'] as $g) {
			$counts[$g] = count(array_filter($open, fn (Row $r) => in_array($g, $r->groups, true)));
		}

		$list = $this->tab === 'offen'
			? array_values(array_filter($open, fn (Row $r) => $this->filter === 'alle' || in_array($this->filter, $r->groups, true)))
			: array_values(array_filter($rows, fn (Row $r) => in_array('erledigt', $r->groups, true)));
		$compare = $this->comparator();
		usort($list, fn (Row $a, Row $b) => ($this->reverse ? -$compare($a, $b) : $compare($a, $b)) ?: $b->order->numberInt() <=> $a->order->numberInt());

		$total = count($list);
		$pages = $this->tab === 'erledigt' ? max(1, (int) ceil($total / self::PER_PAGE)) : 1;
		$page = min($this->page, $pages);
		if ($this->tab === 'erledigt') {
			$list = array_slice($list, ($page - 1) * self::PER_PAGE, self::PER_PAGE);
		}

		return ['rows' => $list, 'counts' => $counts, 'total' => $total, 'page' => $page, 'pages' => $pages];
	}

	/** The list's address with the current state and `$changes`; defaults are left out. */
	public function url(array $changes = []): string
	{
		$state = array_merge([
			'liste' => $this->tab, 'zeigen' => $this->filter, 'sort' => $this->sort,
			'umgekehrt' => $this->reverse ? '1' : null, 'seite' => $this->page, 'suche' => $this->search,
		], $changes);
		$defaults = ['liste' => 'offen', 'zeigen' => 'alle', 'sort' => self::sortsFor($state['liste'])[0], 'seite' => 1, 'suche' => ''];
		$params = array_filter($state, fn ($v, $k) => $v !== null && $v !== '' && ($defaults[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH);

		return route('swops.dashboard', $params);
	}

	private function matches(Row $r): bool
	{
		if ($this->search === '') {
			return true;
		}
		$o = $r->order;
		$hay = implode(' ', [$o->number(), ltrim($o->number(), '0'), $o->buyerName(), (string) $o->company(), $r->city(), (string) $o->deliveryEmail(),
			...array_map(fn ($l) => $l->title(), $o->lines())]);

		return str_contains(mb_strtolower($hay), mb_strtolower($this->search));
	}

	/** @return callable(Row, Row): int in the sort's natural order */
	private function comparator(): callable
	{
		return match ($this->sort) {
			'naechster' => fn (Row $a, Row $b) => NextStep::rank($a->next) <=> NextStep::rank($b->next)
				?: ($a->next->since?->getTimestamp() ?? PHP_INT_MAX) <=> ($b->next->since?->getTimestamp() ?? PHP_INT_MAX),
			'geliefert' => fn (Row $a, Row $b) => ($b->next->deliveredAt?->getTimestamp() ?? 0) <=> ($a->next->deliveredAt?->getTimestamp() ?? 0),
			'bestellung' => fn (Row $a, Row $b) => $b->order->date()->getTimestamp() <=> $a->order->date()->getTimestamp(),
			'kunde' => $this->byName(),
			'chf' => fn (Row $a, Row $b) => $b->total() <=> $a->total(),
		};
	}

	/** @return callable(Row, Row): int customers A–Z, German order where the intl extension is there */
	private function byName(): callable
	{
		if (class_exists(Collator::class)) {
			$collator = new Collator('de_CH');

			return fn (Row $a, Row $b) => (int) $collator->compare($a->order->customerName(), $b->order->customerName());
		}

		return fn (Row $a, Row $b) => strcasecmp(Str::ascii($a->order->customerName()), Str::ascii($b->order->customerName()));
	}
}
