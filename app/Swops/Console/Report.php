<?php

declare(strict_types=1);

namespace App\Swops\Console;

use App\Swops\Elis\Elis;
use App\Swops\Elis\Record;
use App\Swops\Models\SwopsEvent;
use App\Swops\Review\Decisions;
use App\Swops\Review\Entry;
use App\Swops\Review\HandLines;
use App\Swops\Support\AppTime;
use App\Swops\Support\State;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `swops:report`: what Software Ops decided in a period, per rule and per order line and step, next
 * to what really happened, the paid lines done by hand that are late (`HandLines`, at the end of the
 * period), the record of the eLIS path while it is on (`Elis\Record`) and the events that failed. Readable, or one JSON object with `--json`.
 * It prints customer data (mail texts), so it is for the people who review the shadow run, over SSH.
 * No Python counterpart.
 */
final class Report extends Command
{
	protected $signature = 'swops:report {--since= : start, default 7 days ago} {--until= : end, default now; a date alone means the end of that day} {--json : print one JSON object}';

	protected $description = 'Report the decisions of Software Ops next to the real steps';

	public function handle(Decisions $decisions, HandLines $handLines): int
	{
		$tz = config('app.timezone');
		$from = $this->option('since') ? CarbonImmutable::parse((string) $this->option('since'), $tz) : CarbonImmutable::now($tz)->subDays(7)->startOfDay();
		$until = (string) $this->option('until');
		$to = $until === '' ? CarbonImmutable::now($tz) : CarbonImmutable::parse($until, $tz);
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $until)) {
			$to = $to->endOfDay();    // a date alone includes that day
		}
		$data = [
			'from' => $from,
			'to' => $to,
			'mode' => (string) config('swops.mode'),
			'last_mail_fetch' => State::get(State::MAIL_FETCH),
			'last_daily_check' => State::get(State::DAILY_CHECK),
			'counts' => $decisions->counts($from, $to),
			'entries' => $decisions->between($from, $to),
			'late_by_hand' => $handLines->late($to),
			'failed_events' => SwopsEvent::whereNotNull('failed_at')->orderBy('failed_at')->get(),
			// the record behind the switch of the eLIS delivery from approve to alone; null while that path is off
			'elis' => Elis::on() ? Record::between($from, $to) : null,
		];
		$this->option('json') ? $this->json($data) : $this->readable($data);

		return self::SUCCESS;
	}

	/** @param  array<string, mixed>  $d */
	private function json(array $d): void
	{
		$time = fn (?CarbonImmutable $t): ?string => $t === null ? null : AppTime::of($t)->toIso8601String();
		$this->output->writeln(json_encode([
			'from' => $time($d['from']),
			'to' => $time($d['to']),
			'mode' => $d['mode'],
			'last_mail_fetch' => $time($d['last_mail_fetch']),
			'last_daily_check' => $time($d['last_daily_check']),
			'counts' => $d['counts'],
			'entries' => array_map(fn (Entry $e) => $e->toArray(), $d['entries']),
			'late_by_hand' => array_map(fn (array $l) => [...$l, 'paid_at' => $time($l['paid_at'])], $d['late_by_hand']),
			'elis' => $d['elis'],
			'failed_events' => $d['failed_events']->map(fn (SwopsEvent $e) => [
				'event_id' => $e->event_id, 'type' => $e->type, 'failed_at' => $time(CarbonImmutable::instance($e->failed_at)), 'error' => $e->error,
			])->all(),
		], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);    // raw: the console formatter must not touch mail texts
	}

	/** @param  array<string, mixed>  $d */
	private function readable(array $d): void
	{
		$this->line("Software Ops report {$this->date($d['from'])} – {$this->date($d['to'])} (mode {$d['mode']})");
		$this->line("Last mail fetch: {$this->date($d['last_mail_fetch'])} · last daily check: {$this->date($d['last_daily_check'])}");
		$this->newLine();
		foreach ($d['counts'] as $rule => $kinds) {
			$this->line("{$rule}: ".implode(', ', array_map(fn (string $kind, int $n) => "{$n} {$kind}", array_keys($kinds), $kinds)));
		}
		$byOrder = [];
		foreach ($d['entries'] as $e) {
			$byOrder[$e->orderNumber ?? '-'][] = $e;
		}
		foreach ($byOrder as $number => $entries) {
			$this->newLine();
			$this->line("Order {$number}");
			foreach ($entries as $e) {
				$this->line('  '.$this->entryLine($e));
			}
		}
		$this->newLine();
		$this->line('Late by hand: '.count($d['late_by_hand']));
		foreach ($d['late_by_hand'] as $l) {
			$this->line("  {$l['order_number']} {$l['title']} ({$l['supplier_path']}) paid {$this->date($l['paid_at'])}");
		}
		if ($d['elis'] !== null) {
			$e = $d['elis'];
			$this->newLine();
			$this->line("eLIS (mode {$e['mode']}): {$e['proposals']} proposals, {$e['by_button']} delivered by the button, {$e['alone']} by Software Ops alone");
			if ($e['refusals'] !== []) {
				$this->line('  refused: '.implode(', ', array_map(fn (string $reason, int $n) => "{$reason} {$n}", array_keys($e['refusals']), $e['refusals'])));
			}
			$this->line("  approvals in a row: {$e['approvals_in_a_row']}");
		}
		$this->newLine();
		$this->line('Failed events: '.$d['failed_events']->count());
		foreach ($d['failed_events'] as $e) {
			$this->line("  {$e->event_id} ({$e->type}) {$this->date(CarbonImmutable::instance($e->failed_at))}: {$e->error}");
		}
	}

	private function entryLine(Entry $e): string
	{
		$line = $this->date($e->moment).' '.($e->rule === null ? 'person' : "rule {$e->rule}")." {$e->kind}";
		$line .= $e->reason === null ? '' : " {$e->reason}";
		$line .= $e->step === null ? '' : " → {$e->step}";
		if ($e->action !== null) {
			$line .= ": {$e->action['kind']}".($e->action['subject'] === null ? '' : " \"{$e->action['subject']}\"");
		}
		if ($e->action !== null && ! $e->effective && in_array($e->action['kind'], ['supplier', 'delivery', 'shipped'], true)) {
			$line .= $e->realAt === null ? ' · no real step yet' : " · real {$this->date($e->realAt)} ({$this->gap($e->moment, $e->realAt)})";
		}

		return $line;
	}

	private function gap(CarbonImmutable $moment, CarbonImmutable $real): string
	{
		$minutes = intdiv(abs($real->getTimestamp() - $moment->getTimestamp()), 60);

		return sprintf('Software Ops %d h %d min %s', intdiv($minutes, 60), $minutes % 60, $real >= $moment ? 'earlier' : 'later');
	}

	private function date(?CarbonImmutable $t): string
	{
		return $t === null ? 'never' : AppTime::of($t)->format('d.m.Y H:i');
	}
}
