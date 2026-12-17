<?php

declare(strict_types=1);

use App\Models\Course;

/**
 * The public URL structure ([[00-foundation]]).
 *
 * These are indexed URLs on a live site, so each assertion here is a piece of
 * ranking rather than a preference. Measured against production 2026-09-18.
 */
it('redirects the root to the language root', function () {
	// Legacy serves both with 200 and no canonical — duplicate content, live.
	$this->get('/')->assertRedirect('/de')->assertStatus(301);
});

it('serves the German home page under its prefix', function () {
	$this->get('/de')->assertOk();
});

it('moves the course list under Angebote, its filter kept', function () {
	$this->get('/de/angebote/kurse')->assertOk();
	$this->get('/de/kurse')->assertRedirect('/de/angebote/kurse')->assertStatus(301);
	$this->get('/de/kurse?category=abc')->assertRedirect('/de/angebote/kurse?category=abc');
});

/** Unprefixed URLs never existed: production returns 404 for `/kurse`. */
it('does not answer without the locale prefix', function () {
	$this->get('/kurse')->assertNotFound();
});

it('serves a course by its slug under Angebote, and 301s legacy\'s singular segment there', function () {
	$course = Course::factory()->create([
		'title' => ['de' => 'Rhino Einstiegskurs'],
		'slug' => ['de' => 'rhino-einstiegskurs'],
		'publish' => true,
	]);

	$this->get('/de/angebote/kurse/rhino-einstiegskurs')->assertOk();
	$this->get('/de/kurs/rhino-einstiegskurs')->assertRedirect('/de/angebote/kurse/rhino-einstiegskurs')->assertStatus(301);
});

/**
 * The legacy detail URL carried a slug *and* a uuid, and the uuid is what
 * resolved. A 301 keeps three years of ranking.
 */
it('redirects the legacy uuid URL to the slug form in one hop', function () {
	$course = Course::factory()->create([
		'slug' => ['de' => 'rhino-einstiegskurs'],
		'publish' => true,
	]);

	$this->get("/de/kurs/rhino-einstiegskurs/{$course->uuid}")
		->assertRedirect('/de/angebote/kurse/rhino-einstiegskurs')
		->assertStatus(301);
});

/** The slug was decorative — `/de/kurs/anything/{uuid}` renders the course. */
it('redirects even when the legacy slug was wrong', function () {
	$course = Course::factory()->create([
		'slug' => ['de' => 'rhino-einstiegskurs'],
		'publish' => true,
	]);

	$this->get("/de/kurs/irgendwas/{$course->uuid}")
		->assertRedirect('/de/angebote/kurse/rhino-einstiegskurs')
		->assertStatus(301);
});

it('404s a legacy URL whose course is gone', function () {
	$this->get('/de/kurs/weg/'.fake()->uuid())->assertNotFound();

	$deleted = Course::factory()->create(['publish' => true]);
	$deleted->delete();

	$this->get("/de/kurs/weg/{$deleted->uuid}")->assertNotFound();
});

/**
 * Search Console's export before the switch had four legacy course URLs that
 * now 404ed, the courses held but unpublished; *Facebook & Instagram Ads* had
 * 931 impressions ([[18-seo]], *Search Console baseline*).
 */
it('301s the legacy URL of an unpublished course to the course list', function () {
	$course = Course::factory()->create([
		'slug' => ['de' => 'facebook-und-instagram-ads'],
		'publish' => false,
	]);

	$this->get("/de/kurs/facebook-und-instagram-ads/{$course->uuid}")
		->assertRedirect('/de/angebote/kurse')
		->assertStatus(301);
	$this->get("/de/de/kurs/facebook-und-instagram-ads/{$course->uuid}")
		->assertRedirect('/de/angebote/kurse')
		->assertStatus(301);

	// Published again, it takes its URL back.
	$course->update(['publish' => true]);

	$this->get("/de/kurs/facebook-und-instagram-ads/{$course->uuid}")
		->assertRedirect('/de/angebote/kurse/facebook-und-instagram-ads');
});

/**
 * Legacy's course texts link `../../de/kontakt`, which from a course page is
 * `/de/de/kontakt`: 404s on the live site until the audit of 2026-12-16.
 */
it('301s the locale twice to the path with it once, a legacy course straight to the course', function () {
	$course = Course::factory()->create([
		'slug' => ['de' => 'blender-einfuhrungskurs'],
		'publish' => true,
	]);

	$this->get('/de/de/kontakt')->assertRedirect('/de/kontakt')->assertStatus(301);
	$this->get('/de/de/kurse?category=abc')->assertRedirect('/de/kurse?category=abc')->assertStatus(301);
	$this->get("/de/de/kurs/blender-einfuhrungskurs/{$course->uuid}")
		->assertRedirect('/de/angebote/kurse/blender-einfuhrungskurs')
		->assertStatus(301);
	$this->get('/de/de/kurs/weg/'.fake()->uuid())->assertNotFound();
});
