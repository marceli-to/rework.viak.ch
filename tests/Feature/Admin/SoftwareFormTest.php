<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Course;
use App\Models\LicenceProduct;
use App\Models\Software;
use App\Models\User;

/**
 * *Software bearbeiten* — `/api/admin/software` ([[05-licences]]): a
 * software's page, the form the *Software* list's pencil opens.
 */
beforeEach(function () {
	$this->admin = User::factory()->admin()->create(['email_verified_at' => now()]);
});

function softwarePayload(array $overrides = []): array
{
	return [
		'title' => 'Rhinoceros',
		'short_description' => '<p>Rhino ist das Werkzeug.</p>',
		'full_description' => '<p>Präzision statt Polygone.</p>',
		'categories' => [],
		'publish' => true,
		'featured' => true,
		'seo_description' => 'Rhino-Lizenzen und Kurse',
		'seo_tags' => '',
		...$overrides,
	];
}

it('keeps the software form to admins', function () {
	$software = Software::create(['title' => ['de' => 'Rhinoceros']]);

	$this->actingAs(User::factory()->expert()->create())->getJson("/api/admin/software/{$software->uuid}")->assertForbidden();
	$this->actingAs(User::factory()->expert()->create())->postJson('/api/admin/software', softwarePayload())->assertForbidden();
});

it('makes the slug once, from the title, through any door', function () {
	$named = Software::create(['title' => ['de' => 'HDR Light Studio']]);
	expect($named->getTranslation('slug', 'de'))->toBe('hdr-light-studio');

	$uuid = $this->actingAs($this->admin)->postJson('/api/admin/software', softwarePayload(['title' => 'V-Ray']))
		->assertCreated()
		->assertJsonPath('data.url', '/de/angebote/v-ray')
		->json('data.uuid');

	$this->putJson("/api/admin/software/{$uuid}", softwarePayload(['title' => 'V-Ray 7']))
		->assertJsonPath('data.title', 'V-Ray 7')
		->assertJsonPath('data.url', '/de/angebote/v-ray');
});

it('saves the record and its categories, and leaves its pages\' texts alone', function () {
	$software = Software::create([
		'title' => ['de' => 'Rhinoceros', 'en' => 'Rhinoceros'], 'subtitle' => ['de' => 'Alt', 'en' => 'Freeform'],
		'information' => ['de' => '<p>Info</p>'], 'full_description' => ['de' => '<p>Bleibt.</p>'],
		'seo_description' => ['de' => 'Bleibt auch'],
	]);
	$category = Category::create(['title' => ['de' => 'Architektur'], 'order' => 1, 'publish' => true]);

	$this->actingAs($this->admin)
		->putJson("/api/admin/software/{$software->uuid}", softwarePayload(['categories' => [$category->uuid]]))
		->assertOk()
		->assertJsonPath('data.categories', [$category->uuid]);

	$software->refresh();
	expect($software->featured)->toBeTrue()
		->and($software->getTranslation('subtitle', 'en'))->toBe('Freeform')
		// Off the form since 2026-11-09: a save leaves what it holds.
		->and($software->getTranslation('subtitle', 'de'))->toBe('Alt')
		->and($software->getTranslation('information', 'de'))->toBe('<p>Info</p>')
		// The pages have their own forms since 2026-11-17: sent here, ignored.
		->and($software->getTranslation('full_description', 'de'))->toBe('<p>Bleibt.</p>')
		->and($software->getTranslation('seo_description', 'de'))->toBe('Bleibt auch');
});

it('saves the Angebot page with its SEO, and only that page', function () {
	$software = Software::create(['title' => ['de' => 'Rhinoceros'], 'full_description' => ['de' => '<p>Bleibt.</p>']]);

	$this->actingAs($this->admin)->putJson("/api/admin/software/{$software->uuid}/seite/angebot", [
		'short_description' => '<p>Rhino ist das Werkzeug.</p>',
		'seo_description' => 'Rhino-Lizenzen und Kurse',
		'full_description' => '<p>Nicht von hier.</p>',
	])->assertOk()
		->assertJsonPath('data.seo_description', 'Rhino-Lizenzen und Kurse')
		->assertJsonPath('data.short_description', '<p>Rhino ist das Werkzeug.</p>');

	expect($software->refresh()->getTranslation('full_description', 'de'))->toBe('<p>Bleibt.</p>');
});

