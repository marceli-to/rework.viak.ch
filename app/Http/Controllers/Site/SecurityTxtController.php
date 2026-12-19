<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * `/.well-known/security.txt` (RFC 9116, [[21-security]]): where somebody who
 * found a weakness can write to.
 *
 * **A route, not a file**, as `robots.txt` is ([[RobotsController]]). The RFC
 * requires `Expires` and tells a reader to distrust the file once the date
 * has passed, so a static file is one that somebody has to remember. Here
 * the date is the end of the next quarter: between three and six months
 * ahead on any day, well under the year the RFC recommends as the most, and
 * the same for a whole quarter. And `public/.well-known/` exists on the
 * server as an untracked folder (certificate challenges), which a file in
 * git would collide with; `.htaccess` hands what is not a file there on to
 * Laravel.
 *
 * `Contact` is `site.security_contact`, `hallo@viak.ch`, where the site's
 * alarms go too (Christoph, 2026-12-19); not the Kontakt page's address.
 * `Canonical` is on
 * the canonical host, so a copy fetched from staging names the site's own
 * and not itself.
 */
class SecurityTxtController extends Controller
{
	public function __invoke(): Response
	{
		$expires = now()->utc()->addQuarterNoOverflow()->endOfQuarter()->format('Y-m-d\TH:i:s\Z');

		$body = implode("\n", [
			'Contact: mailto:'.config('site.security_contact'),
			'Expires: '.$expires,
			'Preferred-Languages: de, en',
			'Canonical: https://'.config('site.canonical_host').'/.well-known/security.txt',
		])."\n";

		return response($body)->header('Content-Type', 'text/plain; charset=UTF-8');
	}
}
