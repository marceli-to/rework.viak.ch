<?php

declare(strict_types=1);

namespace App\Swops\Engine;

use App\Swops\Domain\Articles;
use App\Swops\Domain\ComLineMail;
use App\Swops\Domain\Deadlines;
use App\Swops\Domain\LicenceEnd;
use App\Swops\Domain\MachineMail;
use App\Swops\Domain\MailItem;
use App\Swops\Domain\Routing;
use App\Swops\Domain\ShopNumber;
use App\Swops\Domain\ViakOrderMail;
use App\Swops\Elis\Elis;
use App\Swops\Models\SwopsAction;
use App\Swops\Models\SwopsAlert;
use App\Swops\Models\SwopsHistory;
use App\Swops\Models\SwopsMail;
use App\Swops\Orders\LineStatus;
use App\Swops\Orders\LineView;
use App\Swops\Orders\OrderView;
use App\Swops\Support\AppTime;
use App\Swops\Tools\Limits;
use App\Swops\Tools\RuleViolation;
use App\Swops\Tools\Session;
use App\Swops\Tools\ToolDispatcher;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use RuntimeException;

/**
 * The five ComLine rules as line-status transitions, the daily deadline check (rule 0) and the
 * person events. Port of `flow/engine.py` (`Engine.on_paid`, `on_mail`, `daily_check` and their
 * helpers, `delivered_as_renewal`, `line_licence_end`, `_reached`) and of `_person` in
 * `flow/replay.py`. A rule acts only when every check passes; otherwise it hands on with a reason
 * code and changes nothing. Every write goes through the `ToolDispatcher`, so the rules share each
 * limit with the AI. Each event is one `Session` (fresh counters, moment = event time). The engine
 * keeps no memory of its own: what Python held in the engine is in the database (`_other_handed` is
 * `swops_orders.other_handed_at`; `_alerted`, `_escalated` and `_no_action` are `swops_alerts` rows
 * of stage `alert`, `no_answer` and `no_action`), and the `recorded` reads are `swops_actions`
 * queries. The engine's and the tools' lookups in `swops_actions`, `swops_alerts` and the order
 * history that decide something stay inside the session's mode, so a shadow run never counts a
 * simulated action and the other way round. Two exceptions: `swops_orders.other_handed_at` (once
 * per order, no mode) and the own-mail detection in `SwopsMail`, which a shadow Message-ID never matches.
 * Repeated events are dropped by the inbox, not here. Deviation from the reference: an app
 * order outside the managed scope hands on `order_not_managed` (to a person) in rules 1 to 3, and is
 * uploaded without an order link by rule 4.
 */
final class Engine
{
	/** `IGNORED`: the label of a newsletter (rule 5). */
	public const IGNORED = 'Agent/Ignoriert';

	public const SUMMARY = "Position {title} von Bestellung {n} steht seit {since:%d.%m.%Y} auf '{status}'.";

	public const SUMMARY_NO_SINCE = "Position {title} von Bestellung {n} steht auf '{status}'.";

	public const NEXT_STEP = 'Bei ComLine bzw. im Shop nachfragen und den Status nachfuehren.';

	public const NO_ANSWER_STEP = 'Seit der Nachfrage bei ComLine vom {asked:%d.%m.%Y} keine Antwort und keine '
		.'Statusaenderung. Bei ComLine direkt nachfragen und den Status nachfuehren.';

	public const AI_NO_ACTION_STEP = 'Auf die Fristmeldung an die KI vom {alerted:%d.%m.%Y} folgte weder eine Nachfrage bei '
		.'ComLine noch eine Uebergabe. Bei ComLine bzw. im Shop nachfragen und den Status '
		.'nachfuehren.';

	/** R113: the history text names where a hand-on or follow-up went: "hand_on: <reason> (to person)". */
	public const TO = ['ai' => 'to AI', 'person' => 'to person'];

	/** Rule 3 recorded issued on an unpaid order. */
	public const WAITING_FOR_PAYMENT = 'waiting for payment';

	/** Rule 1 delivered issued lines, ordered nothing. */
	public const DELIVERED_ON_PAYMENT = 'delivered on payment';

	/** `QUERY_STATUSES`: the statuses `ask_supplier_status` asks about. */
	private const QUERY_STATUSES = ['ordered', 'confirmed'];

	/** `_RULE_OF`: the rule of a mail kind. */
	private const RULE_OF = ['confirmation' => 2, 'status' => 3, 'invoice' => 4, 'invoice_correction' => 4, 'newsletter' => 5];

	/** The senders whose mails rules 2 to 4 read, DKIM first (I3). */
	private const MACHINE_SENDERS = [ComLineMail::LOGISTICS, ComLineMail::INVOICES];

	/** The session of the event being processed. */
	private Session $session;

	/**
	 * @param  array<string, array{0: string, 1: int}>  $deadlines
	 * @param  array{0: string, 1: int}  $noAnswer
	 */
	public function __construct(
		private readonly ToolDispatcher $tools,
		private readonly bool $requireDkim = true,
		private readonly ?string $maxOrderChf = null,
		private readonly array $deadlines = Deadlines::DEFAULTS,
		private readonly array $noAnswer = Deadlines::NO_ANSWER,
	) {}

