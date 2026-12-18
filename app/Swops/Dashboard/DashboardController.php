<?php

declare(strict_types=1);

namespace App\Swops\Dashboard;

use App\Swops\Elis\Elis;
use App\Swops\Elis\Plan;
use App\Swops\Elis\Stock;
use App\Swops\Orders\LineView;
use App\Swops\Orders\OrderView;
use App\Swops\Review\Decisions;
use App\Swops\Review\Entry;
use App\Swops\Support\State;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The Software Ops dashboard: the order list and one order's page. For admins; the design is
 * `automation/sales-hub/dashboard-design.md` and mockup v5 in viak-docs. Nothing here writes an
 * order: they come through `Board` (`Orders::readOnly()`). The one write of the dashboard is the
 * eLIS button (`ElisController`); the order page only stores the eLIS stock it reads. No Python
 * counterpart.
 */
final class DashboardController
{
	public function index(Request $request): View
	{
		$board = new Board;
		$orders = $board->orders();
		$signals = Signals::load($orders, CarbonImmutable::now());
		$steps = new NextStep;
		$rows = array_map(function (OrderView $o) use ($steps, $signals) {
			$next = $steps->for($o, $signals);

			return new Row($o, $next, $steps->groups($o, $next, $signals));
		}, $orders);

		$listing = Listing::fromQuery($request->query());
		$result = $listing->apply($rows);
		// tracks and supply paths only for the rows on the page: a path costs two queries per line
		$track = new Track;
		$lines = [];
		foreach ($result['rows'] as $row) {
			$lines[$row->order->number()] = array_map(fn (LineView $l) => [
				'line' => $l,
				'path' => Format::path($l->supplierPath()),
				'steps' => $track->line($row->order, $l, $signals),
			], $row->order->lines());
		}

		return view('swops::index', [
			'listing' => $listing,
			'result' => $result,
			'lines' => $lines,
			'managed' => $orders !== [],
			'now' => $signals->now(),
			'fetched' => State::get(State::MAIL_FETCH),
			'checked' => State::get(State::DAILY_CHECK),
			// from the last read: the list never calls eLIS
			'lowStock' => Elis::on() ? app(Stock::class)->low() : [],
		]);
	}

	public function show(string $number): View
	{
		$view = (new Board)->find($number) ?? abort(404);
		$signals = Signals::load([$view], CarbonImmutable::now());
		$track = new Track;
		$lines = array_map(fn (LineView $l) => [
			'line' => $l,
			'path' => Format::path($l->supplierPath()),
			'steps' => $track->line($view, $l, $signals),
		], $view->lines());
		$elis = $this->elis($view);
		if ($elis !== null && $elis['short'] !== null) {    // no stock: the Freigabe hangs, whatever its deadline
			foreach ($lines as $i => $l) {
				$lines[$i]['steps'] = array_map(fn (Step $s) => $s->key === 'approval' && $s->state === 'wait'
					? new Step('approval', 'stuck', $s->actor) : $s, $l['steps']);
			}
		}
		$previous = url()->previous();

		return view('swops::order', [
			'view' => $view,
			'next' => (new NextStep)->for($view, $signals),
			'lines' => $lines,
			'timeline' => (new Timeline)->for($view, $lines),
			'overdue' => $signals->overdue($view),
			// back to the list as it was left; never to another order's page
			'back' => strtok($previous, '?') === route('swops.dashboard') ? $previous : route('swops.dashboard'),
			'pops' => $this->pops($view, $lines, (new Decisions)->forOrder($view->order())),
			'elis' => $elis,
		]);
	}

