<?php

declare(strict_types=1);

namespace App\Swops\Tools;

use App\Swops\Domain\ShopNumber;
use App\Swops\Models\SwopsAction;
use App\Swops\Models\SwopsMail;
use App\Swops\Orders\LineView;
use App\Swops\Orders\OrderView;
use App\Swops\Support\AppTime;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The rule tools of phase 1, in shadow mode. Port of `core/tools.py` (`send_supplier_order`,
 * `record_supplier_update`, `send_delivery_mail`, `mark_line_shipped`, `label_mail`,
 * `refer_to_person`, the helpers `_record`, `_event`, `_send`, `_mail`, `_supplier_source`,
 * `_source_bound`, `_require_*`, `_delivery_template`) and of the rule-only invoice upload of
 * `_rule4` in `flow/engine.py`. Each tool makes the reference's checks in the same order with the
 * same refusal codes. Its effects are only Software Ops rows: a `swops_actions` row per recorded
 * entry, `swops_lines` fields and `swops_history`; nothing is sent and no app table is written.
 * Each call runs in one transaction. Not final: a test of the engine replaces it with a double.
 */
class ToolDispatcher
{
	/** `LABELS` of `core/schemas.py`. */
	public const LABELS = ['Agent/Bestellung', 'Agent/Lieferant', 'Agent/Support', 'Agent/Übergabe', 'Agent/Erledigt', 'Agent/Ignoriert'];

	/** `OUTCOMES` of `core/schemas.py`. */
	public const OUTCOMES = ['received', 'issued', 'question', 'problem'];

	/** R65: ComLine's own sender domains. */
	private const SUPPLIER_DOMAINS = ['comline-shop.de', 'comline.de'];

	private const EMAIL = '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)+/';

	private const ORDER_NO_8 = '/(?<!\d)\d{8}(?!\d)/u';

	/**
	 * @param  array<string, mixed>  $args
	 * @return array{status: string}
	 */
	public function dispatch(Session $s, string $name, array $args): array
	{
		$tool = match ($name) {
			'send_supplier_order' => $this->sendSupplierOrder(...),
			'record_supplier_update' => $this->recordSupplierUpdate(...),
			'send_delivery_mail' => $this->sendDeliveryMail(...),
			'mark_line_shipped' => $this->markLineShipped(...),
			'label_mail' => $this->labelMail(...),
			'refer_to_person' => $this->referToPerson(...),
			'upload_supplier_invoice' => $this->uploadSupplierInvoice(...),
			default => throw new RuleViolation('unknown_tool', 'no such tool'),
		};

		return DB::transaction(fn () => $tool($s, $args));
	}

	/** The delivery notice template of a line's manufacturer. Port of `_delivery_template`. */
	public static function deliveryTemplate(LineView $line): string
	{
		$maker = mb_strtolower($line->manufacturer() ?? '');
		foreach (['chaos', 'maxon'] as $key) {
			if (str_starts_with($maker, $key)) {
				return "delivery_notice_{$key}";
			}
		}

		throw new RuleViolation('no_template', 'no delivery notice template for this manufacturer');
	}

	// --- tools -----------------------------------------------------------------

	/** @param  array<string, mixed>  $a */
	private function sendSupplierOrder(Session $s, array $a): array
	{
		$order = $this->order($s, $a['order_number']);
		$this->requireNotFrozen($order);
		$this->requirePaid($order);
		$lines = $order->comlineLines();
		if ($lines === []) {
			throw new RuleViolation('no_comline_items', 'order has no ComLine items');
		}
		if ($order->deliveryEmail() === null) {
			throw new RuleViolation('missing_account_email', 'order has no delivery e-mail');
		}
		foreach ($lines as $line) {
			if ($line->state()->supplier_ordered_at !== null) {
				throw new RuleViolation('already_ordered', 'this order was already sent to the supplier');
			}
		}
		Limits::check($s, 'supplier');
		$this->noFreeText($a['note'] ?? null);
		$items = implode("\n", array_map(self::comlineItemLine(...), $lines));
		$body = str_replace('{{comline.items}}', $items, Templates::get('comline_order'));
		$result = $this->send($s, 'send_supplier_order', 'supplier', [(string) config('swops.supplier_address')],
			'Bestellung {{order.number}}', $body, $order, 'supplier');
		if ($s->movesStatus()) {
			foreach ($lines as $line) {
				$line->state()->supplier_ordered_at = AppTime::of($s->moment);
				$line->state()->save();
			}
		}

		return $result;
	}