	public static function fromConfig(): self
	{
		$max = config('swops.max_order_chf');

		return new self(
			app(ToolDispatcher::class),
			(bool) config('swops.require_dkim', true),
			blank($max) ? null : (string) $max,
			(array) config('swops.deadlines', Deadlines::DEFAULTS),
			(array) config('swops.no_answer', Deadlines::NO_ANSWER),
		);
	}

	// --- shared ------------------------------------------------------------------

	/**
	 * `delivered_as_renewal` (R74): a line is a renewal when any mail item with its article key is marked renewal.
	 *
	 * @param  list<MailItem>  $mailItems
	 */
	public static function deliveredAsRenewal(LineView $line, array $mailItems): bool
	{
		$key = Articles::key($line->articleNo() ?? '');
		foreach ($mailItems as $item) {
			if ($item->renewal && Articles::key($item->makerArticle) === $key) {
				return true;
			}
		}

		return false;
	}

	/**
	 * `line_licence_end` (R77): the previous end is the end of the licence the line renews (`renews_end`).
	 *
	 * @param  list<MailItem>  $mailItems
	 * @return array{0: CarbonImmutable, 1: bool} the end date and whether it is estimated
	 */
	public static function lineLicenceEnd(LineView $line, array $mailItems, CarbonImmutable $issuedOn): array
	{
		$renews = $line->state()->renews_end;

		return LicenceEnd::endFor($issuedOn, self::deliveredAsRenewal($line, $mailItems),
			$renews === null ? null : CarbonImmutable::instance($renews));
	}

	/** `_reached`: the line's status is `$status` or later. */
	private static function reached(OrderView $order, LineView $line, string $status): bool
	{
		$rank = array_flip(LineStatus::STATUSES);

		return $rank[LineStatus::of($order, $line)] >= $rank[$status];
	}

	/** Starts the event's session (Python `_first_time` without the repeat check: the inbox drops repeats). */
	private function begin(CarbonImmutable $at, string $actor): Session
	{
		return $this->session = Session::start($at, $actor);
	}

	/** `_order`: a managed order by its five or six digits, from the session's identity map. */
	private function order(string|int $number): ?OrderView
	{
		return $this->session->orders->find($number);
	}

	/** The hand-on for an order the engine cannot work on: `order_not_managed` when the app has it, else `order_not_found`. */
	private function missing(string|int $number): string
	{
		return $this->session->orders->exists($number) ? 'order_not_managed' : 'order_not_found';
	}

	/**
	 * `_finish`: writes the outcome into the order's history. R113: a hand-on and a follow-up name
	 * their route, e.g. "hand_on: not_esd (to person)", "act: (follow-up invoice_repeat, to person)".
	 */
	private function finish(Outcome $o): Outcome
	{
		$order = $o->orderNumber === null ? null : $this->order($o->orderNumber);
		if ($order !== null) {
			$text = trim("{$o->kind}: ".($o->reason ?? ''));
			if ($o->kind === 'hand_on') {
				$text .= ' ('.self::TO[Routing::route($o->rule, $o->reason)].')';
			}
			if (self::given($o->followUp)) {
				$text .= " (follow-up {$o->followUp}, ".self::TO[Routing::route($o->rule, $o->followUp)].')';
			}
			$order->addHistory($this->session->moment, "rule:{$o->rule}", 'rule', $text, mode: $this->session->mode);
		}

		return $o;
	}

	/** `_hand_on` */
	private function handOn(Outcome $o, string $reason, string $detail = ''): Outcome
	{
		return $this->finish($o->with(kind: 'hand_on', reason: $reason, detail: $detail));
	}

	/** `_done` */
	private function done(Outcome $o): Outcome
	{
		return $this->finish($o->with(kind: 'done'));
	}

	/**
	 * `_act`: the steps in order; a refusal hands on with its code and says how far it got.
	 *
	 * @param  list<array{0: string, 1: array<string, mixed>}>  $steps
	 */
	private function act(Outcome $o, array $steps): Outcome
	{
		$done = 0;
		try {
			foreach ($steps as [$name, $args]) {
				$this->tools->dispatch($this->session, $name, $args);
				$done++;
			}
		} catch (RuleViolation $v) {
			return $this->handOn($o, $v->code, "{$v->reason} ({$done} of ".count($steps).' dispatches done)');
		}

		return $this->finish($o);
	}

	/**
	 * `_supplier_order_mail` (R81): the id of a stored ComLine confirmation or Lieferstatus for this
	 * shop order, among the mails that had arrived at the event's moment (the replay's `ctx.mails`).
	 */
	private function supplierOrderMail(OrderView $order): ?string
	{
		$id = SwopsMail::whereIn('kind', ['confirmation', 'status'])->where('shop_number', $order->numberInt())
			->where('sent_at', '<=', AppTime::of($this->session->moment))
			->orderBy('id')->value('gmail_id');

		return $id === null ? null : (string) $id;
	}

