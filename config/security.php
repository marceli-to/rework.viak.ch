<?php

declare(strict_types=1);

/*
 * The HTTP security headers ([[21-security]], [[SecurityHeaders]]).
 *
 * A spot check of the live site on 2026-12-18 found no response carrying
 * HSTS, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy` or a
 * Content Security Policy. The first four are set here as they are sent. The
 * CSP is sent as **Report-Only**: it blocks nothing, the browser only tells
 * `/csp-report` what it would have blocked ([[CspReportController]]).
 *
 * Static files never reach Laravel and so never see any of this: what they
 * need is in `public/.htaccess`.
 */

// The feedback widget is on staging only (`layout/feedback.blade.php`), so
// its host is in the policy there and nowhere else.
$staging = env('APP_ENV') === 'staging' ? ['https://roxy.kimiyu.ch'] : [];

return [

	/*
	 * On every response that has not set the header itself.
	 *
	 * `X-Frame-Options: SAMEORIGIN`, not `DENY`: the mail preview frames its
	 * own pages (`dev/mails.blade.php`), and nothing on another origin frames
	 * the site (searched 2026-12-18: no embed of ours is documented in
	 * `.rework/`, and the dashboard opens PDFs in a tab, not in a frame).
	 * The OAuth consent screen keeps the `DENY` laravel/mcp gives it.
	 *
	 * `Referrer-Policy`: what current browsers do by themselves, written down
	 * so it holds in every one. Another site learns the host and not the
	 * path, which matters for `/password/reset/{token}`: that page is in the
	 * site's layout, so it loads Tag Manager's scripts, and its path is the
	 * token.
	 *
	 * `Permissions-Policy`: the four features a page could be made to ask a
	 * visitor for, none of which the code uses (searched `resources/` and
	 * `app/` on 2026-12-18 for `getUserMedia`, `geolocation` and
	 * `PaymentRequest`: nothing). The map on Kontakt has no *my location*
	 * button. Card payments are a redirect to Stripe's own page
	 * ([[StripeGateway]]), which is a document of its own and not bound by
	 * this, so `payment` can be denied here.
	 */
	'headers' => [
		'X-Content-Type-Options' => 'nosniff',
		'X-Frame-Options' => 'SAMEORIGIN',
		'Referrer-Policy' => 'strict-origin-when-cross-origin',
		'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
	],

	/*
	 * On https responses only: a browser ignores it over http, and a laptop
	 * serving the site on `http://localhost` should not send it.
	 *
	 * A year, and **neither `includeSubDomains` nor `preload`**: the domain
	 * has subdomains that are not this application, and those are not ours
	 * to promise https for.
	 */
	'hsts' => 'max-age=31536000',

	'csp' => [

		/*
		 * The switch (`SECURITY_CSP_REPORT_ONLY`): false sends no CSP header
		 * and no `Reporting-Endpoints`, without a deploy of code. The other
		 * headers stay.
		 *
		 * **There is no enforcing mode**, on purpose. The site runs Tag
		 * Manager, whose tags are added and changed in Google's interface
		 * without a deploy here; a policy that blocks is only safe once the
		 * reports have been quiet for a while, and turning it on is then a
		 * change to [[SecurityHeaders]], reviewed, not a line in `.env`.
		 */
		'report_only' => (bool) env('SECURITY_CSP_REPORT_ONLY', true),

		/* Where reports go: `report-uri`, and `report-to` through `Reporting-Endpoints`. */
		'report_uri' => '/csp-report',

		/*
		 * The policy, one directive per key, from an inventory of what the
		 * code loads (2026-12-18). Beside each host: where it was found.
		 *
		 * **What Tag Manager loads is not in the code.** The container
		 * (`GTM-M3L7WVP`, `.rework/19-conversion-tracking.md`) holds the
		 * Google tag for GA4, the Google Ads conversion tags with the
		 * Conversion Linker, and the Meta pixel. Their hosts are taken from
		 * Google's guide *Use Tag Manager with a Content Security Policy* and
		 * from what Meta's pixel is known to request, not from a measurement:
		 * the reports are the measurement.
		 *
		 * `'unsafe-inline'` for scripts and styles, **for now**: the layout
		 * has inline scripts (`tracking/head.blade.php`, `ui/map.blade.php`
		 * with its `onclick`), the views have `style=""` attributes, and Tag
		 * Manager's Custom HTML tags are inline scripts too. Nonces are the
		 * later step. `'unsafe-eval'` because Alpine's standard build
		 * evaluates `x-data` and `@click` with `new Function` (about a
		 * hundred such attributes in `resources/views`), and Tag Manager's
		 * Custom JavaScript variables need it as well.
		 */
		'directives' => [

			'default-src' => ["'self'"],

			'script-src' => [
				"'self'",
				"'unsafe-inline'",
				"'unsafe-eval'",
				// Tag Manager's container, and the Google tag it loads (`tracking/head.blade.php`).
				'https://*.googletagmanager.com',
				// Google Ads conversions, through the container.
				'https://www.googleadservices.com',
				'https://googleads.g.doubleclick.net',
				'https://pagead2.googlesyndication.com',
				'https://www.google.com',
				// The Meta pixel, through the container.
				'https://connect.facebook.net',
				// Turnstile (`form/turnstile.blade.php`).
				'https://challenges.cloudflare.com',
				// Google Maps on Kontakt, after *Karte laden* (`ui/map.blade.php`).
				'https://maps.googleapis.com',
				'https://maps.gstatic.com',
				...$staging,
			],

			'style-src' => [
				"'self'",
				"'unsafe-inline'",
				// Adobe Fonts: the kit on `use`, which imports a counter from `p` (`layout/fonts.blade.php`).
				'https://use.typekit.net',
				'https://p.typekit.net',
				// Google Maps loads Roboto for its controls.
				'https://fonts.googleapis.com',
				...$staging,
			],

			'font-src' => [
				"'self'",
				'data:',
				'https://use.typekit.net',
				'https://fonts.gstatic.com',
			],

			'img-src' => [
				"'self'",
				// The map's pin is an inline SVG (`ui/map.blade.php`).
				'data:',
				// The dashboard previews an upload before it is sent (`media/ImageSection.vue`).
				'blob:',
				// Tag Manager, GA4, Google Ads: their pings are images.
				'https://*.googletagmanager.com',
				'https://*.google-analytics.com',
				'https://*.g.doubleclick.net',
				'https://pagead2.googlesyndication.com',
				'https://www.googleadservices.com',
				'https://google.com',
				'https://*.google.com',
				// Google pings its national host too. A visitor from abroad reports theirs, which is harmless.
				'https://*.google.ch',
				// The Meta pixel's `facebook.com/tr`.
				'https://www.facebook.com',
				// The map's tiles and controls.
				'https://*.googleapis.com',
				'https://*.gstatic.com',
				'https://*.ggpht.com',
				'https://*.googleusercontent.com',
				'https://p.typekit.net',
				...$staging,
			],

			'connect-src' => [
				"'self'",
				'https://*.googletagmanager.com',
				'https://*.google-analytics.com',
				'https://*.analytics.google.com',
				'https://*.g.doubleclick.net',
				'https://pagead2.googlesyndication.com',
				'https://www.googleadservices.com',
				'https://google.com',
				'https://*.google.com',
				'https://*.google.ch',
				'https://www.facebook.com',
				'https://*.googleapis.com',
				'https://*.gstatic.com',
				...$staging,
			],

			'frame-src' => [
				"'self'",
				// Turnstile's widget is a frame.
				'https://challenges.cloudflare.com',
				// Tag Manager's `<noscript>` frame (`tracking/body.blade.php`), and Google Ads'.
				'https://www.googletagmanager.com',
				'https://td.doubleclick.net',
				'https://www.facebook.com',
				// A course's videos are embed code an editor pasted (`site/courses/show.blade.php`).
				// The Datenschutzerklärung names YouTube and Vimeo (`contact/_imprint`, 11.7).
				'https://www.youtube.com',
				'https://www.youtube-nocookie.com',
				'https://player.vimeo.com',
				// Google Maps.
				'https://*.google.com',
				...$staging,
			],

			// Google Maps draws in a worker made from a blob.
			'worker-src' => ["'self'", 'blob:'],

			'object-src' => ["'none'"],

			'base-uri' => ["'self'"],

			'frame-ancestors' => ["'self'"],

			/*
			 * Chrome holds a redirect that answers a form post to this as
			 * well, so every host a form's answer can lead to is here:
			 *
			 * - Stripe's page, where *Bestellung abschliessen* and *Jetzt
			 *   bezahlen* redirect to ([[CheckoutController::complete]],
			 *   [[PaymentController::start]]).
			 * - claude.ai's callback, where the OAuth consent screen
			 *   redirects to once it is approved (`config/mcp.php`,
			 *   `redirect_domains`; a test holds the two lists together).
			 * - The Meta pixel posts a form to `facebook.com/tr` when an
			 *   event is too long for a URL.
			 */
			'form-action' => [
				"'self'",
				'https://checkout.stripe.com',
				'https://claude.ai',
				'https://claude.com',
				'https://www.facebook.com',
			],

		],
	],

	/*
	 * Two-factor sign-in for admins ([[21-security]], *Two-factor for admins*;
	 * [[TwoFactor]]).
	 *
	 * `required_from`: the day, `YYYY-MM-DD` in Zurich, from which the admin
	 * role grants nothing to an account without a second factor. Empty, two-
	 * factor is offered and asked of nobody. VIAK named 2026-12-23
	 * (Christoph, 2026-12-19); `Deploy.md` has the line for production.
	 */
	'two_factor' => [
		'required_from' => env('TWO_FACTOR_REQUIRED_FROM'),
	],

];