	/** @param  array<string, mixed>  $a */
	private function recordSupplierUpdate(Session $s, array $a): array
	{
		$order = $this->order($s, $a['order_number']);
		$this->requireNotFrozen($order);
		if (! in_array($a['outcome'], self::OUTCOMES, true)) {
			throw new RuleViolation('bad_outcome', 'outcome must be one of '.implode(', ', self::OUTCOMES));
		}
		$source = $this->mail($a['source_message_id']);
		if (! $this->supplierSource($s, $source)) {
			throw new RuleViolation('source_not_supplier',
				'source_message_id is not a ComLine mail or a mail in a ComLine thread');
		}
		if (! $this->sourceBound($s, $order, $source)) {
			throw new RuleViolation('source_not_bound',
				'the ComLine mail does not name this order (shop number, ComLine order number or its thread)');
		}
		$lines = $order->comlineLines();
		if ($lines === []) {
			throw new RuleViolation('no_comline_items', 'order has no ComLine items');
		}
		$uuid = $a['item_uuid'] ?? null;
		if (self::given($uuid)) {
			$lines = array_values(array_filter($lines, fn (LineView $l) => $l->uuid() === $uuid));
			if ($lines === []) {
				throw new RuleViolation('no_item', 'item_uuid is not a ComLine item of this order');
			}
		} elseif (count($lines) > 1) {
			throw new RuleViolation('item_required', 'order has several ComLine items: give item_uuid');
		}
		$issued = $a['outcome'] === 'issued';
		$end = null;
		if ($issued && ($a['licence_end'] ?? null) !== null) {
			$end = self::isoDate($a['licence_end']);
			if ($end === null) {
				throw new RuleViolation('implausible_date', 'licence_end must be an ISO date');
			}
			$today = $s->moment->toDateString();
			if (! ($today < $end && $end <= self::fourYearsOn($today))) {
				throw new RuleViolation('implausible_date', 'licence_end must be in the future, within 4 years');
			}
		}
		$estimated = (bool) ($a['licence_end_estimated'] ?? false);
		foreach ($lines as $line) {
			$state = $line->state();
			if (self::given($a['supplier_order_no'] ?? null)) {
				$state->supplier_order_no = $a['supplier_order_no'];
			}
			// R89: a repeated report does not move the status clock
			if ($a['outcome'] === 'received' && $state->confirmed_at === null) {
				$state->confirmed_at = AppTime::of($s->moment);
			}
			if ($issued && $state->issued_at === null) {
				$state->issued_at = AppTime::of($s->moment);
			}
			if ($issued && self::given($a['licence_id'] ?? null)) {
				$state->licence_id = $a['licence_id'];
			}
			if ($end !== null) {
				$state->licence_end = $end;
				$state->licence_end_estimated = $estimated;
			}
			$state->save();
		}
		$this->record($s, [
			'tool' => 'record_supplier_update', 'kind' => 'update', 'order_number' => $order->number(),
			'message_id' => $a['source_message_id'], 'outcome' => $a['outcome'],
			'item_uuid' => count($lines) === 1 ? $lines[0]->uuid() : null,
			'supplier_order_no' => $a['supplier_order_no'] ?? null, 'licence_id' => $a['licence_id'] ?? null,
			'licence_end' => $a['licence_end'] ?? null, 'licence_end_estimated' => $estimated,
		], $order);
		$this->event($s, $order, 'record_supplier_update', "Lieferant: {$a['outcome']}");

		return ['status' => 'recorded'];
	}