	/**
	 * `_viak_order_mail` (R85): the id of VIAK's own stored order mail to ComLine for this shop order,
	 * among the mails that had arrived at the event's moment.
	 */
	private function viakOrderMail(OrderView $order): ?string
	{
		$mails = SwopsMail::where('viak_sent', true)->where('to_comline', true)
			->where('sent_at', '<=', AppTime::of($this->session->moment))
			->where('subject', 'like', '%'.$order->numberInt().'%')    // cheap filter; the detector decides
			->orderBy('id')->get();
		foreach ($mails as $mail) {
			if (ViakOrderMail::matches($mail->toMailArray(), $order->numberInt(), $order->date())) {
				return (string) $mail->gmail_id;
			}
		}

		return null;
	}

	// --- rule 1: paid --------------------------------------------------------------

	/**
	 * `on_paid`. The app already says paid when this runs, so the engine sets only its own
	 * `paid_at`, when it is null (R80) and the order is not frozen.
	 */
	public function onPaid(string $number, string $eventId, CarbonImmutable $at): Outcome
	{
		$this->begin($at, 'rule:1');
		$out = new Outcome($eventId, 1, 'act', orderNumber: ShopNumber::pad(ShopNumber::normalize($number)));
		$order = $this->order($number);
		if ($order === null) {
			return $this->handOn($out, $this->missing($number));
		}
		$frozen = $order->frozen();
		if (! $frozen && $order->state()->paid_at === null) {    // R80: a later signal does not move the clock
			$order->state()->paid_at = AppTime::of($at);
			$order->state()->save();
		}
		$lines = $order->comlineLines();
		$out = $out->with(itemUuids: self::uuids($lines));
		if ($this->handsOtherLines($order, $frozen)) {
			$out = $out->with(followUp: 'other_supply_path');
		}
		if ($lines === []) {
			return $this->finish($out->with(kind: 'skip', reason: 'no_comline_lines'));
		}
		if ($frozen) {
			return $this->handOn($out, 'frozen');
		}
		$reached = self::uuids(array_filter($lines, fn (LineView $l) => self::reached($order, $l, 'ordered')));
		if (count($reached) === count($lines)) {
			return $this->deliverIssued($out, $order, $lines);
		}
		if ($reached !== []) {    // send_supplier_order would order these lines a second time
			return $this->handOn($out, 'already_ordered', implode(', ', $reached));
		}
		$known = $this->supplierOrderMail($order);
		if ($known !== null) {    // R81: ComLine already confirmed or shipped an order made outside
			return $this->handOn($out, 'supplier_already_has_order', $known);
		}
		$mine = $this->viakOrderMail($order);
		if ($mine !== null) {    // R85: VIAK already mailed ComLine an order for it, outside the system
			return $this->handOn($out, 'viak_already_ordered', $mine);
		}
		if ($order->deliveryEmail() === null) {
			return $this->handOn($out, 'no_delivery_address');
		}
		$missing = self::uuids(array_filter($lines, fn (LineView $l) => ! self::given($l->articleNo())));
		if ($missing !== []) {
			return $this->handOn($out, 'article_no_missing', implode(', ', $missing));
		}
		if ($this->maxOrderChf !== null) {
			$total = $order->order()->invoice?->grand_total;    // the invoice's total, none without an invoice
			if ($total === null || bccomp((string) $total, $this->maxOrderChf, 10) > 0) {
				return $this->handOn($out, 'above_limit', 'CHF '.($total ?? 'None')." > {$this->maxOrderChf}");
			}
		}

		return $this->act($out, [['send_supplier_order', ['order_number' => $order->number()]]]);
	}

	/**
	 * `_hands_other_lines` (spec 1): the lines of other supply paths (eLIS, Epic, Avangate, direct) go
	 * to a person, once per order, whatever rule 1 does with the ComLine lines. A line without a
	 * supply path (a free line) is none; a frozen order hands nothing on. While the eLIS path is on,
	 * eLIS lines are rule 6's (`App\Swops\Elis`) and are not handed on here.
	 */
	private function handsOtherLines(OrderView $order, bool $frozen): bool
	{
		if ($frozen || $order->state()->other_handed_at !== null) {
			return false;
		}
		if (array_filter($order->lines(), fn (LineView $l) => ! in_array($l->supplierPath(), Elis::ownPaths(), true)) === []) {
			return false;
		}
		$order->state()->other_handed_at = AppTime::of($this->session->moment);
		$order->state()->save();

		return true;
	}

