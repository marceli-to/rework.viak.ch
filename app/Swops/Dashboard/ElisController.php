<?php

declare(strict_types=1);

namespace App\Swops\Dashboard;

use App\Swops\Elis\Deliverer;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * «Über eLIS liefern» on an order's page: the dashboard's one write. The press is a person's
 * approval of the delivery Software Ops proposes, and makes the real delivery out of the eLIS
 * warehouse (`Elis\Deliverer`, which makes every check itself, so this only passes the press on).
 * It answers with a redirect to the order page and one sentence: what was delivered, or why
 * nothing was. Of an eLIS error only its code is shown, never its answer. No Python counterpart.
 */
final class ElisController
{
	public function store(Request $request, string $number, Deliverer $deliverer): RedirectResponse
	{
		$view = (new Board)->find($number) ?? abort(404);
		$result = $deliverer->deliver($view->number(), $request->user(), CarbonImmutable::now());
		$back = redirect()->route('swops.dashboard.order', $view->number());

		if (! $result->delivered) {
			return $back->with('swops_error', 'Nicht geliefert. '.Format::reason((string) $result->reason, $result->detail));
		}
		$d = $result->detail;

		// say what this press did, not only that the order is out (013178, 2026-12-18: delivered by hand a minute before)
		return match ($result->reason) {
			'elis_already_ticked' => $back->with('swops_ok', "War schon geliefert (von Hand abgehakt): {$d}. Nichts an eLIS geschickt, keine Hinweis-Mail."),
			'elis_already_ours' => $back->with('swops_ok', "War schon über eLIS geliefert: {$d}. Nichts Neues geschickt."),
			'elis_mail_now' => $back->with('swops_ok', "War schon über eLIS geliefert: {$d}. Unsere Hinweis-Mail ist jetzt unterwegs."),
			'elis_mail_failed' => $back->with('swops_error', "Über eLIS geliefert: {$d}. McNeel schickt die Lizenz, aber unsere Hinweis-Mail ging nicht hinaus: nochmals drücken, um sie zu senden."),
			default => $back->with('swops_ok', "Über eLIS geliefert: {$d}. McNeel schickt die Lizenz, unsere Hinweis-Mail ist unterwegs."),
		};
	}
}
