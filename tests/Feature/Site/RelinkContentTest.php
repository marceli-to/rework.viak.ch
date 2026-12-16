<?php

declare(strict_types=1);

use App\Models\Course;
use App\Models\LicenceProduct;
use App\Models\LicenceVariant;
use App\Models\Page;
use App\Models\Software;
use App\Support\Slug;

/**
 * `content:relink` ([[RelinkContent]], [[09-public-site]] *The audit after the
 * switch*): links in the copy that reach their page through a redirect point
 * at the page itself, and nothing else in the text moves.
 */
beforeEach(function () {
	$this->target = Course::factory()->create([
		'title' => ['de' => 'Blender Einführungskurs'],
		'slug' => ['de' => 'blender-einfuhrungskurs'],
		'publish' => true,
	]);

	// On the site through a listed licence, as ShopRedirectsTest sets it up.
	$rhino = Software::create(['title' => ['de' => 'Rhinoceros'], 'slug' => Slug::forTitles('Rhinoceros'), 'order' => 0, 'publish' => true]);
	LicenceVariant::factory()->for(LicenceProduct::factory()->create([
		'software_id' => $rhino->id, 'title' => ['de' => 'Rhino 9'], 'slug' => Slug::forTitles('Rhino 9'),
	]), 'product')->create(['sku' => 'RHN-1003', 'listed' => true]);

	$this->html = implode('', [
		'<p>Zuerst der <a href="../../de/kurs/blender-einfuhrungskurs/'.$this->target->uuid.'">Einführungskurs</a>.</p>',
		'<p><a href="../../de/kontakt">Kontakt</a>, ',
		'<a href="https://visualisierungs-akademie.ch/de/kurse?category=abc">alle Kurse</a>, ',
		'<a href="https://www.3d-software.ch/public/Produkte/Rhinoceros/">Rhino im Shop</a>, ',
		'<a href="https://3d-software.ch/public/Rhinoceros-9/RHN-1003">Rhino 9 im Shop</a>, ',
		'<a href="/de/kontakt">schon richtig</a>, ',
		'<a href="https://www.rhino3d.com/">McNeel</a>, ',
		'<a href="mailto:hallo@visualisierungs-akademie.ch">Mail</a>, ',
		'<a href="/de/gibtsnicht">weg</a>.</p>',
	]);

	$this->course = Course::factory()->create([
		'slug' => ['de' => 'blender-modelingkurs'],
		'full_description' => ['de' => $this->html],
		'publish' => true,
	]);
});

it('only reports without --write', function () {
	$this->artisan('content:relink')
		->expectsOutputToContain('would be rewritten')
		->assertSuccessful();

	expect($this->course->fresh()->getTranslation('full_description', 'de'))->toBe($this->html);
});

it('points each link at the page it lands on, and leaves the rest alone', function () {
	$this->artisan('content:relink', ['--write' => true])
		->expectsOutputToContain('/de/gibtsnicht')
		->assertSuccessful();

	$html = $this->course->fresh()->getTranslation('full_description', 'de');

	expect($html)
		->toContain('<a href="/de/angebote/kurse/blender-einfuhrungskurs">Einführungskurs</a>')
		->toContain('<a href="/de/kontakt">Kontakt</a>')
		->toContain('<a href="/de/angebote/kurse?category=abc">alle Kurse</a>')
		->toContain('<a href="/de/angebote/rhinoceros">Rhino im Shop</a>')
		->toContain('<a href="/de/angebote/software/rhinoceros#rhino-9">Rhino 9 im Shop</a>')
		->toContain('<a href="/de/kontakt">schon richtig</a>')
		->toContain('<a href="https://www.rhino3d.com/">McNeel</a>')
		->toContain('<a href="mailto:hallo@visualisierungs-akademie.ch">Mail</a>')
		->toContain('<a href="/de/gibtsnicht">weg</a>');

	// A second run has nothing left to do.
	$this->artisan('content:relink', ['--write' => true])
		->expectsOutputToContain('No link to rewrite')
		->assertSuccessful();
});

it('reaches the copy of a fixed page too', function () {
	$page = Page::for('home-about');
	$page->update(['content' => ['title' => 'Über uns', 'text' => '<p><a href="../de/kontakt">Schreib uns</a></p>']]);

	$this->artisan('content:relink', ['--write' => true])->assertSuccessful();

	expect($page->fresh()->content['text'])->toBe('<p><a href="/de/kontakt">Schreib uns</a></p>');
});
