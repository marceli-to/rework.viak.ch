<?php

declare(strict_types=1);

use App\Models\Course;
use App\Models\Media;
use App\Models\Software;
use App\Support\Slug;

/**
 * The picture over an Angebot's pages ([[Software::heroImage]]): its own,
 * else its first published course's, else none. Until 2026-12-19 an
 * Angebot without one drew an empty grey box, on 32 of 33 in production.
 */
function sketchUp(): Software
{
	return Software::create([
		'title' => ['de' => 'SketchUp Pro'], 'slug' => Slug::forTitles('SketchUp Pro'), 'order' => 0, 'publish' => true,
		'short_description' => ['de' => '<p>3D für alle.</p>'],
		'full_description' => ['de' => '<p>SketchUp ist eine 3D-Software.</p>'],
	]);
}

it('takes its own picture first', function () {
	$software = sketchUp();
	$own = Media::factory()->for($software, 'mediable')->create(['file' => 'own-sketchup.jpg']);
	$course = Course::factory()->create(['publish' => true]);
	Media::factory()->for($course, 'mediable')->create(['file' => 'course-sketchup.jpg']);
	$course->software()->attach($software);

	expect($software->fresh()->heroImage()->is($own))->toBeTrue();
	$this->get('/de/angebote/sketchup-pro')->assertOk()
		->assertSee('own-sketchup.jpg', false)
		->assertDontSee('course-sketchup.jpg', false);
});

it("takes its first published course's picture when it has none", function () {
	$software = sketchUp();
	$hidden = Course::factory()->create(['publish' => false, 'order' => 0]);
	Media::factory()->for($hidden, 'mediable')->create(['file' => 'hidden-course.jpg']);
	$first = Course::factory()->create(['publish' => true, 'order' => 1]);
	Media::factory()->for($first, 'mediable')->create(['file' => 'first-course.jpg']);
	$second = Course::factory()->create(['publish' => true, 'order' => 2]);
	Media::factory()->for($second, 'mediable')->create(['file' => 'second-course.jpg']);
	foreach ([$second, $hidden, $first] as $course) {
		$course->software()->attach($software);
	}

	foreach (['/de/angebote/sketchup-pro', '/de/angebote/sketchup-pro/was-ist-sketchup-pro'] as $url) {
		$this->get($url)->assertOk()
			->assertSee('first-course.jpg', false)
			->assertDontSee('second-course.jpg', false)
			->assertDontSee('hidden-course.jpg', false)
			->assertDontSee('aspect-video w-full bg-gray-200', false);
	}
});

it('draws no picture and no grey box when neither it nor a course has one', function () {
	// A course without a picture: an Angebot with neither courses nor licences is not on the site.
	Course::factory()->create(['publish' => true])->software()->attach(sketchUp());

	foreach (['/de/angebote/sketchup-pro', '/de/angebote/sketchup-pro/was-ist-sketchup-pro'] as $url) {
		$this->get($url)->assertOk()
			->assertDontSee('aspect-video w-full bg-gray-200', false)
			->assertDontSee('<figure class="mb-24 sm:mb-32">', false);
	}
});
