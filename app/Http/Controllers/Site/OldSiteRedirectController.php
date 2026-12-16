<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Support\OldSiteRedirects;
use App\Support\SiteUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A URL of the old WordPress site, 301 in one hop to the page that replaced
 * it ([[OldSiteRedirects]]). **The query string is kept**, unlike the old
 * shop's ([[ShopRedirectController]]): these come from Google Ads, and its
 * `gclid` and `utm_*` have to reach the page for the click to be counted.
 */
class OldSiteRedirectController
{
	public function __invoke(Request $request): RedirectResponse
	{
		$target = SiteUrl::canonical(OldSiteRedirects::resolve($request->path())['target']);
		$query = $request->getQueryString();

		if ($query !== null) {
			[$path, $fragment] = array_pad(explode('#', $target, 2), 2, null);
			$target = $path.(str_contains($path, '?') ? '&' : '?').$query.($fragment !== null ? '#'.$fragment : '');
		}

		return redirect()->away($target, 301);
	}
}
