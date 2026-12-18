<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Attribution;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Notes where a visit came from, on the pages of the site ([[Attribution]]).
 *
 * In the `web` group, so the root and the old URLs are seen too: an ad may
 * point at `/` or at a WordPress path, and the redirect is then the request
 * that carries its referrer.
 *
 * **After the response, and only for a page or a redirect to one.** An image,
 * a PDF, `robots.txt` and the dashboard's JSON are `web` requests as well,
 * and none of them is a visitor arriving. The session is still open here:
 * `StartSession` saves it once this has returned.
 */
class RecordAttribution
{
	public function handle(Request $request, Closure $next): Response
	{
		$response = $next($request);

		if ($request->isMethod('GET') && $request->hasSession() && ! $request->ajax() && $this->isPage($response)) {
			Attribution::capture($request);
		}

		return $response;
	}

	private function isPage(Response $response): bool
	{
		return $response->isRedirection()
			|| str_starts_with((string) $response->headers->get('Content-Type'), 'text/html');
	}
}
