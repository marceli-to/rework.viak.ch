<?php

declare(strict_types=1);

/**
 * Software Ops (`swops`, see automation/sales-hub/operations.md in viak-docs).
 * Off by default; phase 1 only implements the shadow mode.
 */
return [
	'enabled' => env('SWOPS_ENABLED', false),
	'mode' => 'shadow',
	'managed_since' => env('SWOPS_MANAGED_SINCE'),
	'require_dkim' => env('SWOPS_REQUIRE_DKIM', true),
	'max_order_chf' => env('SWOPS_MAX_ORDER_CHF'),
	'supplier_address' => 'wiesbaden@comline-shop.de',
	// the signature line of every mail Software Ops writes (`{{signature}}` in the templates)
	'signature' => env('SWOPS_SIGNATURE', 'Visualisierungs-Akademie'),
	'deadlines' => [
		'paid' => ['workdays', 1],
		'ordered' => ['workdays', 2],
		'confirmed' => ['days', 7],
		'issued' => ['workdays', 1],
	],
	'no_answer' => ['workdays', 2],
	'gmail' => [
		'client_id' => env('SWOPS_GMAIL_CLIENT_ID'),
		'client_secret' => env('SWOPS_GMAIL_CLIENT_SECRET'),
		'refresh_token' => env('SWOPS_GMAIL_REFRESH_TOKEN'),
		'mailbox' => env('SWOPS_GMAIL_MAILBOX'),    // required for the fetch; no default
		'overlap_days' => 2,
	],
];
