<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Course;
use App\Models\Software;

/**
 * `catalogue:offers` ([[ImportNewOffers]], [[14-angebote]] *The answers of
 * 2026-11-12*): the client's unfinished Angebote and courses, unpublished,
 * from `database/data/offers.json`. DaVinci's course is left as the live
 * site has it (2026-12-14).
 */
beforeEach(function () {
	foreach (['SketchUp Pro', 'Enscape', 'Veras', 'Adobe Photoshop'] as $title) {
		Software::create(['title' => ['de' => $title], 'publish' => true]);
	}

	foreach (['Architektur & Interior Design', 'AI & Neue Workflows', 'Gestaltung & Bearbeitung', 'Animation & Interaktion'] as $i => $title) {
		Category::create(['title' => ['de' => $title], 'order' => $i, 'publish' => true]);
	}

	$this->davinci = Course::factory()->create(['title' => ['de' => 'DaVinci Resolve Einführungskurs']]);
});

it('adds the new Angebote and courses unpublished, with the docs\' texts and no fee', function () {
	$this->artisan('catalogue:offers')->assertSuccessful();

	expect(Software::whereIn('title->de', ['ComfyUI', 'D5 Render', 'Figma Weave'])->where('publish', false)->count())->toBe(3);

	$d5 = Course::where('title->de', 'SketchUp & D5 Render')->first();

	expect(Course::where('publish', false)->count())->toBe(5) // the five; DaVinci stays published
		->and($d5->subtitle)->toBe('Vom 3D-Modell zum Hingucker')
		->and($d5->fee)->toBe('0.00')
		->and($d5->facts)->toHaveCount(4)
		->and($d5->facts[3]['de'])->toBe('<p><strong>Gruppengrösse:</strong></p><p>4 bis max. 8 Personen</p>')
		->and($d5->software->pluck('title')->sort()->values()->all())->toBe(['D5 Render', 'SketchUp Pro'])
		->and($d5->categories->pluck('title')->sort()->values()->all())->toBe(['AI & Neue Workflows', 'Architektur & Interior Design'])
		->and($d5->getTranslation('information_booking', 'de'))->toContain('<a href="/de/kontakt">Melde dich gerne bei uns.</a>')
		->and($this->davinci->fresh()->publish)->toBeTrue();
});

it('leaves what exists alone on a rerun, and writes nothing on a dry run', function () {
	$this->artisan('catalogue:offers', ['--dry-run' => true])->assertSuccessful();
	expect(Course::count())->toBe(1)->and($this->davinci->fresh()->publish)->toBeTrue();

	$this->artisan('catalogue:offers')->assertSuccessful();
	Course::where('title->de', 'Enscape & Veras')->update(['fee' => '549.00']);

	$this->artisan('catalogue:offers')->assertSuccessful();
	expect(Course::count())->toBe(6)
		->and(Software::count())->toBe(10) // the four, the three new, the three topics
		->and(Course::where('title->de', 'Enscape & Veras')->value('fee'))->toBe('549.00');
});

it('puts the topic courses under Angebote of their own in place of Photoshop, keeping their other programs', function () {
	$photoshop = Software::where('title->de', 'Adobe Photoshop')->first();
	$premiere = Software::create(['title' => ['de' => 'Adobe Premiere Pro'], 'publish' => true]);
	$foto = Course::factory()->create(['title' => ['de' => 'Einführung in die Architekturfotografie']]);
	$foto->software()->attach($photoshop);
	$video = Course::factory()->create(['title' => ['de' => 'KI-Einstieg für Video Creator']]);
	$video->software()->attach([$photoshop->id, $premiere->id]);

	$this->artisan('catalogue:offers')->assertSuccessful();
	$this->artisan('catalogue:offers')->assertSuccessful();

	$topic = Software::where('title->de', 'Architekturfotografie')->first();

	expect($topic->publish)->toBeTrue()
		->and($topic->offer())->toBe('Kurs')
		->and($foto->software()->pluck('title')->all())->toBe(['Architekturfotografie'])
		->and($video->software()->get()->map->getTranslation('title', 'de')->sort()->values()->all())->toBe(['Adobe Premiere Pro', 'KI-Video'])
		->and(Software::where('title->de', 'KI-Video')->count())->toBe(1)
		->and(Software::query()->onSite()->whereKey($photoshop->id)->exists())->toBeFalse();
});
