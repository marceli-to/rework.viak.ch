<?php

declare(strict_types=1);

namespace App\Swops\Dashboard;

use App\Models\Invoice;
use App\Swops\Support\AppTime;
use Carbon\CarbonInterface;

/**
 * How the dashboard writes dates, amounts, durations and labels: Swiss German, in app time. Also
 * the German names of the rules, the hand-on reasons (`contract.md`, "Hand-on reasons") and the
 * five steps. No Python counterpart.
 */
final class Format
{
	public const RULES = [0 => 'Tagesprüfung', 1 => 'Regel 1, Zahlung', 2 => 'Regel 2, Bestätigung', 3 => 'Regel 3, Lieferstatus', 4 => 'Regel 4, Rechnung', 6 => 'Regel 6, eLIS'];

	public const STEPS = ['paid' => 'Bezahlt', 'ordered' => 'Bestellt', 'confirmed' => 'Bestätigt', 'issued' => 'Lizenz', 'delivered' => 'Geliefert', 'approval' => 'Freigabe'];

	/** A reason code not listed here shows as the code alone. */
	public const REASONS = [
		'no_shop_number' => 'Die Referenz von ComLine enthält keine Bestellnummer',
		'order_not_found' => 'Die Nummer ist keine Bestellung im Shop',
		'order_not_managed' => 'Die Bestellung führt Software Ops nicht',
		'article_unknown' => 'Ein Artikel in der Mail steht nicht auf der Bestellung',
		'lines_ambiguous' => 'Ein Artikel passt zu mehr als einer Position',
		'quantity_mismatch' => 'Die Mengen weichen von der Bestellung ab',
		'not_machine_readable' => 'Die Mail lässt sich nicht vollständig lesen',
		'human_mail' => 'Eine Mail, die ein Mensch geschrieben hat',
		'deadline_paid' => 'Bezahlt, aber nach 1 Arbeitstag nicht bestellt',
		'deadline_ordered' => 'Keine Bestätigung von ComLine nach 2 Arbeitstagen',
		'deadline_confirmed' => 'Keine Lizenz nach 7 Tagen',
		'deadline_issued' => 'Lizenz verbucht, aber die Hinweis-Mail ging nicht hinaus',
		'no_comline_lines' => 'Die Bestellung hat keine ComLine-Positionen',
		'invoice_correction' => 'Korrektur oder Gutschrift von ComLine',
		'invoice_repeat' => 'Mehr Rechnungen als ComLine-Aufträge, vielleicht doppelt bestellt',
		'above_limit' => 'Betrag über der Grenze',
		'comline_order_conflict' => 'Die Position hat schon einen anderen ComLine-Auftrag',
		'renewal_mismatch' => 'Als Verlängerung bestellt, ComLine liefert eine neue Lizenz',
		'already_ordered' => 'Ein Teil der Positionen ist schon bestellt',
		'supplier_already_has_order' => 'ComLine hat für diese Bestellung schon bestätigt oder geliefert',
		'viak_already_ordered' => 'Unsere Bestell-Mail an ComLine gibt es schon',
		'not_ordered' => 'ComLine kennt eine Bestellung, die wir nicht bestellt haben',
		'frozen' => 'Die Bestellung ist angehalten',
		'other_supply_path' => 'Position mit anderem Bezugsweg',
		'no_delivery_address' => 'Die Bestellung hat keine Lieferadresse',
		'article_no_missing' => 'Für eine ComLine-Position fehlt die Artikelnummer',
		'no_template' => 'Für diesen Hersteller gibt es keine Vorlage für die Hinweis-Mail',
		'implausible_date' => 'Das Ablaufdatum der Lizenz ist nicht plausibel',
		'limit_mails' => 'Mehr Hinweis-Mails als erlaubt',
		'not_esd' => 'Der Lieferstatus ist keine elektronische Lieferung',
		'licence_not_recorded' => 'Eine Position wurde ohne Lizenzdaten geliefert',
		'sender_not_authenticated' => 'Absender nicht bestätigt (DKIM), möglicherweise gefälscht',
		'supplier_no_answer' => 'Keine Antwort von ComLine 2 Arbeitstage nach der Nachfrage',
		'ai_no_action' => 'Nach der Übergabe an Claude 2 Arbeitstage ohne Fortschritt',
		// rule 6, eLIS (`App\Swops\Elis`): what stops a delivery, then what asks for a person
		'elis_off' => 'Der eLIS-Weg ist ausgeschaltet',
		'elis_no_lines' => 'Die Bestellung hat keine eLIS-Positionen',
		'elis_partly_ticked' => 'Ein Teil der eLIS-Positionen ist schon «Versendet»: bitte in der eLIS-App fertig liefern',
		'elis_unmapped' => 'Für diesen Artikel ist kein eLIS-Produkt hinterlegt',
		'elis_stock_short' => 'Kein Lager',
		'elis_already_delivered' => 'In eLIS gibt es unter dieser Nummer schon eine Lieferung, wohl von Hand in der eLIS-App',
		'elis_mismatch' => 'Die Lieferung in eLIS passt nicht zur Bestellung',
		'elis_unreachable' => 'eLIS hat nicht geantwortet, es wurde nichts geliefert',
		'elis_refused' => 'eLIS hat die Lieferung abgelehnt, es wurde nichts geliefert',
		'elis_unconfirmed' => 'Unklar, ob eLIS geliefert hat: keine Antwort. Später nochmals drücken, Software Ops sieht zuerst in eLIS nach',
		'elis_busy' => 'Diese Bestellung wird gerade geliefert',
		'elis_needs_approval' => 'Die Lieferung braucht eine Freigabe',
		'elis_unpaid' => 'Die Bestellung ist nicht bezahlt',
		'elis_above_quantity' => 'Mehr Lizenzen, als Software Ops ohne Freigabe liefert',
		'elis_edu' => 'EDU- oder Lab-Lizenz: jemand prüft den Ausbildungsnachweis',
	];

