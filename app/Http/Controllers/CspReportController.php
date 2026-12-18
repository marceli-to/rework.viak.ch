<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * `POST /csp-report`: what a browser says the Report-Only policy would have
 * blocked ([[SecurityHeaders]], [[21-security]]), one line per violation in
 * `storage/logs/csp.log`.
 *
 * **Anyone can post here**, with any content, so the body is treated as
 * hostile and almost all of it is thrown away. A line holds three things:
 * the directive, the blocked address reduced to scheme and host, and the
 * path of the page. Not the query strings (a signed link's signature, a
 * `gclid`, a search), not the referrer, not the script sample, not the user
 * agent. And every value is matched against what it may look like, so a
 * report cannot write a line break or a second line into the log.
 *
 * Both formats browsers send: `application/csp-report` for `report-uri`
 * (one report, keys with hyphens) and `application/reports+json` for the
 * Reporting API (a list, the report under `body`, keys in camel case).
 */
class CspReportController extends Controller
{
	/**
	 * A report repeats the whole policy, 1.7 KB of it, and Chrome sends
	 * several in one body. Sixteen KB is room for half a dozen; more than
	 * that is not a browser.
	 */
	public const MAX_BYTES = 16384;

	/** How many reports of one body are written; a browser's batch is a handful. */
	private const MAX_REPORTS = 10;

	private const TYPES = ['application/csp-report', 'application/reports+json'];

	public function __invoke(Request $request): Response
	{
		$type = strtolower(trim(explode(';', (string) $request->headers->get('Content-Type'))[0]));

		if (! in_array($type, self::TYPES, true)) {
			return response()->noContent(415);
		}

		// The declared length first, so a large body is not even copied; then the real one.
		if ((int) $request->headers->get('Content-Length') > self::MAX_BYTES || strlen($body = $request->getContent()) > self::MAX_BYTES) {
			return response()->noContent(413);
		}

		$decoded = json_decode($body, true, 8);

		foreach (array_slice($this->reports($decoded), 0, self::MAX_REPORTS) as $report) {
			Log::channel('csp')->info(sprintf(
				'%s blocked=%s on=%s',
				$this->directive($report['directive']),
				$this->origin($report['blocked']),
				$this->path($report['document']),
			));
		}

		// 204 whether or not anything in it was a report: a browser does
		// nothing with the answer, and a prober learns nothing from it.
		return response()->noContent();
	}

	/**
	 * The reports of a body, in one shape whichever format it came in.
	 *
	 * @return array<int, array{directive: mixed, blocked: mixed, document: mixed}>
	 */
	private function reports(mixed $decoded): array
	{
		if (! is_array($decoded)) {
			return [];
		}

		if (is_array($legacy = $decoded['csp-report'] ?? null)) {
			return [[
				// Older browsers send only `violated-directive`, some with its sources after the name.
				'directive' => $legacy['effective-directive'] ?? $legacy['violated-directive'] ?? null,
				'blocked' => $legacy['blocked-uri'] ?? null,
				'document' => $legacy['document-uri'] ?? null,
			]];
		}

		$reports = [];

		// The Reporting API sends a list; one report alone is read as a list of one.
		foreach (array_is_list($decoded) ? $decoded : [$decoded] as $entry) {
			if (! is_array($entry) || ($entry['type'] ?? null) !== 'csp-violation' || ! is_array($entry['body'] ?? null)) {
				continue;
			}

			$reports[] = [
				'directive' => $entry['body']['effectiveDirective'] ?? null,
				'blocked' => $entry['body']['blockedURL'] ?? null,
				'document' => $entry['body']['documentURL'] ?? $entry['url'] ?? null,
			];
		}

		return $reports;
	}

	/**
	 * `script-src-elem`: the name alone, lower case letters and hyphens.
	 * `\z` here and below, not `$`, which would let a line break at the end
	 * of a value through.
	 */
	private function directive(mixed $value): string
	{
		$name = is_string($value) ? strtok(trim($value), ' ') : false;

		return is_string($name) && preg_match('/\A[a-z-]{1,40}\z/', $name) === 1 ? $name : '?';
	}

	/**
	 * `https://www.example.com` for an address, the word for what has none
	 * (`inline`, `eval`, `data`), the scheme for a `data:` or `blob:` URL
	 * given in full.
	 */
	private function origin(mixed $value): string
	{
		if (! is_string($value) || $value === '') {
			return '?';
		}

		if (preg_match('/\A[a-z-]{1,30}\z/', $value) === 1) {
			return $value;
		}

		if (preg_match('#^([a-z][a-z0-9+.-]{0,20})://([a-z0-9.-]{1,253})(:\d{1,5})?(?:[/?\#]|\z)#i', $value, $m) === 1) {
			return strtolower($m[1].'://'.$m[2]).($m[3] ?? '');
		}

		if (preg_match('/^([a-z][a-z0-9+.-]{0,20}):/i', $value, $m) === 1) {
			return strtolower($m[1]);
		}

		return '?';
	}

	/**
	 * The page's path, without host, query string or fragment.
	 *
	 * **A segment that is a key is not written either**: the reset link's
	 * path is its token (`/password/reset/{token}`, `config/fortify.php`),
	 * and an invitation or an invoice is found by its uuid. Such a segment
	 * becomes `*`. A slug has hyphens between words and stays.
	 */
	private function path(mixed $value): string
	{
		$path = is_string($value) ? parse_url($value, PHP_URL_PATH) : null;

		if (! is_string($path) || $path === '') {
			return '?';
		}

		$segments = array_map(
			fn (string $segment) => preg_match('/\A(?:[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}|[A-Za-z0-9]{32,})\z/i', $segment) === 1 ? '*' : $segment,
			explode('/', $path),
		);

		return substr((string) preg_replace('#[^A-Za-z0-9/._~%*-]#', '_', implode('/', $segments)), 0, 120);
	}
}