it('saves the licence page and the Was ist page from their own forms', function () {
	$software = Software::create(['title' => ['de' => 'Rhinoceros']]);

	$this->actingAs($this->admin)->putJson("/api/admin/software/{$software->uuid}/seite/lizenzen", [
		'licences_lead' => ' Rhino Lizenzen für Teams ', 'requirements' => '<p>Windows</p>', 'licences_quote' => '',
	])->assertOk()->assertJsonPath('data.licences_lead', 'Rhino Lizenzen für Teams');

	$this->putJson("/api/admin/software/{$software->uuid}/seite/was-ist", ['full_description' => '<p>Ein CAD.</p>'])
		->assertOk()
		->assertJsonPath('data.licences_lead', 'Rhino Lizenzen für Teams');

	$this->putJson("/api/admin/software/{$software->uuid}/seite/impressum", [])->assertNotFound();
	$this->actingAs(User::factory()->expert()->create())
		->putJson("/api/admin/software/{$software->uuid}/seite/was-ist", ['full_description' => ''])->assertForbidden();
});

it('saves the titles and the description for search from the pages\' forms (#87)', function () {
	$software = Software::create(['title' => ['de' => 'Rhinoceros']]);
	$this->actingAs($this->admin);

	$this->putJson("/api/admin/software/{$software->uuid}/seite/lizenzen", [
		'licences_seo_title' => ' Rhino 8 kaufen ', 'licences_seo_description' => 'Vom offiziellen Schweizer Reseller.',
	])->assertOk()
		->assertJsonPath('data.licences_seo_title', 'Rhino 8 kaufen')
		->assertJsonPath('data.licences_seo_description', 'Vom offiziellen Schweizer Reseller.');

	$this->putJson("/api/admin/software/{$software->uuid}/seite/angebot", ['seo_title' => 'Rhinoceros 8: Lizenzen und Kurse'])
		->assertOk()
		->assertJsonPath('data.seo_title', 'Rhinoceros 8: Lizenzen und Kurse')
		->assertJsonPath('data.licences_seo_title', 'Rhino 8 kaufen');

	// Emptied, the page writes its own again.
	$this->putJson("/api/admin/software/{$software->uuid}/seite/lizenzen", ['licences_seo_title' => ''])->assertOk();
	expect($software->refresh()->getTranslation('licences_seo_title', 'de', false))->toBe('');
});

it('refuses a name another software has, whatever its case', function () {
	Software::create(['title' => ['de' => 'Rhinoceros']]);

	$this->actingAs($this->admin)->postJson('/api/admin/software', softwarePayload(['title' => 'rhinoceros ']))
		->assertJsonValidationErrors(['title' => 'Diese Bezeichnung gibt es schon.']);
});

it('deletes a software only while nothing uses it', function () {
	$used = Software::create(['title' => ['de' => 'V-Ray']]);
	LicenceProduct::factory()->create(['software_id' => $used->id]);
	$taught = Software::create(['title' => ['de' => 'SketchUp']]);
	Course::factory()->create()->software()->attach($taught);
	$free = Software::create(['title' => ['de' => 'Godot']]);

	$this->actingAs($this->admin)->deleteJson("/api/admin/software/{$used->uuid}")->assertStatus(422);
	$this->deleteJson("/api/admin/software/{$taught->uuid}")->assertStatus(422);
	$this->deleteJson("/api/admin/software/{$free->uuid}")->assertNoContent();

	expect(Software::find($free->id))->toBeNull();
});

it('hands out the software form and its pages\' forms', function () {
	$this->actingAs($this->admin)->getJson('/api/admin/forms/software')
		->assertOk()
		->assertJsonPath('data.fields.0.name', 'title');

	$this->getJson('/api/admin/forms/software-angebot')->assertOk()->assertJsonPath('data.fields.0.name', 'subtitle');
	$this->getJson('/api/admin/forms/software-was-ist')->assertOk()->assertJsonPath('data.defaults', ['about_title' => '', 'about_subtitle' => '', 'full_description' => '']);
	$this->getJson('/api/admin/forms/software-lizenzen')->assertOk()->assertJsonPath('data.fields.0.name', 'licences_title');
});

