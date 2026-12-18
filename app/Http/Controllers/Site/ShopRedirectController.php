<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Support\Attribution;
use App\Support\ShopRedirects;
use App\Support\SiteUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Every request on an old 3d-software.ch host, 301 in one hop to the page
 * that replaced it on the canonical host ([[ShopRedirects]]). The query
 * string is dropped, the old shop's were sessions and sorting, **except an
 * ad's click** (`gclid`, `utm_*`, [[Attribution]]). Until 2026-12-18 that
 * went too, and the *3D Software* Ads account still points here
 * (`19-conversion-tracking.md`): every one of its clicks arrived on the new
 * site as a visit from nowhere.
 */
class ShopRedirectController
{
	public function __invoke(Request $request): RedirectResponse
	{
		$target = SiteUrl::canonical(ShopRedirects::resolve($request->path())['target']);

		return redirect()->away(SiteUrl::withQuery($target, Attribution::query($request)), 301);
	}
}
