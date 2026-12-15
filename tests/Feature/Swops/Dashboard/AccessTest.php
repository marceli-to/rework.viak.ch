<?php

declare(strict_types=1);

use App\Models\User;

// The Software Ops dashboard is for admins only, beside the app's own dashboard.

it('sends a guest to the login', function () {
	$this->get('/software-ops')->assertRedirect(route('login'));
});

it('refuses a signed-in user who is no admin', function () {
	$this->actingAs(User::factory()->create(['email_verified_at' => now()]))
		->get('/software-ops')->assertForbidden();
});

it('shows the list to an admin', function () {
	$this->actingAs(User::factory()->admin()->create(['email_verified_at' => now()]))
		->get('/software-ops')
		->assertOk()
		->assertSee('Software Ops')
		->assertSee('<h1>Bestellungen</h1>', false);
});

it('answers 404 for an order Software Ops does not manage', function () {
	$this->actingAs(User::factory()->admin()->create(['email_verified_at' => now()]))
		->get('/software-ops/bestellung/999999')
		->assertNotFound();
});
