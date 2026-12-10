<?php

declare(strict_types=1);

use App\Swops\Dashboard\EntryText;
use App\Swops\Review\Entry;
use Carbon\CarbonImmutable;

// The German words for one of Software Ops' decisions in the dashboard's overlay.

$entry = fn (array $o = []) => new Entry(
	moment: $o['moment'] ?? CarbonImmutable::parse('2026-12-02 10:06', 'Europe/Zurich'),
	rule: array_key_exists('rule', $o) ? $o['rule'] : 1,
	kind: $o['kind'] ?? 'act',
	reason: $o['reason'] ?? null,
	route: $o['route'] ?? null,
	mode: $o['mode'] ?? 'shadow',
	eventType: $o['eventType'] ?? 'paid',
	eventId: 'pay:91001',
	orderNumber: '091001',
	itemUuid: 'u-mxo',
	step: array_key_exists('step', $o) ? $o['step'] : 'ordered',
	effective: $o['effective'] ?? false,
	action: array_key_exists('action', $o) ? $o['action'] : ['kind' => 'supplier', 'to' => null, 'subject' => null, 'body' => null, 'data' => []],
	realAt: $o['realAt'] ?? null,
	detail: null,
);

it('words a shadow order as would-have', function () use ($entry) {
	$t = new EntryText;

	expect($t->text($entry()))->toBe('Hätte bei ComLine bestellt.')
		->and($t->shadow($entry()))->toBeTrue()
		->and($t->text($entry(['effective' => true, 'mode' => 'live'])))->toBe('Bestell-Mail an ComLine gesendet.')
		->and($t->label($entry()))->toBe('Regel 1, Zahlung');
});

it('compares with the real order time', function () use ($entry) {
	$e = $entry(['realAt' => CarbonImmutable::parse('2026-12-02 14:25', 'Europe/Zurich')]);

	expect((new EntryText)->comparison($e))->toBe('4 h 19 min vor der Bestellung von Hand.');
});

it('says the team has not ordered yet', function () use ($entry) {
	expect((new EntryText)->comparison($entry()))->toBe('Das Team hat noch nicht bestellt.');
});

it('compares a would-be delivery mail with the real one', function () use ($entry) {
	$e = $entry(['step' => 'delivered', 'action' => ['kind' => 'delivery', 'to' => null, 'subject' => null, 'body' => null, 'data' => []],
		'realAt' => CarbonImmutable::parse('2026-12-02 09:06', 'Europe/Zurich')]);

	expect((new EntryText)->comparison($e))->toBe('1 h nach der Hinweis-Mail von Hand.');
});

it('names the reason in German with its code', function () use ($entry) {
	expect((new EntryText)->reason($entry(['reason' => 'deadline_ordered'])))
		->toBe('Grund: Keine Bestätigung von ComLine nach 2 Arbeitstagen (deadline_ordered)');
});

it('shows an unknown reason as its code', function () use ($entry) {
	expect((new EntryText)->reason($entry(['reason' => 'x_new'])))->toBe('Grund: x_new');
});

it('words a hand-over to Claude from a mail', function () use ($entry) {
	$e = $entry(['rule' => null, 'kind' => 'ai', 'route' => 'ai', 'reason' => 'human_mail', 'eventType' => 'mail', 'step' => null, 'action' => null]);
	$t = new EntryText;

	expect($t->text($e))->toBe('Hätte an Claude übergeben.')
		->and($t->label($e))->toBe('Posteingang')
		->and($t->shadow($e))->toBeTrue();
});

it('does not mark a live hand-over to a person as shadow', function () use ($entry) {
	$e = $entry(['kind' => 'hand_on', 'route' => 'person', 'mode' => 'live', 'action' => null]);

	expect((new EntryText)->text($e))->toBe('An eine Person übergeben.');
});

it('says when an entry needed nothing, and does not mark it as shadow', function () use ($entry) {
	$e = $entry(['kind' => 'done', 'action' => null]);

	expect((new EntryText)->text($e))->toBe('Schon erledigt, nichts zu tun.')
		->and((new EntryText)->shadow($e))->toBeFalse();
});

it('makes no comparison when the real step is done without a time', function () use ($entry) {
	expect((new EntryText)->comparison($entry(), stepDone: true))->toBeNull()
		->and((new EntryText)->comparison($entry(), stepDone: false))->toBe('Das Team hat noch nicht bestellt.');
});

it('words the other supply path follow-up as a hand-over of its own line', function () use ($entry) {
	$e = $entry(['kind' => 'follow_up', 'reason' => 'other_supply_path', 'route' => 'person', 'action' => null]);

	expect((new EntryText)->text($e))->toBe('Hätte an eine Person übergeben.')
		->and((new EntryText)->reason($e))->toBe('Grund: Position mit anderem Bezugsweg (other_supply_path)');
});