	/**
	 * `_deliver_issued` (spec 1b b): every line is ordered; the payment delivers the lines issued while unpaid.
	 *
	 * @param  list<LineView>  $lines
	 */
	private function deliverIssued(Outcome $out, OrderView $order, array $lines): Outcome
	{
		$todo = array_values(array_filter($lines, fn (LineView $l) => $l->state()->issued_at !== null && $l->dispatchedAt() === null));
		if ($todo === []) {
			return $this->done($out);
		}
		$out = $out->with(itemUuids: self::uuids($todo), detail: self::DELIVERED_ON_PAYMENT);
		$problem = $this->undeliverable($order, $todo);
		if ($problem !== null) {
			return $this->handOn($out, ...$problem);
		}
		// R98: send_delivery_mail needs licence data (R79); a line issued without it stops all of them
		$missing = self::uuids(array_filter($todo, fn (LineView $l) => ! (self::given($l->state()->licence_id) || $l->state()->licence_end !== null)));
		if ($missing !== []) {
			return $this->handOn($out, 'licence_not_recorded', implode(', ', $missing));
		}
		$steps = [];
		foreach ($todo as $l) {
			$line = ['order_number' => $order->number(), 'item_uuid' => $l->uuid()];
			$steps[] = ['send_delivery_mail', $line];
			$steps[] = ['mark_line_shipped', $line];
		}

		return $this->act($out, $steps);
	}

	// --- rules 2-5: ComLine mails ----------------------------------------------------

	/** `on_mail` */
	public function onMail(SwopsMail $mail, CarbonImmutable $at): Outcome
	{
		$m = $mail->toMailArray();
		$mid = (string) $mail->gmail_id;
		$kind = ComLineMail::classify($m);
		$rule = self::RULE_OF[$kind] ?? null;
		if ($kind === 'machine_unknown') {    // R88: rule 2 for the logistics sender, rule 4 for invoices
			$rule = ComLineMail::sender($m) === ComLineMail::LOGISTICS ? 2 : 4;
		}
		$this->begin($at, "rule:{$rule}");
		$out = new Outcome($mid, $rule, 'act');
		// I3: a machine sender's mail is authenticated before any other check, so a forged mail in an
		// odd format goes to a person (sender_not_authenticated), never to the AI as not machine-readable
		if ($this->requireDkim && in_array(ComLineMail::sender($m), self::MACHINE_SENDERS, true) && ($m['dkim'] ?? null) !== 'pass') {
			return $this->handOn($out, 'sender_not_authenticated');
		}
		if ($kind === 'newsletter') {
			return $this->act($out, [['label_mail', ['message_id' => $mid, 'label' => self::IGNORED]]]);
		}
		if ($kind === 'invoice_correction') {
			return $this->handOn($out, 'invoice_correction');
		}
		if ($kind === 'machine_unknown') {
			return $this->handOn($out, 'not_machine_readable');
		}
		if ($out->rule === null) {
			return $out->with(kind: 'ai', reason: 'human_mail');
		}
		$parsed = ComLineMail::parse($m);    // only machine senders' kinds come here, authenticated above
		if ($parsed === null) {
			return $this->handOn($out, 'not_machine_readable');
		}
		if ($kind === 'invoice') {    // spec 1b a: by invoice number, the shop number is optional
			return $this->rule4($out, $parsed, $mid);
		}
		if ($parsed->shopNumber === null) {
			return $this->handOn($out, 'no_shop_number');
		}
		$out = $out->with(orderNumber: ShopNumber::pad($parsed->shopNumber));
		$order = $this->order($parsed->shopNumber);
		if ($order === null) {
			return $this->handOn($out, $this->missing($parsed->shopNumber));
		}
		if ($order->frozen()) {
			return $this->handOn($out, 'frozen');
		}
		$match = Articles::matchLines(array_map(
			fn (LineView $l) => ['uuid' => $l->uuid(), 'article' => $l->articleNo(), 'quantity' => $l->quantity()],
			$order->comlineLines(),
		), $parsed->items);
		if ($match->reason !== null) {
			return $this->handOn($out, $match->reason, $match->detail);
		}
		$items = array_values(array_filter($order->lines(), fn (LineView $l) => array_key_exists($l->uuid(), $match->lines)));
		$out = $out->with(itemUuids: self::uuids($items));
		foreach ($items as $l) {    // R86: another ComLine order for a line is not "already done"
			$known = $l->state()->supplier_order_no;
			if (self::given($known) && $known !== $parsed->comlineOrderNo) {
				return $this->handOn($out, 'comline_order_conflict', "{$l->uuid()}: line {$known}, mail {$parsed->comlineOrderNo}");
			}
		}
		if ($kind === 'confirmation') {
			return $this->rule2($out, $order, $items, $parsed, $mid);
		}

		return $this->rule3($out, $order, $items, $parsed, $mid, $at);
	}

