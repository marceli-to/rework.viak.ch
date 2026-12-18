<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Support\OldSiteRedirects;
use App\Support\SiteUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A URL of the old WordPress site, 301 in one hop to the page that replaced
 * it ([[OldSiteRedirects]]). **The query string is kept**, all of it, where
 * the old shop's keeps the click alone ([[ShopRedirectController]]): these
 * come from Google Ads, and its `gclid` and `utm_*` have to reach the page
 * for the click to be counted.
 */
class OldSiteRedirectController
{
	public function __invoke(Request $request): RedirectResponse
	{
		$target = SiteUrl::canonical(OldSiteRedirects::resolve($request->path())['target']);

		return redirect()->away(SiteUrl::withQuery($target, $request->getQueryString()), 301);
	}
}