	/**
	 * What the Freigabe step of an order's eLIS lines shows: the delivery Software Ops proposes, the
	 * stock, and whether the button «Über eLIS liefern» may be pressed. Null while the eLIS path is
	 * off or the order has no eLIS line. The stock is read from eLIS at most once a minute; when
	 * eLIS does not answer it is unknown and the button stays (the delivery checks it again).
	 *
	 * @return array{line: string, text: string, to: ?string, stock: string, short: ?string, disabled: ?string, notes: list<string>,
	 *     open: bool, delivered: bool, orderId: ?string, mailed: bool}|null
	 */
	private function elis(OrderView $view): ?array
	{
		if (! Elis::on()) {
			return null;
		}
		$plan = Plan::for($view);
		if ($plan->lines === []) {
			return null;
		}
		$state = $view->state();
		$stock = '';
		$short = null;
		if ($plan->deliverable()) {
			$known = app(Stock::class)->recent(60);
			if ($known === []) {
				$stock = 'Lager unbekannt';
			} else {
				$left = array_map(fn (string $p) => $known[$p]['valid'] ?? 0, array_keys($plan->quantities));
				$stock = 'an Lager '.implode(', ', $left);
				$missing = array_filter(array_map(fn (string $p, int $n) => $n > ($known[$p]['valid'] ?? 0) ? "{$p} (".($known[$p]['valid'] ?? 0).')' : null,
					array_keys($plan->quantities), $plan->quantities));
				$short = $missing === [] ? null : Format::reason('elis_stock_short', implode(', ', $missing));
			}
		}

		return [
			'line' => $plan->lines[0]->uuid(),
			'text' => $plan->text(),
			'to' => $view->deliveryEmail(),
			'number' => $plan->number,
			'stock' => $stock,
			'short' => $short,
			'disabled' => $plan->blocker !== null ? Format::reason($plan->blocker, $plan->detail) : $short,
			'notes' => array_map(fn (string $r) => Format::reason($r), $plan->needsPerson),
			'open' => ! $plan->delivered(),
			'delivered' => $state->elis_delivered_at !== null,
			'orderId' => $state->elis_order_id,
			'mailed' => $state->elis_mail_at !== null,
		];
	}

	/**
	 * Software Ops' decisions, placed for the overlays: an entry with a line and a step on that
	 * line's track goes on that step (`d-{line}-{step}`; on a line done by hand, ordered to issued go
	 * on its one block, `manual`); every other one under "Weitere
	 * Entscheidungen" (`d-weitere`). The person's own events (`person_*`) are facts the track already shows, not decisions.
	 *
	 * @param  list<array{line: LineView, path: string, steps: list<Step>}>  $lines
	 * @param  list<Entry>  $entries
	 * @return array{lines: array<int, array<string, array{id: string, count: int}>>, overlays: array<string, array{title: string, sub: string, entries: list<Entry>, stepDone: bool}>}
	 */
	private function pops(OrderView $view, array $lines, array $entries): array
	{
		$index = [];
		foreach ($lines as $i => $l) {
			$index[$l['line']->uuid()] = [$i, array_map(fn (Step $s) => $s->key, $l['steps'])];
		}
		$stepDone = fn (int $i, string $key) => (bool) array_filter($lines[$i]['steps'], fn (Step $s) => $s->key === $key && $s->done());
		$overlays = [];
		$buttons = [];
		foreach ($entries as $e) {
			if (str_starts_with($e->eventType, 'person_')) {    // ordered, delivered, undelivered: facts, not decisions
				continue;
			}
			[$i, $keys] = $index[$e->itemUuid ?? ''] ?? [null, []];
			$step = $e->step;
			// a line done by hand has one block for ordering, confirming and the licence
			if ($step !== null && in_array('manual', $keys, true) && in_array($step, ['ordered', 'confirmed', 'issued'], true)) {
				$step = 'manual';
			}
			// an eLIS line has the Freigabe there
			if ($step !== null && in_array('approval', $keys, true) && in_array($step, ['ordered', 'confirmed', 'issued'], true)) {
				$step = 'approval';
			}
			if ($i !== null && $step !== null && in_array($step, $keys, true)) {
				$id = "d-{$i}-{$step}";
				$line = $lines[$i]['line'];
				$label = $step === 'manual' ? 'Bestellt bis Lizenz' : Format::STEPS[$step];
				$overlays[$id] ??= ['title' => "Entscheidungen zu «{$label}»", 'sub' => $line->quantity().' × '.$line->title(), 'entries' => [],
					'stepDone' => $stepDone($i, $step)];
				$buttons[$i][$step] = ['id' => $id, 'count' => ($buttons[$i][$step]['count'] ?? 0) + 1];
			} else {
				$id = 'd-weitere';
				$overlays[$id] ??= ['title' => 'Weitere Entscheidungen', 'sub' => 'Bestellung '.$view->number().', ohne eigenen Schritt', 'entries' => [], 'stepDone' => false];
			}
			$overlays[$id]['entries'][] = $e;
		}

		return ['lines' => $buttons, 'overlays' => $overlays];
	}
}
