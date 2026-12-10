<?php

declare(strict_types=1);

/**
 * Software Ops (`swops`, see automation/sales-hub/operations.md in viak-docs).
 * Off by default; phase 1 only implements the shadow mode.
 */
return [
	'enabled' => env('SWOPS_ENABLED', false),
	// 'shadow' (production): Software Ops records what it would do, and only real facts move a line's
	// status. 'simulate' is set only by the tests and the replay: its own actions move the status too,
	// as in the Python reference.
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
	// lines on paths Software Ops does not run yet: paid → 'Versendet' ticked within this, else they count as late
	'by_hand_deadlines' => [
		'elis' => ['workdays', 1],
		'epic' => ['workdays', 2],
		'avangate' => ['workdays', 2],
		'direct' => ['workdays', 5],
	],
	'no_answer' => ['workdays', 2],
	'gmail' => [
		'client_id' => env('SWOPS_GMAIL_CLIENT_ID'),
		'client_secret' => env('SWOPS_GMAIL_CLIENT_SECRET'),
		'refresh_token' => env('SWOPS_GMAIL_REFRESH_TOKEN'),
		'mailbox' => env('SWOPS_GMAIL_MAILBOX'),    // required for the fetch; no default
		'overlap_days' => 2,
		// events up to the last fetch's start minus this are handled; Gmail's search can lag a few seconds behind a new mail
		'lag_seconds' => 60,
		// a warning when no fetch has succeeded for this long
		'stale_minutes' => 30,
	],
];