	/** @param  array<string, mixed>  $a */
	private function sendDeliveryMail(Session $s, array $a): array
	{
		$order = $this->order($s, $a['order_number']);
		$this->requireNotFrozen($order);
		$this->requirePaid($order);
		$line = $this->item($order, $a['item_uuid']);
		if ($line->dispatchedAt() !== null || $this->deliveryRecorded($s, $order, $line)) {
			throw new RuleViolation('already_delivered', 'the delivery mail for this item was already sent');
		}
		// R79: licence data alone can be the licence a renewal line renews; it must be recorded as issued
		$state = $line->state();
		if (! ($state->issued_at !== null && (self::given($state->licence_id) || $state->licence_end !== null))) {
			throw new RuleViolation('licence_not_recorded', 'no issued licence recorded for this item');
		}
		$template = self::deliveryTemplate($line);
		Limits::check($s, 'mail');
		$this->noFreeText($a['personal_text'] ?? null);
		$body = str_replace('{{personal_text}}', '', Templates::get($template));
		$email = $order->deliveryEmail();

		return $this->send($s, 'send_delivery_mail', 'delivery', $email === null ? [] : [$email],
			'Ihre Lizenz: {{item.title}} (Bestellung {{order.number}})', $body, $order, 'delivery',
			['item_uuid' => $line->uuid()], ['item_uuid' => $line->uuid()]);
	}

	/** @param  array<string, mixed>  $a */
	private function markLineShipped(Session $s, array $a): array
	{
		$order = $this->order($s, $a['order_number']);
		$this->requireNotFrozen($order);
		$this->requirePaid($order);
		$line = $this->item($order, $a['item_uuid']);
		if (! $this->deliveryRecorded($s, $order, $line)) {
			throw new RuleViolation('delivery_not_sent', 'no delivery mail was sent for this item');
		}
		// Software Ops' own shipped mark; the app's dispatched_at is never touched
		if ($s->movesStatus()) {
			$line->state()->delivered_at = AppTime::of($s->moment);
			$line->state()->save();
		}
		$this->record($s, ['tool' => 'mark_line_shipped', 'kind' => 'shipped', 'order_number' => $order->number(),
			'item_uuid' => $line->uuid()], $order);
		$this->event($s, $order, 'mark_line_shipped', "Position versendet: {$line->title()}");

		return ['status' => 'recorded'];
	}

	/** @param  array<string, mixed>  $a */
	private function labelMail(Session $s, array $a): array
	{
		$this->mail($a['message_id']);
		if (! in_array($a['label'], self::LABELS, true)) {
			throw new RuleViolation('label_not_allowed', 'label is not in the fixed list');
		}
		$this->record($s, ['tool' => 'label_mail', 'kind' => 'label', 'message_id' => $a['message_id'], 'label' => $a['label']]);

		return ['status' => 'recorded'];
	}

	/** @param  array<string, mixed>  $a */
	private function referToPerson(Session $s, array $a): array
	{
		$mid = $a['message_id'] ?? null;
		if (self::given($mid)) {
			$this->mail($mid);
		}
		$order = self::given($a['order_number'] ?? null) ? $this->order($s, $a['order_number']) : null;
		$entry = ['tool' => 'refer_to_person', 'kind' => 'handover', 'reason' => $a['reason'],
			'summary' => $a['summary'], 'suggested_next_step' => $a['suggested_next_step']];
		if (self::given($mid)) {
			$entry['message_id'] = $mid;
		}
		if ($order !== null) {
			$entry['order_number'] = $order->number();
		}
		$this->record($s, $entry, $order);
		if (self::given($mid)) {
			$this->record($s, ['tool' => 'refer_to_person', 'kind' => 'label', 'message_id' => $mid, 'label' => 'Agent/Übergabe']);
		}
		$this->event($s, $order, 'refer_to_person', "Übergabe: {$a['reason']}");

		return ['status' => 'recorded'];
	}

	/**
	 * Rule 4's upload (`_rule4` in `flow/engine.py`, contract "upload_supplier_invoice"): once per
	 * ComLine invoice number, linked to the order only when it is a known managed order. No
	 * refusals of its own and no history row; the same number again is `done`.
	 *
	 * @param  array<string, mixed>  $a
	 */
	private function uploadSupplierInvoice(Session $s, array $a): array
	{
		$number = (string) $a['invoice_no'];
		if (SwopsAction::where('kind', 'invoice_upload')->where('key', $number)->where('mode', $s->mode)->exists()) {
			return ['status' => 'done'];
		}
		$given = $a['order_number'] ?? null;
		$order = self::given($given) && self::isNumber($given) ? $s->orders->find($given) : null;
		$this->record($s, ['tool' => 'upload_supplier_invoice', 'kind' => 'invoice_upload', 'message_id' => $a['message_id'],
			'invoice_no' => $number, 'order_number' => $order?->number()], $order, key: $number);

		return ['status' => 'recorded'];
	}