	/**
	 * `_rule4` (spec 1b a): each ComLine invoice number is uploaded once, linked to the shop order when
	 * the reference names a known managed one, otherwise without an order (an unmanaged order counts
	 * as unknown); the same number again is done. After the upload a person gets a frozen order, then
	 * R86's `invoice_repeat`: more uploads than distinct ComLine order numbers on the order's lines
	 * (at least 1).
	 */
	private function rule4(Outcome $out, MachineMail $parsed, string $mid): Outcome
	{
		$order = $parsed->shopNumber !== null ? $this->order($parsed->shopNumber) : null;
		$out = $out->with(orderNumber: $order?->number());
		$upload = $this->tools->dispatch($this->session, 'upload_supplier_invoice',
			['message_id' => $mid, 'invoice_no' => $parsed->invoiceNo, 'order_number' => $out->orderNumber]);
		if ($upload['status'] === 'done') {
			return $this->done($out->with(detail: "invoice {$parsed->invoiceNo} already uploaded"));
		}
		if ($order === null) {
			return $this->finish($out);
		}
		if ($order->frozen()) {
			return $this->finish($out->with(followUp: 'frozen'));
		}
		$uploaded = SwopsAction::where('kind', 'invoice_upload')->where('licence_order_id', $order->order()->id)
			->where('mode', $this->session->mode)->count();
		$numbers = array_filter(array_map(fn (LineView $l) => $l->state()->supplier_order_no, $order->comlineLines()), self::given(...));
		$allowed = max(1, count(array_unique($numbers)));
		if ($uploaded > $allowed) {
			return $this->finish($out->with(followUp: 'invoice_repeat', detail: "{$uploaded} uploaded, {$allowed} ComLine order(s)"));
		}

		return $this->finish($out);
	}

	/**
	 * `_rule2`: a confirmation records the ComLine order on the lines still `ordered`.
	 *
	 * @param  list<LineView>  $items
	 */
	private function rule2(Outcome $out, OrderView $order, array $items, MachineMail $parsed, string $mid): Outcome
	{
		if (self::all($items, fn (LineView $l) => self::reached($order, $l, 'confirmed'))) {
			return $this->done($out);
		}
		if (! self::all($items, fn (LineView $l) => self::reached($order, $l, 'ordered'))) {
			return $this->handOn($out, 'not_ordered');
		}
		$todo = array_values(array_filter($items, fn (LineView $l) => LineStatus::of($order, $l) === 'ordered'));
		$steps = array_map(fn (LineView $l) => ['record_supplier_update', [
			'order_number' => $order->number(), 'outcome' => 'received', 'source_message_id' => $mid,
			'item_uuid' => $l->uuid(), 'supplier_order_no' => $parsed->comlineOrderNo]], $todo);

		return $this->act($out->with(itemUuids: self::uuids($todo)), $steps);
	}

	/**
	 * `_rule3`: an ESD Lieferstatus records the licence as issued and, on a paid order, delivers it.
	 *
	 * @param  list<LineView>  $items
	 */
	private function rule3(Outcome $out, OrderView $order, array $items, MachineMail $parsed, string $mid, CarbonImmutable $at): Outcome
	{
		if ($parsed->shipping !== ComLineMail::ESD) {
			return $this->handOn($out, 'not_esd', $parsed->shipping ?? '');
		}
		if (self::all($items, fn (LineView $l) => self::reached($order, $l, 'issued'))) {
			return $this->done($out);
		}
		if (! self::all($items, fn (LineView $l) => self::reached($order, $l, 'ordered'))) {
			return $this->handOn($out, 'not_ordered');
		}
		$todo = array_values(array_filter($items, fn (LineView $l) => in_array(LineStatus::of($order, $l), ['ordered', 'confirmed'], true)));
		foreach ($items as $l) {    // R87: a line the shop knows as a renewal must be delivered as one
			if ($l->state()->renews_end !== null && ! self::deliveredAsRenewal($l, $parsed->items)) {
				return $this->handOn($out, 'renewal_mismatch', $l->uuid());
			}
		}
		$today = $at->startOfDay();
		$ends = [];
		foreach ($todo as $l) {
			$ends[$l->uuid()] = self::lineLicenceEnd($l, $parsed->items, $today);
		}
		$paid = $order->payment() === 'paid';
		// spec 1b b: unpaid, the licence is recorded and its delivery waits for rule 1 at the payment
		$problem = $paid ? $this->undeliverable($order, $todo) : null;
		$problem ??= self::implausible($todo, $ends, $today);
		if ($problem !== null) {
			return $this->handOn($out, ...$problem);
		}
		$steps = [];
		foreach ($todo as $l) {
			[$end, $estimated] = $ends[$l->uuid()];
			$line = ['order_number' => $order->number(), 'item_uuid' => $l->uuid()];
			$issued = [...$line, 'outcome' => 'issued', 'source_message_id' => $mid, 'licence_end' => $end->toDateString(),
				'licence_end_estimated' => $estimated];
			if (! self::given($l->state()->supplier_order_no)) {    // R86: the Lieferstatus names the ComLine order
				$issued['supplier_order_no'] = $parsed->comlineOrderNo;
			}
			$steps[] = ['record_supplier_update', $issued];
			if ($paid) {
				$steps[] = ['send_delivery_mail', $line];
				$steps[] = ['mark_line_shipped', $line];
			}
		}
		$out = $out->with(itemUuids: self::uuids($todo), detail: $paid ? '' : self::WAITING_FOR_PAYMENT);

		return $this->act($out, $steps);
	}

