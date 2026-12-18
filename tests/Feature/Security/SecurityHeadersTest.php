<?php

declare(strict_types=1);

use App\Http\Middleware\SecurityHeaders;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

/**
 * The security headers ([[SecurityHeaders]], [[21-security]]): on every
 * response Laravel sends, whichever middleware group its route is in or
 * none, and the CSP as Report-Only on pages.
 *
 * A spot check of the live site on 2026-12-18 found none of them on any
 * response.
 */
beforeEach(function () {
	// Whatever a laptop's `.env` says: `.env.example` suggests turning it off for `npm run dev`.
	config(['security.csp.report_only' => true]);
});

function assertSecurityHeaders($response)
{
	return $response
		->assertHeader('X-Content-Type-Options', 'nosniff')
		->assertHeader('X-Frame-Options', 'SAMEORIGIN')
		->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
		->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
}

it('sends them on a public page and on the login', function (string $url) {
	assertSecurityHeaders($this->get($url)->assertOk());
})->with(['/de/kontakt', '/login']);

it('sends them on an API answer, with or without a session', function () {
	assertSecurityHeaders($this->getJson('/api/courses')->assertOk());
	assertSecurityHeaders($this->getJson('/api/profile')->assertUnauthorized());
});

/**
 * `/mcp` and the OAuth discovery are in neither the `web` nor the `api`
 * group, which is why the middleware is global.
 */
it('sends them where no middleware group runs: the MCP endpoint without a token, the OAuth discovery, the health check', function () {
	// The `api` guard is Passport's and reads its keys, as in `McpOAuthTest`.
	if (! file_exists(storage_path('oauth-private.key'))) {
		Artisan::call('passport:keys');
	}

	assertSecurityHeaders($this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized());
	assertSecurityHeaders($this->get('/.well-known/oauth-protected-resource')->assertOk());
	assertSecurityHeaders($this->get('/up')->assertOk());
});

it('sends them on a path no route knows', function () {
	assertSecurityHeaders($this->get('/de/gibt-es-nicht')->assertNotFound());
});

/**
 * Outermost of the global middleware: `php artisan down` is answered by an
 * inner one (`PreventRequestsDuringMaintenance`), which throws its 503
 * before any route or group runs. Stood in for here, since the real switch
 * is a file every test run in this folder would meet.
 */
it('sends them when an inner global middleware refuses the request, as maintenance mode does', function () {
	app(Kernel::class)->pushMiddleware(fn () => abort(503));

	assertSecurityHeaders($this->get('/de/kontakt')->assertStatus(503));
});

it('promises https only over https, and for this host alone', function () {
	$this->get('http://localhost/de/kontakt')->assertOk()->assertHeaderMissing('Strict-Transport-Security');

	// A year, without `includeSubDomains` or `preload`: the other subdomains are not this application.
	$this->get('https://localhost/de/kontakt')->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});

it('leaves a header alone that the response set itself', function () {
	Route::get('/_test/own-headers', fn () => response('ok')
		->header('X-Frame-Options', 'DENY')
		->header('Referrer-Policy', 'no-referrer'));

	$this->get('/_test/own-headers')
		->assertOk()
		->assertHeader('X-Frame-Options', 'DENY')
		->assertHeader('Referrer-Policy', 'no-referrer')
		->assertHeader('X-Content-Type-Options', 'nosniff');
});

/**
 * The one response that brings its own today: laravel/mcp forbids framing
 * the OAuth consent screen outright (`AddAuthorizationFramingHeaders`), with
 * the only enforcing CSP the application sends, and it is not ours.
 */
it('keeps the stricter framing rule of the OAuth consent screen, with our headers beside it', function () {
	if (! file_exists(storage_path('oauth-private.key'))) {
		Artisan::call('passport:keys');
	}

	$callback = 'https://claude.ai/api/mcp/auth_callback';
	$client = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [$callback]])->assertCreated()->json('client_id');

	$response = $this->actingAs(User::factory()->admin()->create())
		->get('/oauth/authorize?'.http_build_query([
			'client_id' => $client,
			'redirect_uri' => $callback,
			'response_type' => 'code',
			'scope' => 'mcp:use',
			'state' => 'xyz',
			'code_challenge' => str_repeat('a', 43),
			'code_challenge_method' => 'S256',
		]))
		->assertOk()
		->assertSee('Zugriff erlauben')
		->assertHeader('X-Frame-Options', 'DENY')
		->assertHeader('Content-Security-Policy', "frame-ancestors 'none'")
		->assertHeader('X-Content-Type-Options', 'nosniff')
		->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

	expect($response->headers->get('Content-Security-Policy-Report-Only'))->toBe(SecurityHeaders::policy());
});

