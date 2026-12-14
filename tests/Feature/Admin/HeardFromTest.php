<?php

declare(strict_types=1);

use App\Models\User;

/**
 * *Aufmerksam geworden durch* on *Kunden* ([[HeardFromController]]): the answers
 * to the confirmation page's question, counted (Oliver, 2026-12-14).
 */
beforeEach(function () {
	$this->admin = User::factory()->admin()->create(['email_verified_at' => now()]);
});

it('counts every option in VIAK’s order, zeros included', function () {
	User::factory()->count(2)->create(['heard_from' => 'google', 'heard_from_at' => now()]);
	User::factory()->create(['heard_from' => 'instagram', 'heard_from_at' => now()]);
	User::factory()->create();

	$data = $this->actingAs($this->admin)->getJson('/api/admin/customers/heard-from')
		->assertOk()
		->json('data');

	expect($data['total'])->toBe(3)
		->and(collect($data['options'])->pluck('key')->all())->toBe(array_keys(config('tracking.heard_from')))
		->and(collect($data['options'])->firstWhere('key', 'google')['count'])->toBe(2)
		->and(collect($data['options'])->firstWhere('key', 'linkedin')['count'])->toBe(0);
});

it('lists what was typed behind Andere, the same text once', function () {
	User::factory()->create(['heard_from' => 'andere', 'heard_from_other' => 'Youtube']);
	User::factory()->create(['heard_from' => 'andere', 'heard_from_other' => ' youtube ']);
	User::factory()->create(['heard_from' => 'andere', 'heard_from_other' => 'Messe']);

	$other = $this->actingAs($this->admin)->getJson('/api/admin/customers/heard-from')->json('data.other');

	expect($other)->toBe([['text' => 'Youtube', 'count' => 2], ['text' => 'Messe', 'count' => 1]]);
});

it('is the dashboard’s, not a customer’s', function () {
	$this->actingAs(User::factory()->create(['email_verified_at' => now()]))
		->getJson('/api/admin/customers/heard-from')
		->assertForbidden();
});
