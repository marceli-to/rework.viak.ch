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

		return $result->delivered
			? $back->with('swops_ok', "Über eLIS geliefert: {$result->detail}. McNeel schickt die Lizenz, unsere Hinweis-Mail ist unterwegs.")
			: $back->with('swops_error', 'Nicht geliefert. '.Format::reason((string) $result->reason, $result->detail));
	}
}
