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
	// as in the Python reference. 'live', a later phase, is also when eLIS delivers on its own.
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
	// Rhino licences out of McNeel's eLIS warehouse (`app/Swops/Elis`, `.rework/20-elis.md`)
	'elis' => [
		// No mode of its own: it follows Software Ops (`Elis::mode()`): off without `enabled` or without
		// a key, the button while `mode` is shadow, on its own once it is live.
		// the real client is bound only in production, or when this ends in /sandbox; else the fake
		'url' => env('ELIS_URL', 'https://elisapi.mcneel.com'),
		// the warehouse's API key; without one the eLIS path is off
		'key' => env('ELIS_KEY'),
		// VIAK's warehouse, a "group" in the API
		// `?:`, not a default: an empty `ELIS_GROUP=` line must not blank it
		'group' => env('ELIS_GROUP') ?: '0-4-26',
		// more eLIS licences than this in one order wait for a person
		'max_quantity' => (int) env('SWOPS_ELIS_MAX_QUANTITY', 10),
		// our article (SKU) => eLIS product. Read off the names (question 91); the Lab articles
		// RHN-1093 and RHN-1094 are left out on purpose until VIAK confirms them.
		'products' => [
			'RHN-1003' => 'R90',
			'RHN-1013' => 'R90U',
			'RHN-1091' => 'R90-E',
			'RHN-1092' => 'R90U-E',
			'RHN-1002' => 'R80',
			'RHN-1012' => 'R80U',
			'RHN-1121' => 'B20',
			'RHN-1122' => 'B20U',
		],
		// eLIS product => a warning when this many licences or fewer are left
		'low_stock' => ['R90' => 10, 'R90U' => 10],
		'alert_to' => env('SWOPS_ELIS_ALERT_TO', 'baumberger@viak.ch'),
		// the Rhino page our mail to the customer links to
		'course_url' => env('SWOPS_ELIS_COURSE_URL', 'https://visualisierungs-akademie.ch/de/angebote/rhinoceros'),
		// our mail to the customer comes from and is answered to the team's mailbox, not the site's
		// no-reply sender, since it asks the customer to reply (Günes, 2026-12-18)
		'notice_from' => 'hallo@visualisierungs-akademie.ch',
	],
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
