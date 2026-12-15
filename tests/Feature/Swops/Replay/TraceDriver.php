<?php

declare(strict_types=1);

namespace Tests\Feature\Swops\Replay;

use App\Enums\InvoiceStatus;
use App\Models\LicenceOrder;
use App\Swops\Domain\ShopNumber;
use App\Swops\Intake\Inbox;
use App\Swops\Intake\MailIntake;
use App\Swops\Intake\Processor;
use App\Swops\Models\SwopsEvent;
use App\Swops\Models\SwopsMail;
use App\Swops\Models\SwopsOutcome;
use App\Swops\Support\State;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Runs the events of a reference trace through the app's own intake: the invoice observer for a
 * payment, the mail intake for the mails (and the person orderings it derives from them), the inbox
 * for the person deliveries and the daily check, and the processor after each event. Counterpart of
 * the event loop of `run_replay` in `flow/replay.py` (the arrival of `ctx.mails` up to each event's
 * time, then the event). What the app's intake cannot reproduce (a person ordering the mail intake
 * did not derive) and every event the processor failed are collected as problems, so the parity test
 * reports them as differences.
 */
final class TraceDriver
{
	/** @var list<string> */
	private array $problems = [];

	/**
	 * Drives the trace in `$folder` over the world `TraceSeeder::seed` built and returns the
	 * `swops_outcomes` rows, ordered by id, in the shape of the reference `expected.csv`.
	 *
	 * @return list<array<string, string>>
	 */
	public function run(string $folder): array
	{
		$this->problems = [];
		$start = CarbonImmutable::parse((string) self::json("{$folder}/meta.json")['start']);
		$mails = [];
		foreach (self::lines("{$folder}/mails.jsonl") as $mail) {
			$mails[] = [CarbonImmutable::parse((string) $mail['date']), $mail];
		}
		usort($mails, fn (array $a, array $b): int => $a[0] <=> $b[0]);    // stable: ties keep the trace order
		// before the start the reference takes its state from the world, not from events
		while ($mails !== [] && $mails[0][0]->lessThan($start)) {
			SwopsMail::fromMailArray(array_shift($mails)[1]);
		}
		try {
			foreach (self::lines("{$folder}/events.jsonl") as $event) {
				$time = CarbonImmutable::parse((string) $event['time'])->setTimezone(config('app.timezone'));
				Carbon::setTestNow($time);
				$due = [];
				while ($mails !== [] && $mails[0][0]->lessThanOrEqualTo($time)) {
					$due[] = array_shift($mails)[1];
				}
				app(MailIntake::class)->storeMany($due);
				$this->step((string) $event['kind'], $event, $time);
				State::put(State::MAIL_FETCH, $time->addSeconds((int) config('swops.gmail.lag_seconds')));    // the replay's fetch has seen every mail up to the event
				app(Processor::class)->run();
			}
		} finally {
			Carbon::setTestNow();
		}
		foreach (SwopsEvent::whereNotNull('failed_at')->orderBy('id')->get() as $failed) {
			$this->problems[] = "! failed event {$failed->event_id} ({$failed->type}): {$failed->error}";
		}

		return SwopsOutcome::orderBy('id')->get()->map(fn (SwopsOutcome $o): array => [
			'time' => CarbonImmutable::instance($o->time)->setTimezone(config('app.timezone'))->toIso8601String(),
			'event_type' => (string) $o->event_type,
			'rule' => $o->rule === null ? '' : (string) $o->rule,
			'kind' => (string) $o->kind,
			'reason' => (string) $o->reason,
			'route' => (string) $o->route,
			'order_number' => (string) $o->order_number,
			'event_id' => (string) $o->event_id,
			'detail' => (string) $o->detail,
		])->all();
	}

	/**
	 * What the app's intake could not reproduce, and the events the processor failed.
	 *
	 * @return list<string>
	 */
	public function problems(): array
	{
		return $this->problems;
	}

	/** @param  array<string, mixed>  $event */
	private function step(string $kind, array $event, CarbonImmutable $time): void
	{
		$number = $kind === 'mail' || $kind === 'daily' ? '' : ShopNumber::pad(ShopNumber::normalize((string) $event['order_number']));
		match ($kind) {
			'paid' => $this->paid($number, $time),
			'person_ordered' => $this->personOrdered($number, $time),
			'person_delivered' => app(Inbox::class)->record("person_delivered:{$number}", 'person_delivered', $time, ['order_number' => $number]),
			'mail' => null,    // the mail intake recorded it
			'daily' => app(Inbox::class)->record('daily:'.$time->toIso8601String(), 'daily', $time),
			default => throw new InvalidArgumentException("unknown trace event: {$kind}"),
		};
	}

	/** The app pays the order's invoice; the invoice observer records `pay:{number}`. */
	private function paid(string $number, CarbonImmutable $time): void
	{
		$order = LicenceOrder::query()->where('number', $number)->firstOrFail();
		if ($order->invoice === null) {
			$this->problems[] = "! paid {$number} at {$time->toIso8601String()}: the order has no invoice";

			return;
		}
		$order->invoice->status = InvoiceStatus::Paid;
		$order->invoice->save();
	}

	/** The mail intake derives a person's ordering from VIAK's order mail; one it did not derive is a problem. */
	private function personOrdered(string $number, CarbonImmutable $time): void
	{
		$id = "person_ordered:{$number}";
		$recorded = SwopsEvent::firstWhere('event_id', $id);
		if ($recorded !== null && $recorded->occurred_at->getTimestamp() === $time->getTimestamp()) {
			return;
		}
		$this->problems[] = "! person_ordered {$number} at {$time->toIso8601String()}: "
			.($recorded === null ? 'not derived by the mail intake' : 'derived at '.CarbonImmutable::instance($recorded->occurred_at)->toIso8601String());
		if ($recorded === null) {
			app(Inbox::class)->record($id, 'person_ordered', $time, ['order_number' => $number]);
		}
	}

	/** @return array<array-key, mixed> */
	private static function json(string $file): array
	{
		return json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
	}

	/** @return list<array<string, mixed>> */
	private static function lines(string $file): array
	{
		$rows = [];
		foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
			$rows[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
		}

		return $rows;
	}
}
