<?php

return [

	/*
	|--------------------------------------------------------------------------
	| Third Party Services
	|--------------------------------------------------------------------------
	|
	| This file is for storing the credentials for third party services such
	| as Resend, Postmark, AWS, and more. This file provides the de facto
	| location for this type of information, allowing packages to have
	| a conventional file to locate the various service credentials.
	|
	*/

	/*
	 * The map on the Kontakt page ([[09-public-site]]). Legacy's variable name,
	 * unchanged, so the production .env carries across as it is. Empty locally:
	 * the key is the client's and restricted to the live site, and without one
	 * the page draws a grey box of the map's size instead.
	 */
	'google_maps' => [
		'key' => env('GOOGLEMAPS_APIKEY'),
	],

	/*
	 * Cloudflare Turnstile on the Kontakt form ([[ContactController]]). Without
	 * a secret the check is skipped, as the map is without its key: locally
	 * and in tests nothing reaches Cloudflare. Cloudflare's test keys
	 * (`1x00000000000000000000AA` / `1x0000000000000000000000000000000AA`)
	 * always pass, for trying the widget out.
	 */
	'turnstile' => [
		'site_key' => env('TURNSTILE_SITE_KEY'),
		'secret_key' => env('TURNSTILE_SECRET_KEY'),

		// The frontend hostnames a token may come from, comma-separated: this
		// deployment's own. Production's must not include a local one.
		'hostnames' => array_values(array_filter(array_map('trim', explode(',', (string) env('TURNSTILE_HOSTNAMES', ''))))),
	],

	'postmark' => [
		'key' => env('POSTMARK_API_KEY'),
	],

	'resend' => [
		'key' => env('RESEND_API_KEY'),
	],

	/*
	 * Run My Accounts — VIAK's books ([[AccountingSystem]]).
	 *
	 * Deliberately empty everywhere but production. The service provider hands
	 * out the fake client unless all of this is present AND the environment is
	 * production, so a prototype cannot write into the client's live
	 * accounting. Do not put these keys in a local .env to "test the real
	 * thing"; the fake records what would have been posted.
	 */
	/*
	 * Card payment ([[PaymentGateway]], `13-checkout.md`). Empty outside
	 * production means the local fake; a test key (`sk_test_…`) means Stripe's
	 * test mode; a live key is refused anywhere but production.
	 */
	/*
	 * Google Tag Manager ([[11-tracking]]): the live site's `GTM-M3L7WVP`.
	 * Loaded in production only, and only when set.
	 */
	'gtm' => [
		'id' => env('GTM_ID', ''),
	],

	'stripe' => [
		'secret' => env('STRIPE_SECRET', ''),
		'webhook_secret' => env('STRIPE_WEBHOOK_SECRET', ''),
		// What Stripe's page offers. Every one must be active in the account:
		// Stripe refuses the whole session for one still pending, card
		// included (TWINT awaited approval at the cutover, 2026-12-14).
		'payment_methods' => array_values(array_filter(array_map('trim', explode(',', (string) env('STRIPE_PAYMENT_METHODS', 'card,twint'))))),
	],

	/*
	 * The newsletter list ([[NewsletterList]], Open-Questions #13). Production
	 * only: everywhere else signups are logged.
	 */
	'mailchimp' => [
		'key' => env('MAILCHIMP_APIKEY', ''),
		'list_id' => env('MAILCHIMP_LIST_ID', ''),
		'tag' => env('MAILCHIMP_TAGS', ''),
	],

	'run_my_accounts' => [
		'base_url' => env('RMA_API_BASE', ''),
		'key' => env('RMA_API_KEY', ''),
		'create_path' => env('RMA_API_CREATE', ''),
		'status_path' => env('RMA_API_STATUS', ''),
		// Legacy's `RMA_ROUTE_API_UPDATE`: `/invoices/%INVOICE_NO%/payments`.
		'payment_path' => env('RMA_API_PAYMENT', ''),
		'prefix' => env('RMA_INVOICE_PREFIX', 'VIAK_'),
	],

	'ses' => [
		'key' => env('AWS_ACCESS_KEY_ID'),
		'secret' => env('AWS_SECRET_ACCESS_KEY'),
		'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
	],

	'slack' => [
		'notifications' => [
			'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
			'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
		],
	],

];