	/**
	 * `_undeliverable`: the refusals of the delivery steps (rules 1 and 3) the engine can see, checked
	 * before the first dispatch.
	 *
	 * @param  list<LineView>  $lines
	 * @return array{0: string, 1: string}|null
	 */
	private function undeliverable(OrderView $order, array $lines): ?array
	{
		if (count($lines) > Limits::MAX_MAILS) {
			return ['limit_mails', count($lines).' delivery mails, at most '.Limits::MAX_MAILS.' per session'];
		}
		if ($order->deliveryEmail() === null) {
			return ['no_delivery_address', ''];
		}
		foreach ($lines as $l) {
			try {
				ToolDispatcher::deliveryTemplate($l);
			} catch (RuleViolation $v) {
				return [$v->code, $l->uuid()];
			}
		}

		return null;
	}

	/**
	 * `_implausible`: rule 3's computed end dates, checked before the first dispatch (paid or not).
	 *
	 * @param  list<LineView>  $todo
	 * @param  array<string, array{0: CarbonImmutable, 1: bool}>  $ends
	 * @return array{0: string, 1: string}|null
	 */
	private static function implausible(array $todo, array $ends, CarbonImmutable $today): ?array
	{
		$day = $today->toDateString();
		$limit = LicenceEnd::addMonths($today, 48)->toDateString();
		foreach ($todo as $l) {
			$end = $ends[$l->uuid()][0]->toDateString();
			if (! ($day < $end && $end <= $limit)) {
				return ['implausible_date', "{$l->uuid()}: {$end}"];
			}
		}

		return null;
	}

	// --- rule 0: daily deadline check -------------------------------------------------

	/**
	 * `daily_check`. Two stages (spec 1b c). First: a line past its status deadline is handed on once
	 * per status, by `route(0, reason)`: a person gets `refer_to_person` now, the AI gets the alert
	 * (`deadline_ordered`, `deadline_confirmed`) and decides whether to ask ComLine. Second (R101): a
	 * line still in the status a recorded `ask_supplier_status` asked about, `NO_ANSWER` after that
	 * query, goes to a person as `supplier_no_answer`, once. Safety net (R113): a line still in the
	 * status of an AI alert with neither a query nor a hand-over to a person (`refer_to_person`, or a
	 * rule hand-on to a person, R119) after the alert, `NO_ANSWER` after it, goes to a person as
	 * `ai_no_action`, once. The issued deadline runs only on paid orders (spec 1b b). Frozen orders
	 * are skipped: `managedOpen()` leaves them out, as it leaves out orders whose ComLine lines are
	 * all delivered (no deadline, query or alert applies to a delivered line).
	 *
	 * @return list<Outcome>
	 */
	public function dailyCheck(CarbonImmutable $now): array
	{
		$this->begin($now, 'rule:0');
		$eventId = 'daily:'.$now->toIso8601String();
		$orders = $this->session->orders->managedOpen();
		$outcomes = [...$this->noAnswer($orders, $now, $eventId), ...$this->aiNoAction($orders, $now, $eventId)];
		foreach ($orders as $order) {
			foreach ($order->comlineLines() as $line) {
				$status = LineStatus::of($order, $line);
				$spec = $this->deadlines[$status] ?? null;
				if ($status === 'issued' && $order->payment() !== 'paid') {
					$spec = null;    // unpaid: the delivery waits for the payment, RMA's dunning follows up
				}
				$since = LineStatus::since($order, $line);
				if ($spec === null || $since === null || $this->alertedAt($line, $status, 'alert') !== null
					|| ! Deadlines::passed($since, $now, $spec)) {
					continue;
				}
				$this->remember($line, $status, 'alert', $now);
				$reason = "deadline_{$status}";
				if (Routing::route(0, $reason) === 'person') {
					$this->refer($order, $line, $reason, $since, $now, self::NEXT_STEP);
				}
				$outcomes[] = $this->finish(new Outcome($eventId, 0, 'hand_on', $reason, $order->number(), [$line->uuid()],
					'since '.self::local($since, $now)->toIso8601String()));
			}
		}

		return $outcomes;
	}

	/**
	 * `_queries` (R101): the time of the latest recorded status query per line and status, keyed
	 * `<item id>|<status>` (the item id names the order too). The time is the entry's `at`, the
	 * moment of the query's session, as in the reference.
	 *
	 * @return array<string, CarbonImmutable>
	 */
	private function queries(): array
	{
		$latest = [];
		foreach (SwopsAction::where('kind', 'supplier_query')->where('mode', $this->session->mode)->orderBy('id')->get() as $e) {
			if (! self::given($e->data['at'] ?? null)) {
				continue;
			}
			$key = "{$e->licence_order_item_id}|".($e->data['status'] ?? '');
			$at = CarbonImmutable::parse((string) $e->data['at']);
			if (! isset($latest[$key]) || $at->greaterThan($latest[$key])) {
				$latest[$key] = $at;
			}
		}

		return $latest;
	}

