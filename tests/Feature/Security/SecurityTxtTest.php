<?php

declare(strict_types=1);

/**
 * `/.well-known/security.txt` ([[SecurityTxtController]], RFC 9116): the
 * four fields, and an `Expires` nobody has to remember to renew.
 */
it('names the office, the languages and its own address on the canonical host', function () {
	$this->travelTo('2026-12-18 12:00:00');

	$response = $this->get('/.well-known/security.txt')
		->assertOk()
		->assertHeader('Content-Type', 'text/plain; charset=UTF-8');

	expect($response->getContent())->toBe(implode("\n", [
		'Contact: mailto:hallo@visualisierungs-akademie.ch',
		'Expires: 2027-03-31T23:59:59Z',
		'Preferred-Languages: de, en',
		'Canonical: https://'.config('site.canonical_host').'/.well-known/security.txt',
	])."\n");
});

/** The address the Kontakt page shows, from the one place the structured data reads it. */
it('gives the contact the site publishes', function () {
	$this->get('/de/kontakt')->assertOk()->assertSee('mailto:'.config('site.seo.organization.email'), false);

	$this->get('/.well-known/security.txt')->assertSee('Contact: mailto:'.config('site.seo.organization.email'), false);
});

/**
 * The end of the next quarter: three to six months ahead on any day, under
 * the year the RFC gives as the most.
 */
it('expires at the end of the next quarter, whatever the day', function (string $today, string $expires) {
	$this->travelTo($today);

	$this->get('/.well-known/security.txt')->assertOk()->assertSee("Expires: {$expires}\n", false);
})->with([
	'the first day of a quarter' => ['2027-01-01 12:00:00', '2027-06-30T23:59:59Z'],
	'the last day of a quarter' => ['2027-03-31 12:00:00', '2027-06-30T23:59:59Z'],
	// A month's 30th and 31st, which a plain "plus three months" carries into the month after.
	'30 November' => ['2026-11-30 12:00:00', '2027-03-31T23:59:59Z'],
	'31 August' => ['2027-08-31 12:00:00', '2027-12-31T23:59:59Z'],
]);