/** The Angebot page's new texts (#70, [[14-angebote]] *The website texts*). */
it('saves the new texts in the Angebot page form, German only, empty as nothing', function () {
	$software = Software::create(['title' => ['de' => 'Rhinoceros'], 'full_description' => ['de' => '<p>Präzision.</p>'], 'quote' => ['en' => 'English stays']]);

	$this->actingAs($this->admin)->putJson("/api/admin/software/{$software->uuid}/seite/angebot", softwarePayload([
		'audiences' => '  Architektur- & Ingenieurbüros, Yachtdesign ',
		'intro' => 'Die Visualisierungs-Akademie bietet Schulungen und Lizenzen an:',
		'courses_intro' => 'Lerne Rhino in der Praxis.',
		'licences_intro' => '',
		'quote' => 'Die passende Software und das Wissen.',
	]))->assertOk()
		->assertJsonPath('data.audiences', 'Architektur- & Ingenieurbüros, Yachtdesign')
		->assertJsonPath('data.licences_intro', '');

	$software->refresh();

	expect($software->getTranslation('courses_intro', 'de'))->toBe('Lerne Rhino in der Praxis.')
		->and($software->getTranslation('licences_intro', 'de', false))->toBe('')
		->and($software->getTranslation('quote', 'en'))->toBe('English stays');
});

/** *Seite ansehen* under a page form's buttons: only while that page opens (Marcel, 2026-11-17). */
it('hands out a page\'s address to look at only while the page is on the site', function () {
	$software = Software::create(['title' => ['de' => 'Rhinoceros'], 'full_description' => ['de' => '<p>Ein CAD.</p>']]);
	$show = fn () => $this->actingAs($this->admin)->getJson("/api/admin/software/{$software->uuid}")->json('data');

	// Unpublished: no page, though it has an address.
	expect($show())->toMatchArray(['url' => '/de/angebote/rhinoceros', 'live_url' => null, 'about_url' => null, 'licences_url' => null]);

	// Published, but nothing to offer yet: still not on the site.
	$software->update(['publish' => true]);
	expect($show()['live_url'])->toBeNull();

	// A published course puts it on the site; no listed licence, so no licence page.
	Course::factory()->create(['publish' => true])->software()->attach($software);
	expect($show())->toMatchArray([
		'live_url' => '/de/angebote/rhinoceros',
		'about_url' => '/de/angebote/rhinoceros/was-ist-rhinoceros',
		'licences_url' => null,
	]);

	// «Was ist …?» without a text has no page.
	$software->update(['full_description' => ['de' => null]]);
	expect($show()['about_url'])->toBeNull();
});

it('saves each page\'s title and subtitle from its own form, empty as nothing (Oliver, 2026-12-14)', function () {
	$software = Software::create(['title' => ['de' => 'Rhinoceros']]);
	$this->actingAs($this->admin);

	$this->putJson("/api/admin/software/{$software->uuid}/seite/angebot", ['subtitle' => ' Freiformen mit Präzision. '])
		->assertOk()->assertJsonPath('data.subtitle', 'Freiformen mit Präzision.');
	$this->putJson("/api/admin/software/{$software->uuid}/seite/lizenzen", ['licences_title' => 'Rhino kaufen', 'licences_subtitle' => ''])
		->assertOk()->assertJsonPath('data.licences_title', 'Rhino kaufen');
	$this->putJson("/api/admin/software/{$software->uuid}/seite/was-ist", ['about_title' => '', 'about_subtitle' => 'Die CAD-Software.'])
		->assertOk()->assertJsonPath('data.about_subtitle', 'Die CAD-Software.');

	$software->refresh();
	expect($software->getTranslation('licences_subtitle', 'de', false))->toBe('')
		->and($software->getTranslation('about_title', 'de', false))->toBe('')
		->and($software->getTranslation('subtitle', 'de'))->toBe('Freiformen mit Präzision.')
		->and($software->getTranslation('title', 'de'))->toBe('Rhinoceros');
});