	/**
	 * `_no_answer`: the second stage (R101), `supplier_no_answer` for a line still in the status
	 * ComLine was asked about, `NO_ANSWER` after the query; once per line and status.
	 *
	 * @param  list<OrderView>  $orders
	 * @return list<Outcome>
	 */
	private function noAnswer(array $orders, CarbonImmutable $now, string $eventId): array
	{
		$queries = $this->queries();
		$outcomes = [];
		foreach ($orders as $order) {
			foreach ($order->comlineLines() as $line) {
				$status = LineStatus::of($order, $line);
				$asked = $queries["{$line->item()->id}|{$status}"] ?? null;
				if (! in_array($status, self::QUERY_STATUSES, true) || $asked === null
					|| $this->alertedAt($line, $status, 'no_answer') !== null || ! Deadlines::passed($asked, $now, $this->noAnswer)) {
					continue;
				}
				$this->remember($line, $status, 'no_answer', $now);
				$since = LineStatus::since($order, $line);
				$this->refer($order, $line, 'supplier_no_answer', $since, $now,
					self::format(self::NO_ANSWER_STEP, ['asked' => self::local($asked, $now)]));
				$detail = 'query '.$asked->toIso8601String();
				$outcomes[] = $this->finish(new Outcome($eventId, 0, 'hand_on', 'supplier_no_answer', $order->number(), [$line->uuid()],
					$since === null ? $detail : 'since '.self::local($since, $now)->toIso8601String().", {$detail}"));
			}
		}

		return $outcomes;
	}

	/**
	 * `_ai_no_action`: the safety net (R113), `ai_no_action` for a line still in the status of an
	 * AI-routed alert, when no status query for that line and status and no hand-over to a person (a
	 * `refer_to_person` or a rule hand-on to a person in the order's history, at or after the alert)
	 * followed, `NO_ANSWER` after the alert; once per line and status. Every waiting line reaches someone.
	 *
	 * @param  list<OrderView>  $orders
	 * @return list<Outcome>
	 */
	private function aiNoAction(array $orders, CarbonImmutable $now, string $eventId): array
	{
		$queries = $this->queries();
		$outcomes = [];
		foreach ($orders as $order) {
			foreach ($order->comlineLines() as $line) {
				$status = LineStatus::of($order, $line);
				$alerted = $this->alertedAt($line, $status, 'alert');
				if ($alerted === null || $this->alertedAt($line, $status, 'no_action') !== null
					|| Routing::route(0, "deadline_{$status}") !== 'ai') {
					continue;
				}
				if (isset($queries["{$line->item()->id}|{$status}"]) || $this->handedOver($order, $alerted)
					|| ! Deadlines::passed($alerted, $now, $this->noAnswer)) {
					continue;
				}
				$this->remember($line, $status, 'no_action', $now);
				$since = LineStatus::since($order, $line);
				$this->refer($order, $line, 'ai_no_action', $since, $now,
					self::format(self::AI_NO_ACTION_STEP, ['alerted' => self::local($alerted, $now)]));
				$detail = 'alert '.self::local($alerted, $now)->toIso8601String();
				$outcomes[] = $this->finish(new Outcome($eventId, 0, 'hand_on', 'ai_no_action', $order->number(), [$line->uuid()],
					$since === null ? $detail : 'since '.self::local($since, $now)->toIso8601String().", {$detail}"));
			}
		}

		return $outcomes;
	}

	/**
	 * `_handed_over`: a person has the order since `$after` (at or after it: the AI's session for an
	 * alert runs at the alert's time or later): a `refer_to_person` history row, or (R119) a rule's
	 * hand-on to a person, "hand_on: … (to person)", from any rule including the daily check, in the
	 * session's mode. One matter, one person case.
	 */
	private function handedOver(OrderView $order, CarbonImmutable $after): bool
	{
		$mark = '('.self::TO['person'].')';

		return $order->history()->contains(fn (SwopsHistory $e) => $e->mode === $this->session->mode
			&& CarbonImmutable::instance($e->occurred_at)->greaterThanOrEqualTo($after)
			&& ($e->kind === 'refer_to_person' || ($e->kind === 'rule' && str_starts_with($e->text, 'hand_on') && str_contains($e->text, $mark))));
	}

	/** `_refer`: the line to a person, with the summary of its status and the next step. */
	private function refer(OrderView $order, LineView $line, string $reason, ?CarbonImmutable $since, CarbonImmutable $now, string $nextStep): void
	{
		$status = LineStatus::of($order, $line);
		$summary = $since === null
			? self::format(self::SUMMARY_NO_SINCE, ['title' => $line->title(), 'n' => $order->number(), 'status' => $status])
			: self::format(self::SUMMARY, ['title' => $line->title(), 'n' => $order->number(), 'since' => self::local($since, $now), 'status' => $status]);
		$this->tools->dispatch($this->session, 'refer_to_person', [
			'reason' => $reason, 'order_number' => $order->number(), 'summary' => $summary, 'suggested_next_step' => $nextStep]);
	}

	/** The time of the alert of `$stage` already given for the line in `$status`, in the session's mode (Python's `_alerted`, `_escalated`, `_no_action`). */
	private function alertedAt(LineView $line, string $status, string $stage): ?CarbonImmutable
	{
		$alert = SwopsAlert::where('licence_order_item_id', $line->item()->id)->where('status', $status)->where('stage', $stage)
			->where('mode', $this->session->mode)->first();

		return $alert === null ? null : CarbonImmutable::instance($alert->at);
	}