	// --- write helpers ---------------------------------------------------------

	/**
	 * Port of `_send`: fill, recipient check, record, counters, history.
	 *
	 * @param  list<string>  $to
	 * @param  array<string, mixed>  $extra
	 * @param  array<string, mixed>  $more
	 */
	private function send(Session $s, string $tool, string $kind, array $to, string $subject, string $body,
		OrderView $order, string $checkKind, array $extra = [], array $more = []): array
	{
		$subject = Placeholders::fill($subject, $order, $extra);
		$body = Placeholders::fill($body, $order, $extra);
		Recipients::check($checkKind, $to, $order);
		$entry = ['tool' => $tool, 'kind' => $kind, 'to' => $to, 'subject' => $subject, 'body' => $body,
			'order_number' => $order->number(), ...$more];
		$this->record($s, $entry, $order, mail: true, supplier: $kind === 'supplier');
		$this->event($s, $order, $tool, "{$kind} mail an ".implode(', ', $to).": {$subject}");

		return ['status' => 'sent'];
	}

	/**
	 * Port of `_record`: one `swops_actions` row per entry. The mail fields go in `to`, `subject` and
	 * `body`, the other keys in `data`; a mail gets its own Message-ID. Counters count as in Python.
	 *
	 * @param  array<string, mixed>  $entry
	 */
	private function record(Session $s, array $entry, ?OrderView $order = null, bool $mail = false, bool $supplier = false, ?string $key = null): void
	{
		$uuid = $entry['item_uuid'] ?? null;
		SwopsAction::create([
			'kind' => $entry['kind'],
			'key' => $key,
			'licence_order_id' => $order?->order()->id,
			'licence_order_item_id' => is_string($uuid) ? $order?->line($uuid)?->item()->id : null,
			'message_id' => $mail ? '<swops-'.Str::uuid().'@viak.ch>' : null,
			'to' => $entry['to'] ?? null,
			'subject' => $entry['subject'] ?? null,
			'body' => $entry['body'] ?? null,
			'data' => Arr::except($entry, ['to', 'subject', 'body']),
			'mode' => $s->mode,
			'occurred_at' => AppTime::of($s->moment),
		]);
		if ($mail) {
			$s->counters['mails'] = ($s->counters['mails'] ?? 0) + 1;
			if ($supplier) {
				$s->counters['supplier_orders'] = ($s->counters['supplier_orders'] ?? 0) + 1;
			}
		}
	}

	/** Port of `_event`: a history row of the order, dated with the session's moment. */
	private function event(Session $s, ?OrderView $order, string $tool, string $text): void
	{
		// ComLine's report is a real fact; everything else is Software Ops' own action
		$order?->addHistory($s->moment, $s->actor, $tool, $text, mode: $tool === 'record_supplier_update' ? null : $s->mode);
	}

	/** Whether the delivery mail for the line was recorded in the session's mode. */
	private function deliveryRecorded(Session $s, OrderView $order, LineView $line): bool
	{
		return SwopsAction::where('kind', 'delivery')->where('licence_order_id', $order->order()->id)
			->where('licence_order_item_id', $line->item()->id)->where('mode', $s->mode)->exists();
	}

	/** Phase 1 takes no free text: `note` and `personal_text` must be absent or empty. */
	private function noFreeText(mixed $text): void
	{
		if (self::given($text)) {
			throw new RuleViolation('free_text_not_in_phase_1', 'free text (note, personal_text) comes with the AI phase');
		}
	}

	/** R67: VIAK's real ComLine mails list "<quantity>x <shop title>"; the article no is an optional suffix. */
	private static function comlineItemLine(LineView $line): string
	{
		$text = '- '.$line->quantity().'x '.$line->title();
		$article = $line->articleNo();

		return self::given($article) ? "{$text} (Art.-Nr. {$article})" : $text;
	}

