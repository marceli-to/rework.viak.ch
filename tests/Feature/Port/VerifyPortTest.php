<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\Media;
use Illuminate\Support\Facades\DB;

/** `port:verify` ([[VerifyPort]], `.rework/Deploy.md`). */
it('passes when every polymorphic row has its owner', function () {
	$event = Event::factory()->create();
	Media::factory()->create(['mediable_type' => Event::class, 'mediable_id' => $event->id]);

	$this->artisan('port:verify')->assertSuccessful();
});

it('fails on a row whose owner is gone, and on a type that is no model', function () {
	Media::factory()->create(['mediable_type' => Event::class, 'mediable_id' => 999999]);

	$this->artisan('port:verify')->assertFailed();

	Media::query()->delete();
	Media::factory()->create(['mediable_type' => 'App\\Models\\Hero', 'mediable_id' => 1]);

	$this->artisan('port:verify')->assertFailed();
});

/** The search index's fixed pages are `page`, no model, on purpose (rehearsal 2026-12-14). */
it('leaves the search index alone', function () {
	$this->artisan('search:rebuild')->assertSuccessful();

	expect(DB::table('search_entries')->where('searchable_type', 'page')->exists())->toBeTrue();

	$this->artisan('port:verify')->assertSuccessful();
});
