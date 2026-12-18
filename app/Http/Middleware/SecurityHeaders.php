<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The security headers of every response Laravel sends ([[21-security]];
 * the values and the reasons for each are in `config/security.php`).
 *
 * **Global, and the outermost middleware** (`bootstrap/app.php`), not in the
 * `web` and `api` groups. Twelve routes are in neither group (`route:list`,
 * 2026-12-18): `/mcp`, the OAuth discovery under `/.well-known`,
 * `/oauth/register`, `/oauth/token`, `/up` and the local disk's
 * `/storage/{path}`. A group would have missed the MCP endpoint, which
 * answers with customer data. Outermost, a 404 for a path no route knows
 * carries the headers too, and so does the 503 of `php artisan down`, which
 * an inner global middleware throws. (Not a page rendered ahead with
 * `down --render`: `storage/framework/maintenance.php` answers that before
 * Laravel starts.)
 *
 * **A header the response already has is left alone**: whoever set it
 * knows better than a default does. One does today: laravel/mcp puts
 * `X-Frame-Options: DENY` on the OAuth consent screen
 * (`AddAuthorizationFramingHeaders`, a global middleware of its own, inside
 * this one), and that stays stricter than our `SAMEORIGIN`.
 *
 * Only `headers->set()`, which every Symfony response has, so a download
 * (`BinaryFileResponse`) or a stream passes through untouched in its body.
 *
 * The CSP goes on **pages only** (`text/html`). A JSON answer, a PDF and an
 * image load nothing, and the policy is 1.7 KB that `/img/…` would
 * otherwise carry on every picture. It is only ever sent as
 * `Content-Security-Policy-Report-Only`: this class has no way to send the
 * enforcing header. The one enforcing CSP the application sends is not
 * ours and blocks no resource: `frame-ancestors 'none'` on the consent
 * screen, from the same laravel/mcp middleware.
 */
class SecurityHeaders
{
	public function handle(Request $request, Closure $next): Response
	{
		$response = $next($request);

		$headers = config('security.headers');

		// Asked after `$next`, so a trusted proxy's word on https counts if one is ever configured.
		if ($request->isSecure()) {
			$headers['Strict-Transport-Security'] = config('security.hsts');
		}

		if (config('security.csp.report_only') && $this->isPage($response)) {
			$headers['Content-Security-Policy-Report-Only'] = self::policy();
			$headers['Reporting-Endpoints'] = 'csp="'.config('security.csp.report_uri').'"';
		}

		foreach ($headers as $name => $value) {
			if (! $response->headers->has($name)) {
				$response->headers->set($name, $value);
			}
		}

		return $response;
	}

	/**
	 * The policy as one header value: the directives of `config/security.php`,
	 * then where to report. `report-uri` is what Firefox and Safari follow,
	 * `report-to` with `Reporting-Endpoints` what Chrome prefers.
	 */
	public static function policy(): string
	{
		$directives = [];

		foreach (config('security.csp.directives') as $name => $sources) {
			$directives[] = $name.' '.implode(' ', $sources);
		}

		$directives[] = 'report-uri '.config('security.csp.report_uri');
		$directives[] = 'report-to csp';

		return implode('; ', $directives);
	}

	/**
	 * A route's answer and an error page arrive here prepared, with their
	 * type (seen 2026-12-18: a 404 comes back as `text/html; charset=utf-8`).
	 * **No type counts as a page too**: a response an inner middleware made
	 * by hand and nobody prepared has none yet, and Symfony makes it
	 * `text/html` on sending. None was met in a test; it is the cautious
	 * reading of a response that does not say what it is.
	 */
	private function isPage(Response $response): bool
	{
		$type = $response->headers->get('Content-Type');

		return $type === null || str_starts_with(strtolower($type), 'text/html');
	}
}