	// --- lookups ---------------------------------------------------------------

	/** Port of `_order`: a managed order by its five or six digits. */
	private function order(Session $s, mixed $number): OrderView
	{
		$order = self::isNumber($number) ? $s->orders->find($number) : null;
		if ($order === null) {
			throw new RuleViolation('not_found', 'no such order');
		}

		return $order;
	}

	/** Port of `_item`: any line of the order. */
	private function item(OrderView $order, mixed $uuid): LineView
	{
		$line = is_string($uuid) ? $order->line($uuid) : null;
		if ($line === null) {
			throw new RuleViolation('no_item', 'item_uuid is not an item of this order');
		}

		return $line;
	}

	/**
	 * Port of `_mail`: a stored mail by its id (`gmail_id`), in the domain shape.
	 *
	 * @return array<string, mixed>
	 */
	private function mail(mixed $id): array
	{
		$mail = is_string($id) ? SwopsMail::where('gmail_id', $id)->first() : null;
		if ($mail === null) {
			throw new RuleViolation('not_found', 'no such mail');
		}

		return $mail->toMailArray();
	}

	private function requireNotFrozen(OrderView $order): void
	{
		if ($order->frozen()) {
			throw new RuleViolation('frozen', 'the order is frozen (refund, cancellation or storno)');
		}
	}

	private function requirePaid(OrderView $order): void
	{
		if ($order->payment() !== 'paid') {
			throw new RuleViolation('not_paid', 'order is not paid');
		}
	}

	/**
	 * Port of `_supplier_source` (R65): a mail from a ComLine address, or a mail in the same thread as
	 * one. The thread holds the mails that had arrived at the session's moment (`threadMails`).
	 *
	 * @param  array<string, mixed>  $m
	 */
	private function supplierSource(Session $s, array $m): bool
	{
		if (self::fromSupplier($m)) {
			return true;
		}
		$thread = $m['thread_id'] ?? null;

		return self::given($thread)
			&& self::threadMails($s, (string) $thread)->contains(fn (SwopsMail $o) => self::fromSupplier($o->toMailArray()));
	}

	/**
	 * Port of `_source_bound`: the supplier mail names this order, by the shop number in the mail or
	 * in its thread, or by an 8-digit number that is a supplier_order_no of one of the order's lines.
	 * The shop number is found as five or six digits (`ShopNumber::namedIn`).
	 *
	 * @param  array<string, mixed>  $m
	 */
	private function sourceBound(Session $s, OrderView $order, array $m): bool
	{
		$thread = $m['thread_id'] ?? null;
		$mails = [$m];
		if (self::given($thread)) {
			foreach (self::threadMails($s, (string) $thread) as $other) {
				$mails[] = $other->toMailArray();
			}
		}
		foreach ($mails as $mail) {
			if (ShopNumber::namedIn($order->numberInt(), self::text($mail))) {
				return true;
			}
		}
		$known = [];
		foreach ($order->lines() as $line) {
			if (self::given($line->state()->supplier_order_no)) {
				$known[] = (string) $line->state()->supplier_order_no;
			}
		}
		preg_match_all(self::ORDER_NO_8, self::text($m), $found);

		return array_intersect($found[0], $known) !== [];
	}

	/**
	 * The stored mails of a thread that had arrived at the session's moment, in store order: the
	 * thread as the reference's `ctx.mails` holds it at that time (a mail enters it once its date has
	 * come). A mail looked up by its own id is not bounded.
	 *
	 * @return Collection<int, SwopsMail>
	 */
	private static function threadMails(Session $s, string $thread): Collection
	{
		return SwopsMail::where('thread_id', $thread)->where('sent_at', '<=', AppTime::of($s->moment))->orderBy('id')->get();
	}

	/** @param  array<string, mixed>  $m */
	private static function fromSupplier(array $m): bool
	{
		$address = mb_strtolower(self::address($m['from'] ?? null) ?? '');
		foreach (self::SUPPLIER_DOMAINS as $domain) {
			if (str_ends_with($address, '@'.$domain)) {
				return true;
			}
		}

		return false;
	}

