<?php

declare(strict_types=1);

namespace App\Swops\Dashboard;

use App\Swops\Orders\LineView;
use App\Swops\Orders\OrderView;
use App\Swops\Review\Decisions;
use App\Swops\Review\Entry;
use App\Swops\Support\State;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The Software Ops dashboard: the order list and one order's page. Read-only, for admins; the
 * design is `automation/sales-hub/dashboard-design.md` and mockup v5 in viak-docs. Nothing here
 * writes: the orders come through `Board` (`Orders::readOnly()`). No Python counterpart.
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
		]);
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
