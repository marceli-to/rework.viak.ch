<?php

declare(strict_types=1);

use App\Models\Course;
use App\Models\Event;
use App\Models\User;

/**
 * The basket's two public endpoints, sixty a minute each ([[21-security]],
 * 2026-12-18). A spot check found them open to everyone with no limit at all,
 * and the basket asks for its price on every change, signed in or not.
 *
 * The limiter is `basket`, in [[AppServiceProvider]]: counted per endpoint,
 * per address for a guest and per account when signed in, and refused in
 * German, since the basket prints the refusal as it comes.
 */
beforeEach(function () {
	$this->event = Event::factory()->for(Course::factory()->create(['fee' => '499.00']))->create();
	$this->basket = ['items' => [['event' => $this->event->uuid]]];
});

it('prices sixty baskets a minute for one address and refuses the next, in German', function () {
	foreach (range(1, 59) as $call) {
		$this->postJson('/api/basket/price', $this->basket)->assertOk();
	}

	$this->postJson('/api/basket/price', $this->basket)
		->assertOk()
		->assertHeader('X-RateLimit-Limit', 60)
		->assertHeader('X-RateLimit-Remaining', 0);

	$this->postJson('/api/basket/price', $this->basket)
		->assertStatus(429)
		->assertHeader('Retry-After')
		->assertExactJson(['message' => 'Zu viele Anfragen in kurzer Zeit. Bitte versuche es in einer Minute nochmals.']);
});

it('recommends sixty times a minute for one address and refuses the next', function () {
	foreach (range(1, 60) as $call) {
		$this->postJson('/api/basket/recommendations', $this->basket)->assertOk();
	}

	$this->postJson('/api/basket/recommendations', $this->basket)
		->assertStatus(429)
		->assertJsonPath('message', 'Zu viele Anfragen in kurzer Zeit. Bitte versuche es in einer Minute nochmals.');
});

/**
 * Each change to the basket asks both, so one counter for the two would have
 * halved the allowance. And the plain `throttle:60,1` shares its counter with
 * every route that uses the plain form, the site search among them.
 */
it('counts the two endpoints apart, and apart from the search', function () {
	foreach (range(1, 60) as $call) {
		$this->postJson('/api/basket/price', $this->basket)->assertOk();
	}

	$this->postJson('/api/basket/price', $this->basket)->assertStatus(429);
	$this->postJson('/api/basket/recommendations', $this->basket)->assertOk();
	$this->getJson('/api/search?q=rhino')->assertOk();
});

it('counts a guest by address: another address still has its sixty', function () {
	foreach (range(1, 60) as $call) {
		$this->postJson('/api/basket/price', $this->basket)->assertOk();
	}

	$this->postJson('/api/basket/price', $this->basket)->assertStatus(429);

	$this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
		->postJson('/api/basket/price', $this->basket)
		->assertOk();
});

/** A school's network is one address: a signed-in customer is not held to what the room used. */
it('counts a signed-in customer by account, not by the address they share', function () {
	foreach (range(1, 60) as $call) {
		$this->postJson('/api/basket/price', $this->basket)->assertOk();
	}

	$this->postJson('/api/basket/price', $this->basket)->assertStatus(429);

	$customer = User::factory()->create(['email_verified_at' => now()]);

	foreach (range(1, 60) as $call) {
		$this->actingAs($customer)->postJson('/api/basket/price', $this->basket)->assertOk();
	}

	$this->actingAs($customer)->postJson('/api/basket/price', $this->basket)->assertStatus(429);

	$this->actingAs(User::factory()->create())->postJson('/api/basket/price', $this->basket)->assertOk();
});

it('gives the allowance back after the minute', function () {
	foreach (range(1, 60) as $call) {
		$this->postJson('/api/basket/price', $this->basket)->assertOk();
	}

	$this->postJson('/api/basket/price', $this->basket)->assertStatus(429);

	$this->travel(61)->seconds();

	$this->postJson('/api/basket/price', $this->basket)->assertOk();
});

/** A basket nobody can price is still a call: the limit is on asking, not on being answered. */
it('counts a call that fails validation as well', function () {
	foreach (range(1, 60) as $call) {
		$this->postJson('/api/basket/price', [])->assertStatus(422);
	}

	$this->postJson('/api/basket/price', $this->basket)->assertStatus(429);
});