	private const PATHS = [
		'comline' => ['ComLine', 'ComLine'],
		'elis' => ['eLIS (Lager)', 'eLIS'],
		'epic' => ['Epic', 'Epic'],
		'avangate' => ['Avangate', 'Avangate'],
		'direct' => ['direkt beim Hersteller', 'direkt'],
	];

	/** A reason in German with its detail, e.g. "Kein Lager: R90U (0)"; the code alone when it has no text. */
	public static function reason(string $code, string $detail = ''): string
	{
		$text = $code === 'elis_above_quantity'
			? 'Mehr als '.(int) config('swops.elis.max_quantity').' Lizenzen'
			: (self::REASONS[$code] ?? $code);

		return $detail === '' ? $text : "{$text}: {$detail}";
	}

	/** "Mo 07.12." */
	public static function day(CarbonInterface $t): string
	{
		return AppTime::of($t)->locale('de')->isoFormat('dd DD.MM.');
	}

	/** "Mo 07.12., 10:15" */
	public static function when(CarbonInterface $t): string
	{
		return self::day($t).', '.self::time($t);
	}

	/** "Mo 07.12. um 10:15" */
	public static function at(CarbonInterface $t): string
	{
		return self::day($t).' um '.self::time($t);
	}

	/** "10:15" */
	public static function time(CarbonInterface $t): string
	{
		return AppTime::of($t)->format('H:i');
	}

	/** "07.12.2026" */
	public static function date(CarbonInterface $t): string
	{
		return AppTime::of($t)->format('d.m.Y');
	}

	/** "1’738.00"; a dash without an amount. */
	public static function chf(?string $amount): string
	{
		return $amount === null ? '–' : number_format((float) $amount, 2, '.', '’');
	}

	/** "45 min", "2 h", "4 h 19 min", "2 Tage 15 h"; two days and more count in days. */
	public static function duration(int $minutes): string
	{
		$minutes = abs($minutes);
		if ($minutes < 60) {
			return "{$minutes} min";
		}
		$h = intdiv($minutes, 60);
		$m = $minutes % 60;
		if ($h < 48) {
			return $m ? "{$h} h {$m} min" : "{$h} h";
		}
		$d = intdiv($h, 24);
		$rh = $h % 24;

		return $rh ? "{$d} Tage {$rh} h" : "{$d} Tage";
	}

	/** Mon–Fri days after the day of `$since`, up to and including the day of `$now`; no holidays, as `Deadlines`. */
	public static function workdays(CarbonInterface $since, CarbonInterface $now): int
	{
		$day = AppTime::of($since)->startOfDay();
		$end = AppTime::of($now)->startOfDay();
		$n = 0;
		while ($day->lessThan($end)) {
			$day = $day->addDay();
			if ($day->dayOfWeekIso < 6) {
				$n++;
			}
		}

		return $n;
	}

	/** Calendar days from the date of `$from` to the date of `$to`. */
	public static function days(CarbonInterface $from, CarbonInterface $to): int
	{
		return (int) AppTime::of($from)->startOfDay()->diffInDays(AppTime::of($to)->startOfDay());
	}

	/** "eLIS (Lager)", short "eLIS"; "ohne Bezugsweg" for a line without one. */
	public static function path(?string $path, bool $short = false): string
	{
		return $path === null ? 'ohne Bezugsweg' : (self::PATHS[$path][$short ? 1 : 0] ?? $path);
	}

	/** How it is paid: "TWINT" or "Kreditkarte" online, else "QR-Rechnung"; "ohne Rechnung" with none. */
	public static function method(?Invoice $invoice): string
	{
		return match (true) {
			$invoice === null => 'ohne Rechnung',
			(bool) $invoice->card_payment => $invoice->paidOnlineWith(),
			default => 'QR-Rechnung',
		};
	}

	/** "1 Arbeitstag", "3 Arbeitstage" (nominative); dative "seit 3 Arbeitstagen" is written where used. */
	public static function workdayCount(int $n): string
	{
		return $n === 1 ? '1 Arbeitstag' : "{$n} Arbeitstage";
	}
}