	/** Port of `_address`: the first e-mail address in a header value (or in the first of a list). */
	private static function address(mixed $value): ?string
	{
		if (is_array($value)) {
			$value = $value[0] ?? null;
		}

		return preg_match(self::EMAIL, (string) $value, $m) === 1 ? $m[0] : null;
	}

	/** @param  array<string, mixed>  $m */
	private static function text(array $m): string
	{
		return (string) ($m['subject'] ?? '')."\n".(string) ($m['body'] ?? '');
	}

	// --- values ----------------------------------------------------------------

	/** Python truthiness for an optional argument: null and '' are not given. */
	private static function given(mixed $value): bool
	{
		return $value !== null && $value !== '';
	}

	/** An order number argument: digits only (five or six, `Orders::find` normalises them). */
	private static function isNumber(mixed $value): bool
	{
		return is_int($value) || (is_string($value) && preg_match('/\A\d+\z/', $value) === 1);
	}

	/**
	 * The date a string names, as `Y-m-d`, else null. Port of `date.fromisoformat` of Python 3.11 (the
	 * reference venv runs 3.11.0; C `parse_isoformat_date` and `iso_to_ymd`): `YYYY-MM-DD`, `YYYYMMDD`,
	 * `YYYY-Www-D`, `YYYYWwwD`, `YYYY-Www` and `YYYYWww` (Monday), no ordinal dates. Like the C parser it
	 * checks only the length (7, 8 or 10 bytes), so what follows a complete basic form in 10 bytes is
	 * ignored (`20271110xx` is 10.11.2027). A date that does not exist, or lies outside years 1 to 9999,
	 * is null.
	 */
	private static function isoDate(mixed $value): ?string
	{
		if (! is_string($value) || ! in_array(strlen($value), [7, 8, 10], true)) {
			return null;
		}
		$year = self::digits($value, 0, 4);
		if ($year === null) {
			return null;
		}
		$p = 4;
		$separator = ($value[$p] ?? '') === '-';
		if ($separator) {
			$p++;
		}
		if (($value[$p] ?? '') === 'W') {
			$week = self::digits($value, $p + 1, 2);
			if ($week === null) {
				return null;
			}
			$p += 3;
			$day = 1;
			if ($p < strlen($value)) {
				if ($separator) {
					if ($value[$p] !== '-') {
						return null;
					}
					$p++;
				}
				$day = self::digits($value, $p, 1);
				if ($day === null) {
					return null;
				}
			}

			return self::isoWeekDate($year, $week, $day);
		}
		$month = self::digits($value, $p, 2);
		if ($month === null) {
			return null;
		}
		$p += 2;
		if ($separator) {
			if (($value[$p] ?? '') !== '-') {
				return null;
			}
			$p++;
		}
		$day = self::digits($value, $p, 2);

		return $day !== null && checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
	}

	/** `$n` ASCII digits at byte `$at`, else null (C `parse_digits`). */
	private static function digits(string $value, int $at, int $n): ?int
	{
		$part = substr($value, $at, $n);

		return preg_match('/\A[0-9]{'.$n.'}\z/', $part) === 1 ? (int) $part : null;
	}

	/** C `iso_to_ymd`: week 1 to 52, or 53 in a year that has it; day 1 to 7; the result in years 1 to 9999. */
	private static function isoWeekDate(int $year, int $week, int $day): ?string
	{
		$weeks = (int) (new DateTimeImmutable('@0'))->setDate($year, 12, 28)->format('W');
		if ($week < 1 || $week > $weeks || $day < 1 || $day > 7) {
			return null;
		}
		$date = (new DateTimeImmutable('@0'))->setISODate($year, $week, $day);
		$y = (int) $date->format('Y');

		return $y >= 1 && $y <= 9999 ? $date->format('Y-m-d') : null;
	}

	/** Port of `_four_years_on`: the same day four years on, 28 February for a 29 February that does not exist. */
	private static function fourYearsOn(string $day): string
	{
		[$y, $m, $d] = array_map(intval(...), explode('-', $day));
		$y += 4;

		return sprintf('%04d-%02d-%02d', $y, $m, checkdate($m, $d, $y) ? $d : 28);
	}
}
