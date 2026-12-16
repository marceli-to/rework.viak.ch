<?php

declare(strict_types=1);

use App\Models\Course;
use App\Models\Media;

/**
 * Alt texts per picture ([[ImportMediaAlts]], [[09-public-site]] *Alt texts
 * per image*): written once for what the public pages showed, filled in where
 * a picture has none, never over one an editor gave it.
 */
it('ships a text for every file it names, none longer than the dashboard allows', function () {
	$alts = json_decode((string) file_get_contents(database_path('data/media-alts.json')), true, flags: JSON_THROW_ON_ERROR);

	expect($alts)->not->toBeEmpty()
		->and(collect($alts)->every(fn ($alt, $file) => is_string($file) && filled($alt) && mb_strlen($alt) <= 255))->toBeTrue();
});

it('fills the empty alt texts, keeps an editor’s, and only reports without --write', function () {
	$course = Course::factory()->create(['slug' => ['de' => 'rhino-einstiegskurs'], 'publish' => true]);
	$empty = Media::factory()->for($course, 'mediable')->create(['file' => '6ac88cd25b17a_Rhino_Kurse_1_1.jpg', 'alt' => null]);
	$blank = Media::factory()->for($course, 'mediable')->create(['file' => '65b8d39c54e67_Rhino_Kurse_16_9.jpg', 'alt' => '']);
	$edited = Media::factory()->for($course, 'mediable')->create(['file' => '6492bfc3aa488_Rhino_Kurse_Foto3_16_9.jpg', 'alt' => 'Vom Redaktor']);

	$this->artisan('media:import-alts')->expectsOutputToContain('2 images would get an alt text')->assertSuccessful();
	expect($empty->fresh()->alt)->toBeNull();

	$this->artisan('media:import-alts', ['--write' => true])->expectsOutputToContain('2 images given an alt text')->assertSuccessful();

	expect($empty->fresh()->alt)->toBe('Rhinoceros Logo: das weisse Nashorn der 3D-Software Rhino')
		->and($blank->fresh()->alt)->toBe('Rhinoceros Logo für den Rhino SubD Workshop')
		->and($edited->fresh()->alt)->toBe('Vom Redaktor');

	$this->artisan('media:import-alts', ['--write' => true])->expectsOutputToContain('0 images given an alt text')->assertSuccessful();
});

it('describes a course’s main picture with its own alt text, the course title standing in', function () {
	$course = Course::factory()->create(['title' => ['de' => 'Rhino SubD Workshop'], 'slug' => ['de' => 'rhino-subd-workshop'], 'publish' => true]);
	$visual = Media::factory()->for($course, 'mediable')->create(['file' => 'subd.jpg', 'alt' => null]);

	$this->get('/de/angebote/kurse/rhino-subd-workshop')->assertOk()->assertSee('alt="Rhino SubD Workshop"', false);

	$visual->update(['alt' => 'Rhinoceros Logo für den Rhino SubD Workshop']);

	$this->get('/de/angebote/kurse/rhino-subd-workshop')->assertOk()->assertSee('alt="Rhinoceros Logo für den Rhino SubD Workshop"', false);
});
