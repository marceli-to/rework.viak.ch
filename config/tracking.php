<?php

declare(strict_types=1);

/*
 * Tracking and attribution ([[11-tracking]]).
 *
 * `heard_from`: the answers to *Wie wurdest du auf uns aufmerksam?*, asked once
 * per customer on the checkout's confirmation page (step 4). Key => label: the
 * key is what is stored on the user, so a label can be reworded without
 * touching the data. VIAK's list of 2026-11-30 (`Open-Questions.md` #31);
 * a key that is dropped later leaves its stored answers readable in the
 * database but out of the choice (`social`, the placeholder for Instagram and
 * Facebook together, went that way).
 *
 * `andere` is the one key that takes a text, and its field shows from the
 * start (VIAK): typing in it picks *Andere*.
 *
 * `ignored_referrers`: hosts a visit can come back from without having come
 * *from* them (step 3, [[Attribution]]). A card payment returns from Stripe;
 * if the session ran out on Stripe's page, the visit that follows did not
 * start there. Our own hosts are left out without being listed.
 */
return [
	'ignored_referrers' => ['checkout.stripe.com'],

	'heard_from' => [
		'google' => 'Google-Suche',
		'instagram' => 'Instagram',
		'facebook' => 'Facebook',
		'linkedin' => 'LinkedIn',
		'ki' => 'KI-Suche',
		'empfehlung' => 'Empfehlung von KollegIn',
		'hersteller' => 'Über einen Software-Hersteller',
		'andere' => 'Andere',
	],
];
