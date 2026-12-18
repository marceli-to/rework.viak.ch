<?php

declare(strict_types=1);

namespace App\Swops\Dashboard;

use App\Swops\Review\Entry;

/**
 * The German words for one of Software Ops' decisions (`Review\Entry`) in the order page's
 * overlay. A shadow entry, one that was only recorded, starts with "Hätte" and is compared with
 * the real step where there is one. No Python counterpart.
 */
final class EntryText
{
	/**
	 * Only recorded, not done. An entry with an action says so itself (`effective`); a bare one
	 * (a hand-on, a follow-up) by its mode, since `effective` is true only for person events there.
	 */
	public function shadow(Entry $e): bool
	{
		if (in_array($e->kind, ['done', 'skip'], true)) {
			return false;    // nothing was or would have been done
		}

		return $e->action !== null ? ! $e->effective : $e->mode === 'shadow';
	}

	public function text(Entry $e): string
	{
		$h = $this->shadow($e);
		$kind = $e->action['kind'] ?? null;
		if ($e->kind === 'done') {
			return 'Schon erledigt, nichts zu tun.';
		}
		if ($e->kind === 'skip') {
			return 'Nicht zuständig, übersprungen.';
		}

		return match (true) {
			$e->kind === 'propose' => 'Vorschlag: über eLIS liefern. Wartet auf die Freigabe.',
			$kind === 'elis_delivery' => 'Über eLIS geliefert.',
			$kind === 'elis_mail' => 'Hinweis-Mail an den Kunden gesendet.',
			$kind === 'supplier' => $h ? 'Hätte bei ComLine bestellt.' : 'Bestell-Mail an ComLine gesendet.',
			$kind === 'update' => match ($e->step) {
				'confirmed' => 'Bestätigung von ComLine verbucht.',
				'issued' => 'Lieferstatus von ComLine verbucht.',
				default => 'Meldung von ComLine verbucht.',
			},
			$kind === 'delivery' => $h ? 'Hätte die Hinweis-Mail an den Kunden gesendet.' : 'Hinweis-Mail an den Kunden gesendet.',
			$kind === 'shipped' => $h ? 'Hätte «Versendet» gesetzt.' : '«Versendet» gesetzt.',
			$kind === 'invoice_upload' => $h ? 'Hätte die Rechnung in RMA hochgeladen.' : 'Rechnung in RMA hochgeladen.',
			$kind === 'handover' || in_array($e->kind, ['hand_on', 'ai', 'follow_up'], true) => $this->handover($e, $h),
			$kind !== null => $h ? "Hätte die Aktion «{$kind}» ausgeführt." : "Aktion «{$kind}».",
			default => 'Verarbeitet.',
		};
	}

	/** The rule's name; `Posteingang` for a mail no rule took. */
	public function label(Entry $e): string
	{
		return match (true) {
			$e->rule !== null => Format::RULES[$e->rule] ?? "Regel {$e->rule}",
			$e->eventType === 'mail' => 'Posteingang',
			default => 'Software Ops',
		};
	}

	/** "Grund: <German> (<code>)", or "Grund: <code>" for a code without a German text. */
	public function reason(Entry $e): ?string
	{
		if ($e->reason === null) {
			return null;
		}
		$text = Format::REASONS[$e->reason] ?? null;

		return $text === null ? "Grund: {$e->reason}" : "Grund: {$text} ({$e->reason})";
	}

	/**
	 * How much earlier or later a shadow order or delivery mail is than the real one. With
	 * `$stepDone` the real step is done but has no time of its own (e.g. ComLine confirmed an order
	 * nobody recorded): then there is nothing to compare with.
	 */
	public function comparison(Entry $e, bool $stepDone = false): ?string
	{
		$kind = $e->action['kind'] ?? null;
		if (! $this->shadow($e) || ! in_array($kind, ['supplier', 'delivery', 'shipped'], true)) {
			return null;
		}
		$order = $kind === 'supplier';
		if ($e->realAt === null) {
			if ($stepDone) {
				return null;
			}

			return $order ? 'Das Team hat noch nicht bestellt.' : 'Die Hinweis-Mail ist noch nicht gesendet.';
		}
		$label = $order ? 'der Bestellung von Hand' : 'der Hinweis-Mail von Hand';
		$minutes = (int) round(($e->realAt->getTimestamp() - $e->moment->getTimestamp()) / 60);

		return match (true) {
			$minutes > 0 => Format::duration($minutes)." vor {$label}.",
			$minutes < 0 => Format::duration($minutes)." nach {$label}.",
			default => "Gleichzeitig mit {$label}.",
		};
	}

	private function handover(Entry $e, bool $shadow): string
	{
		$to = $e->route === 'ai' || $e->kind === 'ai' ? 'Claude' : 'eine Person';

		return $shadow ? "Hätte an {$to} übergeben." : "An {$to} übergeben.";
	}
}
