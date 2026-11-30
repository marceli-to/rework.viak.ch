<?php

declare(strict_types=1);

use App\Models\Software;
use App\Models\Testimonial;

/**
 * **Kundenmeinungen from Google** ([[ImportGoogleReviews]]): each review with
 * a text onto the Angebot its row names, once.
 */
function angeboteForReviews(): void
{
	foreach (['Rhinoceros', 'SketchUp Pro', 'Blender', 'Adobe After Effects', 'Adobe Premiere Pro', 'Twinmotion',
		'Lumion', 'pCon.planner', 'V-Ray', 'Architekturfotografie', 'Architekturvisualisierung'] as $i => $title) {
		Software::create(['title' => ['de' => $title], 'publish' => true, 'order' => $i]);
	}
}

it('adds the reviews onto their Angebote, once', function () {
	angeboteForReviews();

	$this->artisan('catalogue:testimonials')->assertSuccessful();

	expect(Testimonial::count())->toBe(79);

	$sketchup = Software::all()->first(fn ($s) => $s->getTranslation('title', 'de') === 'SketchUp Pro');
	expect($sketchup->testimonialsAbout()->count())->toBe(18)
		->and($sketchup->testimonialsAbout()->ordered()->first()->name)->toBe('Marco von Burg');

	$english = Testimonial::where('name', 'Mary')->first();
	expect($english->publish)->toBeFalse()
		->and($english->getTranslation('context', 'de'))->toBe('Google-Bewertung');

	$this->artisan('catalogue:testimonials')->assertSuccessful();
	expect(Testimonial::count())->toBe(79);
});

it('writes nothing when an Angebot is missing', function () {
	Software::create(['title' => ['de' => 'Rhinoceros'], 'publish' => true, 'order' => 0]);

	$this->artisan('catalogue:testimonials')->assertFailed();

	expect(Testimonial::count())->toBe(0);
});