	/** Records that the alert of `$stage` was given at `$now` for the line in `$status`, in the session's mode. */
	private function remember(LineView $line, string $status, string $stage, CarbonImmutable $now): void
	{
		SwopsAlert::create(['licence_order_item_id' => $line->item()->id, 'status' => $status, 'stage' => $stage,
			'at' => AppTime::of($now), 'mode' => $this->session->mode]);
	}

	// --- person events (flow/replay.py `_person`) ------------------------------------

	/**
	 * `_person`: VIAK ordered or delivered by hand; the ComLine lines still without that step get it.
	 * With `$itemUuid` only that line (the live "Versendet" tick), without it every ComLine line (the
	 * replay). A person's delivery is Software Ops' shipped mark (`swops_lines.delivered_at`, and
	 * `issued_at` when null); no app table is written. Live, the app's tick is the event itself, so
	 * the line's own `dispatched_at` does not count as a delivery before it. `person_undelivered` (the
	 * tick taken off again; no Python counterpart) clears that mark, and `issued_at` too when the tick
	 * had set it, so the line is open again and its deadlines run.
	 */
	public function onPerson(string $type, string $number, ?string $itemUuid, string $eventId, CarbonImmutable $at): Outcome
	{
		$this->begin($at, 'person');
		$order = $this->order($number) ?? throw new RuntimeException("person event for an order Software Ops does not manage: {$number}");
		$lines = $order->comlineLines();
		if ($itemUuid !== null) {
			$lines = array_values(array_filter($lines, fn (LineView $l) => $l->uuid() === $itemUuid));
		}
		$moment = AppTime::of($at);
		if ($type === 'person_ordered') {
			$todo = array_values(array_filter($lines, fn (LineView $l) => $l->state()->supplier_ordered_at === null));
			foreach ($todo as $l) {
				$l->state()->supplier_ordered_at = $moment;
				$l->state()->save();
			}
		} elseif ($type === 'person_delivered') {
			$todo = array_values(array_filter($lines, fn (LineView $l) => $itemUuid !== null
				? $l->state()->delivered_at === null
				: $l->dispatchedAt() === null));
			foreach ($todo as $l) {
				$l->state()->delivered_at = $moment;
				if ($l->state()->issued_at === null) {
					$l->state()->issued_at = $moment;
				}
				$l->state()->save();
			}
		} elseif ($type === 'person_undelivered') {    // the tick taken off again: the line is open again
			$todo = array_values(array_filter($lines, fn (LineView $l) => $l->state()->delivered_at !== null));
			foreach ($todo as $l) {
				if ($l->state()->issued_at?->equalTo($l->state()->delivered_at)) {    // set by the tick above, not by ComLine
					$l->state()->issued_at = null;
				}
				$l->state()->delivered_at = null;
				$l->state()->save();
			}
		} else {
			throw new InvalidArgumentException("unknown person event: {$type}");
		}
		$out = new Outcome($eventId, null, $todo !== [] ? 'act' : 'done', null, $order->number(), self::uuids($todo !== [] ? $todo : $lines));
		$order->addHistory($at, 'person', $type, "{$out->kind}: ".count($todo).' of '.count($lines).' lines');

		return $out;
	}

	// --- values ----------------------------------------------------------------------

	/**
	 * @param  array<int, LineView>  $lines
	 * @return list<string>
	 */
	private static function uuids(array $lines): array
	{
		return array_values(array_map(fn (LineView $l) => $l->uuid(), $lines));
	}

	/** Python's `all()`: true for an empty list. */
	private static function all(array $lines, callable $test): bool
	{
		foreach ($lines as $line) {
			if (! $test($line)) {
				return false;
			}
		}

		return true;
	}

	/** `_local`: `$t` in the timezone of `$now`, so weekdays and dates are read where the check runs. */
	private static function local(CarbonImmutable $t, CarbonImmutable $now): CarbonImmutable
	{
		return $t->setTimezone($now->getTimezone());
	}

	/**
	 * Python's `str.format` for the German texts: each token `{name}` or `{name:<strftime>}` is
	 * replaced whole, a date with its format (only `%d`, `%m` and `%Y` occur). The caller passes
	 * dates already in the timezone of `now`.
	 *
	 * @param  array<string, string|CarbonImmutable>  $values
	 */
	private static function format(string $template, array $values): string
	{
		return (string) preg_replace_callback('/\{(\w+)(?::([^}]*))?\}/', function (array $m) use ($values): string {
			$value = $values[$m[1]] ?? throw new InvalidArgumentException("no value for {{$m[1]}}");
			$spec = $m[2] ?? '';

			return $spec === '' ? (string) $value : $value->format(strtr($spec, ['%d' => 'd', '%m' => 'm', '%Y' => 'Y']));
		}, $template);
	}

	/** Python truthiness for an optional string: null and '' are not given. */
	private static function given(mixed $value): bool
	{
		return $value !== null && $value !== '';
	}
}
