<?php

declare(strict_types=1);

namespace App\Swops\Dashboard;

use App\Swops\Orders\LineView;
use App\Swops\Orders\OrderView;
use Carbon\CarbonImmutable;

/**
 * The order page's history ("Verlauf"), built from the facts the tracks show: the order coming in,
 * the payment, and each step done on a line, oldest first. Not from `swops_history`, whose rows are
 * machine log lines. A step without a time (its mark is missing) has no row. No Python counterpart.
 */
final class Timeline
{
	/**
	 * @param  list<array{line: LineView, path: string, steps: list<Step>}>  $lines
	 * @return list<array{at: CarbonImmutable, actor: string, text: string}>
	 */
	public function for(OrderView $o, array $lines): array
	{
		$items = implode(', ', array_map(fn (array $l) => $l['line']->quantity().' × '.$l['line']->title(), $lines));
		$to = $o->deliveryEmail() === null ? '' : " Lizenzen an {$o->deliveryEmail()}.";
		$rows = [['at' => $o->date(), 'actor' => 'Shop', 'text' => "Bestellung eingegangen: {$items}.{$to}"]];

		$pay = $lines[0]['steps'][0] ?? null;
		if ($pay !== null && $pay->done() && $pay->at !== null && $pay->actor !== 'Gratis') {
			$total = Format::chf($o->grandTotal());
			$rows[] = ['at' => $pay->at, 'actor' => $pay->actor, 'text' => $pay->actor === 'RMA'
				? "Zahlung CHF {$total} in RMA verbucht." : "Zahlung CHF {$total} per {$pay->actor} bestätigt."];
		}

		$multi = count($lines) > 1;
		foreach ($lines as $l) {
			foreach ($l['steps'] as $step) {
				if ($step->key === 'paid' || ! $step->done() || $step->at === null) {
					continue;
				}
				$text = $this->text($step, $l['line']);
				$rows[] = ['at' => $step->at, 'actor' => (string) $step->actor, 'text' => $multi ? "{$l['line']->title()}: {$text}" : $text];
			}
		}
		$mailed = $o->state()->elis_mail_at;
		if ($mailed !== null) {    // our own mail after an eLIS delivery: history, not a step
			$rows[] = ['at' => CarbonImmutable::instance($mailed), 'actor' => 'Software Ops', 'text' => "Hinweis-Mail an {$o->deliveryEmail()} gesendet."];
		}
		// oldest first; rows at the same moment keep their order
		$keyed = array_map(fn (array $r, int $i) => [$r['at']->getTimestamp(), $i, $r], $rows, array_keys($rows));
		usort($keyed, fn (array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

		return array_column($keyed, 2);
	}

	private function text(Step $step, LineView $line): string
	{
		$state = $line->state();

		return match ($step->key) {
			'ordered' => $step->state === 'so' ? 'Bestell-Mail an ComLine gesendet.' : 'Bei ComLine bestellt.',
			'confirmed' => 'Bestätigung von ComLine'.(filled($state->supplier_order_no) ? ", ComLine-Auftrag {$state->supplier_order_no}" : '').'.',
			'approval' => $step->state === 'so' ? 'Über eLIS geliefert, ohne Freigabe.' : 'Lieferung über eLIS freigegeben.',
			'issued' => 'Lizenz verbucht'.($state->licence_end ? ', läuft bis '.$state->licence_end->format('d.m.Y') : '').'.',
			default => match (true) {
				$step->actor === 'eLIS' => 'Lizenzen von McNeel geliefert, «Versendet» gesetzt.',
				$step->state === 'so' => 'Hinweis-Mail gesendet, «Versendet» gesetzt.',
				default => '«Versendet» gesetzt.',
			},
		};
	}
}
