<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Storage;

/*
 * Every route, and what guards it ([[21-security]], *Who may call what*).
 *
 * The review of 2026-12-19 went through all of them once. This test keeps that
 * review true: each route has to match one of the rows below, and a route that
 * matches none fails the suite until someone has said what guards it. So a new
 * route cannot slip in without a decision, and a guard taken off one that had
 * it is caught.
 *
 * The middleware compared is the resolved list `route:list -v` prints: groups
 * expanded, aliases turned into classes. A row asks for each of its parts to be
 * there; it does not forbid more.
 *
 * Telescope's routes are not here: it is registered only when the app runs
 * locally (AppServiceProvider::registerTelescopeLocally), so in testing and in
 * production it has none.
 */

const RI_AUTH = 'Illuminate\Auth\Middleware\Authenticate';
const RI_VERIFIED = 'Illuminate\Auth\Middleware\EnsureEmailIsVerified';
const RI_SIGNED = 'Illuminate\Routing\Middleware\ValidateSignature';
const RI_ROLE = 'App\Http\Middleware\EnsureUserHasRole';
const RI_GUEST = 'Illuminate\Auth\Middleware\RedirectIfAuthenticated';

/**
 * `[methods and uri as a pattern, the middleware it must carry, why]`, first
 * match wins. The methods are those `route:list` prints, HEAD left out.
 *
 * @return list<array{0: string, 1: list<string>, 2: string}>
 */
function guardedRoutes(): array
{
	return [
		// --- Staff only -------------------------------------------------
		['#^\S+ api/admin/#', [RI_AUTH.':sanctum', RI_ROLE.':admin'], 'the dashboard API'],
		['#^\S+ software-ops#', [RI_AUTH, RI_ROLE.':admin'], 'the licence warehouse (20-elis)'],
		['#^GET dokumente/firmenrechnung/#', [RI_AUTH, RI_ROLE.':admin'], 'a Firmenkurs invoice for the office'],
		['#^GET \{locale\}/experte/profil#', [RI_AUTH, RI_VERIFIED, RI_ROLE.':admin,expert'], 'the expert portal; each event checked by EventPolicy::viewParticipants'],
		['#^\S+ \{locale\}/experte/profil#', [RI_AUTH, RI_VERIFIED, RI_ROLE.':admin,expert'], 'the expert portal'],
		['#^POST mcp$#', [RI_AUTH.':sanctum,api', 'App\Http\Middleware\AdmitOAuthToMcp'], 'admins only, by McpAccess'],
		['#^(GET|DELETE) mcp$#', [], 'laravel/mcp answers 405 and nothing else'],

		// --- Signed in: what is theirs, checked by policy or by their own relation
		['#^\S+ api/(addresses|bookings|bookmarks|checkout|profile|messages)#', [RI_AUTH.':sanctum'], 'a customer’s own data'],
		['#^\S+ api/events/\{event\}/messages$#', [RI_AUTH.':sanctum'], 'the course thread, MessagePolicy'],
		['#^\S+ \{locale\}/(konto|zahlung)#', [RI_AUTH, RI_VERIFIED], 'the customer portal and paying an invoice'],
		['#^\S+ \{locale\}/checkout/(address|confirmation|payment|summary)#', [RI_AUTH, RI_VERIFIED], 'the checkout after the basket'],
		['#^GET dashboard/\{any\?\}$#', [RI_AUTH], 'the dashboard shell; its data is api/admin'],
		['#^GET dokumente/\{document\}$#', [RI_AUTH], 'UserDocumentPolicy'],
		['#^GET medien/#', [RI_AUTH], 'MediaPolicy'],
		['#^\S+ user/#', [RI_AUTH.':web'], 'Fortify’s own account routes'],
		['#^POST logout$#', [RI_AUTH.':web'], 'signing out'],
		['#^GET zwei-faktor/einrichten$#', [RI_AUTH, RI_SIGNED], 'the mailed two-factor setup: signed, and for the account signed in only (TwoFactorSetupController)'],
		['#^POST zwei-faktor/einrichten$#', [RI_AUTH, 'Illuminate\Routing\Middleware\ThrottleRequests:6,1'], 'the first code; needs the session mark the signed link set'],
		['#^\S+ zwei-faktor$#', [RI_AUTH], 'an admin whose role rests is told so, and sent the link'],
		['#^\S+ email/verif#', [RI_AUTH.':web'], 'verifying the address'],
		['#^(POST|DELETE) oauth/authorize$#', [RI_AUTH.':web'], 'approving or denying an MCP client'],
		['#^POST oauth/token/refresh$#', [RI_AUTH.':web'], 'Passport’s transient token'],

		// --- A link that carries its own proof ----------------------------
		['#^\S+ zugang/\{uuid\}$#', [RI_SIGNED], 'the invitation: signed, and single use by AccountInvite::fingerprint'],
		['#^GET dokumente/rechnung/\{invoice\}$#', ['Illuminate\Routing\Middleware\ThrottleRequests:60,1'], 'an invoice to whoever holds its link (03-invoices, decided 2026-12-15)'],
		['#^GET storage/files/\{uuid\}/\{filename\}$#', ['Illuminate\Routing\Middleware\ThrottleRequests:60,1'], 'legacy’s invoice links in Run My Accounts (03-invoices)'],

		// --- Signing in -------------------------------------------------
		['#^\S+ (login|de/registration|password/\S+|password)$#', [RI_GUEST.':web'], 'for guests'],
		['#^GET login/code$#', [RI_GUEST.':web'], 'the two-factor code, after the password (routes/web.php)'],
		['#^POST login/code$#', [RI_GUEST.':web', 'Illuminate\Routing\Middleware\ThrottleRequests:two-factor'], 'the code, five a minute and thirty an hour per account'],
		['#^POST oauth/token$#', ['Illuminate\Routing\Middleware\ThrottleRequests'], 'OAuth code and refresh grant, checked by Passport'],
		['#^POST oauth/register$#', [], 'dynamic client registration for claude.ai; laravel/mcp allows claude.ai redirects only'],
		['#^GET oauth/authorize$#', [], 'the consent screen asks for a sign-in itself'],
		['#^GET \.well-known/oauth-#', [], 'OAuth metadata'],
		['#^GET sanctum/csrf-cookie$#', [], 'a CSRF cookie'],

		// --- Machines ----------------------------------------------------
		['#^POST stripe/webhook$#', [], 'checked by Stripe’s signature (PaymentGateway::webhookPayment)'],
		['#^POST csp-report$#', ['Illuminate\Routing\Middleware\ThrottleRequests:30,1'], 'browsers’ CSP reports'],
		['#^GET up$#', [], 'the health check'],

		// --- Not in production ------------------------------------------
		['#^\S+ dev/zahlung/#', [], 'the fake Stripe page, registered only outside production (routes/web.php)'],
		['#^GET dev/mails#', [], 'the mail previews, registered only locally and in tests (routes/web.php)'],

		// --- Public: what anyone may read, or send ------------------------
		['#^POST api/basket/(price|recommendations)$#', ['Illuminate\Routing\Middleware\ThrottleRequests:basket'], 'pricing a basket before sign-in'],
		['#^GET api/search$#', ['Illuminate\Routing\Middleware\ThrottleRequests:120,1'], 'the search'],
		['#^GET api/(courses|events)(/\{(course|event)\})?$#', [], 'published courses and dates; CoursePolicy and EventPolicy for the rest'],
		['#^GET \{locale\}/suche$#', ['Illuminate\Routing\Middleware\ThrottleRequests:60,1'], 'the search page'],
		['#^POST \{locale\}/(kontakt|firmenschulung|newsletter)$#', [], 'public forms (Turnstile, 10-mail)'],
		['#^GET \{locale\}/checkout/basket$#', [], 'the basket is the browser’s'],
		['#^GET img/\{path\}$#', [], 'resized public images, from storage/app/public only'],
		['#^GET (\.well-known/security\.txt|robots\.txt|sitemap\.xml|llms\.txt|/)$#', [], 'public files'],
		// Named one by one, so a new page under {locale} is a decision too.
		['#^GET \{locale\}(/(angebote|experte/\{slug\}|firmenschulung|kontakt|kurs|kurse|projektstand|software|student/profil|ueber-uns|vorhaben)(/\S*)?)?$#', [], 'the public site'],
		['#^GET (de|\{locale\}/de)/#', [], 'old addresses that redirect'],
		['#^GET\|POST\|PUT\|PATCH\|DELETE\|OPTIONS(\|QUERY)? #', [], 'redirects of old addresses'],
		['#^GET \{path\}$#', [], 'old site redirects'],
	];
}