it('leaves a download and a stream whole', function () {
	$file = tempnam(sys_get_temp_dir(), 'viak');
	file_put_contents($file, '%PDF-1.4 a file');

	Route::get('/_test/file', fn () => response()->download($file, 'a.pdf', ['Content-Type' => 'application/pdf']));
	Route::get('/_test/stream', fn () => response()->streamDownload(fn () => print ('a;b;c'), 'a.csv', ['Content-Type' => 'text/csv']));

	$download = assertSecurityHeaders($this->get('/_test/file')->assertOk())
		->assertHeaderMissing('Content-Security-Policy-Report-Only');

	expect($download->baseResponse->getFile()->getContent())->toBe('%PDF-1.4 a file');

	$stream = assertSecurityHeaders($this->get('/_test/stream')->assertOk())
		->assertHeaderMissing('Content-Security-Policy-Report-Only');

	expect($stream->streamedContent())->toBe('a;b;c');

	unlink($file);
});

/**
 * Report-Only, and only that: the site runs Tag Manager, whose tags change
 * without a deploy, so a policy that blocks would break the site from
 * somebody else's interface.
 */
it('sends the CSP on a page as Report-Only and never as the enforcing header', function (string $url) {
	$response = $this->get($url)
		->assertHeader('Reporting-Endpoints', 'csp="/csp-report"')
		->assertHeaderMissing('Content-Security-Policy');

	expect($response->headers->get('Content-Security-Policy-Report-Only'))
		->toBe(SecurityHeaders::policy())
		->toStartWith("default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' ")
		->toContain("; object-src 'none'; base-uri 'self'; frame-ancestors 'self'; form-action 'self' ")
		->toEndWith('; report-uri /csp-report; report-to csp');
})->with(['/de/kontakt', '/login', '/de/gibt-es-nicht']);

it('sends no CSP on what is not a page', function () {
	$this->getJson('/api/courses')
		->assertOk()
		->assertHeaderMissing('Content-Security-Policy-Report-Only')
		->assertHeaderMissing('Content-Security-Policy')
		->assertHeaderMissing('Reporting-Endpoints');
});

it('sends no CSP at all once the switch is off, and the other headers still', function () {
	config(['security.csp.report_only' => false]);

	assertSecurityHeaders($this->get('/de/kontakt')->assertOk())
		->assertHeaderMissing('Content-Security-Policy-Report-Only')
		->assertHeaderMissing('Content-Security-Policy')
		->assertHeaderMissing('Reporting-Endpoints');
});

/**
 * What the pages load, each found in the code ([[21-security]]): a host
 * missing here is a line in `csp.log` on every page view.
 */
it('names the hosts the layout loads from', function () {
	$directives = config('security.csp.directives');

	expect($directives['script-src'])->toContain('https://*.googletagmanager.com', 'https://challenges.cloudflare.com', 'https://maps.googleapis.com')
		->and($directives['style-src'])->toContain('https://use.typekit.net', 'https://p.typekit.net')
		->and($directives['font-src'])->toContain('https://use.typekit.net')
		->and($directives['frame-src'])->toContain('https://challenges.cloudflare.com', 'https://www.googletagmanager.com', 'https://www.youtube.com')
		// The feedback widget is on staging only, and so is its host.
		->and(SecurityHeaders::policy())->not->toContain('roxy');
});

/**
 * Chrome applies `form-action` to the redirect that answers a form post: the
 * checkout's to Stripe, and the OAuth consent screen's to the connector.
 */
it('lets a form’s answer redirect to Stripe and to every OAuth callback host', function () {
	expect(config('security.csp.directives.form-action'))
		->toContain("'self'", 'https://checkout.stripe.com', ...config('mcp.redirect_domains'));
});
