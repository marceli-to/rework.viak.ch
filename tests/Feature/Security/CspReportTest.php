<?php

declare(strict_types=1);

use App\Http\Controllers\CspReportController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Psr\Log\LoggerInterface;

/**
 * `POST /csp-report` ([[CspReportController]], [[21-security]]): anyone can
 * post to it, so a line in `csp.log` holds the directive, the blocked host
 * and the page's path, and nothing else a body brought.
 */
function cspReport(string $type, array|string $body): TestResponse
{
	return test()->call('POST', '/csp-report', server: ['CONTENT_TYPE' => $type], content: is_string($body) ? $body : json_encode($body));
}

/** The lines the `csp` channel is to receive, in order, and no others. */
function expectCspLines(string ...$lines): void
{
	$log = Mockery::mock(LoggerInterface::class);

	foreach ($lines as $line) {
		$log->shouldReceive('info')->once()->ordered()->with($line);
	}

	Log::shouldReceive('channel')->with('csp')->times(count($lines))->andReturn($log);
}

it('logs a report-uri report as one reduced line and answers 204', function () {
	expectCspLines('script-src-elem blocked=https://evil.example on=/de/kontakt');

	cspReport('application/csp-report', ['csp-report' => [
		'document-uri' => 'https://visualisierungs-akademie.ch/de/kontakt?gclid=abc&signature=geheim#nachricht',
		'referrer' => 'https://www.google.com/search?q=geheim',
		'violated-directive' => 'script-src-elem',
		'effective-directive' => 'script-src-elem',
		'original-policy' => "default-src 'self'",
		'blocked-uri' => 'https://evil.example/tracker.js?user=ada@example.test',
		'script-sample' => 'alert(document.cookie)',
		'status-code' => 200,
	]])->assertNoContent();
});

it('logs each violation of a Reporting API body, and only those', function () {
	expectCspLines(
		'img-src blocked=https://www.google.de on=/de/angebote/kurse/rhino-grundkurs',
		'script-src-attr blocked=inline on=/de',
	);

	cspReport('application/reports+json', [
		[
			'type' => 'csp-violation',
			'age' => 12,
			'url' => 'https://visualisierungs-akademie.ch/de/angebote/kurse/rhino-grundkurs?utm_source=x',
			'user_agent' => 'Mozilla/5.0',
			'body' => [
				'documentURL' => 'https://visualisierungs-akademie.ch/de/angebote/kurse/rhino-grundkurs?utm_source=x',
				'effectiveDirective' => 'img-src',
				'blockedURL' => 'https://www.google.de/pagead/1p-user-list/123/?random=1',
				'disposition' => 'report',
				'sample' => '',
			],
		],
		// Another kind of report the same endpoint could be sent: not ours to log.
		['type' => 'deprecation', 'url' => 'https://visualisierungs-akademie.ch/de', 'body' => ['id' => 'x']],
		['type' => 'csp-violation', 'url' => 'https://visualisierungs-akademie.ch/de', 'body' => ['effectiveDirective' => 'script-src-attr', 'blockedURL' => 'inline']],
	])->assertNoContent();
});

/**
 * The reset link's path is its token (`/password/reset/{token}`), and an
 * invitation is found by its uuid: a log of paths would hold both.
 */
it('writes no key that is part of a path', function () {
	expectCspLines(
		'style-src-elem blocked=https://fonts.example on=/password/reset/*',
		'frame-src blocked=data on=/zugang/*',
	);

	cspReport('application/csp-report', ['csp-report' => [
		'document-uri' => 'https://visualisierungs-akademie.ch/password/reset/'.str_repeat('a1b2c3d4', 8).'?email=ada%40example.test',
		'effective-directive' => 'style-src-elem',
		'blocked-uri' => 'https://fonts.example',
	]])->assertNoContent();

	cspReport('application/csp-report', ['csp-report' => [
		'document-uri' => 'https://visualisierungs-akademie.ch/zugang/0190a3f2-7c1e-7b3a-9d2f-3b1c5e6f7a8b?signature=abc',
		// Older browsers: the directive with its sources, and no `effective-directive`.
		'violated-directive' => "frame-src 'self' https://www.youtube.com",
		'blocked-uri' => 'data:text/html;base64,PHNjcmlwdD4=',
	]])->assertNoContent();
});

it('lets no value write a line of its own into the log', function () {
	expectCspLines(
		'? blocked=? on=/de/__INFO__gef__lscht',
		'? blocked=? on=?',
	);

	cspReport('application/csp-report', ['csp-report' => [
		'document-uri' => "https://visualisierungs-akademie.ch/de/\n[INFO] gefälscht",
		'effective-directive' => "script-src\nlocal.ERROR: gefälscht",
		'blocked-uri' => ['https://evil.example'],
	]])->assertNoContent();

	// A line break at the very end, which `$` in a pattern lets through.
	cspReport('application/csp-report', ['csp-report' => [
		'document-uri' => 17,
		'effective-directive' => 'IMG-SRC',
		'blocked-uri' => "inline\n",
	]])->assertNoContent();
});

it('answers 204 and logs nothing for a body that is not a report', function (string $body) {
	expectCspLines();

	cspReport('application/csp-report', $body)->assertNoContent();
})->with(['', 'kein JSON', '"text"', '{"csp-report": "text"}', '[1, 2, 3]', '[{"type": "csp-violation", "body": "text"}]']);

it('refuses a body over the limit, declared or not', function () {
	expectCspLines();

	$body = json_encode(['csp-report' => ['effective-directive' => 'img-src', 'original-policy' => str_repeat('x', CspReportController::MAX_BYTES)]]);

	cspReport('application/csp-report', $body)->assertStatus(413);

	test()->call('POST', '/csp-report', server: ['CONTENT_TYPE' => 'application/csp-report', 'CONTENT_LENGTH' => (string) (CspReportController::MAX_BYTES + 1)], content: '{}')
		->assertStatus(413);
});

it('refuses what is neither of the two report formats', function (string $type) {
	expectCspLines();

	cspReport($type, ['csp-report' => ['effective-directive' => 'img-src']])->assertStatus(415);
})->with(['application/json', 'application/x-www-form-urlencoded', 'text/plain']);

/**
 * A browser posts a report by itself: no token, and no need for a session.
 * The tests skip the CSRF check everywhere, so this reads the route instead
 * of posting to it.
 */
it('runs outside the web group: no CSRF check and no session', function () {
	$route = Route::getRoutes()->getByName('csp-report');
	$middleware = app('router')->gatherRouteMiddleware($route);

	expect($middleware)->toBe(['Illuminate\Routing\Middleware\ThrottleRequests:30,1'])
		->not->toContain(ValidateCsrfToken::class, StartSession::class);

	cspReport('application/csp-report', '{}')->assertNoContent()->assertCookieMissing(config('session.cookie'));
});

it('takes thirty reports a minute from one address', function () {
	foreach (range(1, 30) as $ignored) {
		cspReport('application/csp-report', '{}')->assertNoContent();
	}

	cspReport('application/csp-report', '{}')->assertTooManyRequests();
});