/** @return array{string, list<string>} */
function describeRoute(Route $route, Router $router): array
{
	$methods = implode('|', array_values(array_diff($route->methods(), ['HEAD'])));

	return [$methods.' '.$route->uri(), $router->resolveMiddleware($route->gatherMiddleware())];
}

it('knows what guards every route', function () {
	$router = app(Router::class);
	$unclassified = [];
	$unguarded = [];

	foreach ($router->getRoutes() as $route) {
		[$key, $middleware] = describeRoute($route, $router);

		$row = collect(guardedRoutes())->first(fn (array $row) => preg_match($row[0], $key) === 1);

		if ($row === null) {
			$unclassified[] = $key;

			continue;
		}

		foreach ($row[1] as $wanted) {
			if (! in_array($wanted, $middleware, true)) {
				$unguarded[] = "{$key} lacks {$wanted} ({$row[2]})";
			}
		}
	}

	expect($unclassified)->toBe([], 'Routes nobody has classified yet: add a row to guardedRoutes()')
		->and($unguarded)->toBe([]);
});

it('has a row for each of the review’s groups that still matches a route', function () {
	$router = app(Router::class);
	$keys = collect($router->getRoutes()->getRoutes())->map(fn (Route $route) => describeRoute($route, $router)[0]);

	$stale = collect(guardedRoutes())
		->reject(fn (array $row) => $keys->contains(fn (string $key) => preg_match($row[0], $key) === 1))
		->map(fn (array $row) => $row[0])
		->values()
		->all();

	expect($stale)->toBe([]);
});

/*
 * `storage/{path}` was Laravel's route for temporary URLs on the `local`
 * disk, there because the disk said `'serve' => true`. Nothing in the app made
 * such a URL, so it served nothing; it is switched off (21-security, *Who may
 * call what*, 2). This pins that a file on that disk has no address.
 */
it('gives the local disk no address on the web', function () {
	Storage::fake('local');
	Storage::disk('local')->put('probe.txt', 'secret');

	expect(collect(app(Router::class)->getRoutes()->getRoutes())->map->uri())->not->toContain('storage/{path}');

	$response = $this->get('/storage/probe.txt');

	expect($response->status())->not->toBe(200)
		->and($response->getContent())->not->toContain('secret');
});
