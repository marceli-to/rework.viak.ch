<?php

declare(strict_types=1);

use App\Actions\Accounts\RegisterUser;
use App\Models\Country;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Twenty registrations an hour from one address ([[RegisterUser]],
 * [[21-security]], 2026-12-18). Registration had no limit of its own.
 *
 * **Only an account that was made counts**: a form sent back for a typo uses
 * nothing up, so a class signing up from one school network is not locked out
 * by its own mistakes. The twenty-first is told so on the form, in German,
 * and is not shown a 429 page.
 */
beforeEach(function () {
	Mail::fake();
	Country::firstOrCreate(['code' => 'ch'], ['name' => 'Schweiz', 'order' => 1]);
});

function signUpForm(int $number, array $overrides = []): array
{
	return [
		'gender' => 'female',
		'first_name' => 'Ada',
		'last_name' => 'Lovelace',
		'phone' => '+41 44 000 00 00',
		'street' => 'Bahnhofstrasse',
		'street_no' => '1',
		'zip' => '8001',
		'city' => 'Zürich',
		'country_code' => 'ch',
		'email' => "ada{$number}@example.test",
		'email_confirmation' => "ada{$number}@example.test",
		'password' => 'a-long-enough-password',
		'password_confirmation' => 'a-long-enough-password',
		'accept_tos' => '1',
		...$overrides,
	];
}

/** `$count` people sign up one after the other, each from a browser of their own. */
function signUp(int $count, int $from = 1): void
{
	foreach (range($from, $from + $count - 1) as $number) {
		test()->post('/de/registration', signUpForm($number))->assertSessionHasNoErrors()->assertRedirect('/de');

		// Registering signs the person in, and the form is for guests.
		auth()->logout();
	}
}

it('takes twenty registrations an hour from one address and refuses the next on the form, in German', function () {
	signUp(20);

	expect(User::count())->toBe(20);

	$this->from('/de/registration')
		->post('/de/registration', signUpForm(21))
		->assertRedirect('/de/registration')
		->assertSessionHasErrors(['registration' => 'Von diesem Internetanschluss wurden in der letzten Stunde zu viele Konten eröffnet. Bitte versuche es später nochmals oder melde dich bei uns.'])
		// What was typed is kept, the password as ever not.
		->assertSessionHasInput('email', 'ada21@example.test')
		->assertSessionMissing('_old_input.password');

	expect(User::count())->toBe(20)
		->and(User::where('email', 'ada21@example.test')->exists())->toBeFalse();
	$this->assertGuest();
});

it('says so above the button, where the form shows what belongs to no field', function () {
	signUp(20);

	$this->from('/de/registration')
		->followingRedirects()
		->post('/de/registration', signUpForm(21))
		->assertOk()
		->assertSeeInOrder([RegisterUser::TOO_MANY, 'type="submit"'], false);

	$this->get('/de/registration')->assertDontSee(RegisterUser::TOO_MANY);
});

it('answers a client that asked for JSON with the same sentence', function () {
	signUp(20);

	$this->postJson('/de/registration', signUpForm(21))
		->assertStatus(422)
		->assertJsonPath('errors.registration.0', RegisterUser::TOO_MANY);

	expect(User::count())->toBe(20);
});

it('counts by address: another address is not affected', function () {
	signUp(20);

	$this->post('/de/registration', signUpForm(21))->assertSessionHasErrors('registration');

	$this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
		->post('/de/registration', signUpForm(21))
		->assertSessionHasNoErrors()
		->assertRedirect('/de');

	expect(User::where('email', 'ada21@example.test')->exists())->toBeTrue();
});

/**
 * Thirty forms sent back, more than the whole allowance: a mistyped
 * confirmation, a password too short, an address already taken. None of them
 * made an account, so the twenty are all still there.
 */
it('does not count a form that was sent back', function () {
	User::factory()->create(['email' => 'taken@example.test']);

	foreach (range(1, 10) as $attempt) {
		$this->post('/de/registration', signUpForm(1, ['email_confirmation' => 'adda@example.test']))->assertSessionHasErrors('email');
		$this->post('/de/registration', signUpForm(1, ['password' => 'zu-kurz', 'password_confirmation' => 'zu-kurz']))->assertSessionHasErrors('password');
		$this->post('/de/registration', signUpForm(1, ['email' => 'taken@example.test', 'email_confirmation' => 'taken@example.test']))->assertSessionHasErrors('email');
	}

	signUp(20);

	$this->post('/de/registration', signUpForm(21))->assertSessionHasErrors('registration');

	// Twenty, and the one that was there.
	expect(User::count())->toBe(21);
});

it('gives the allowance back after the hour', function () {
	signUp(20);

	$this->travel(59)->minutes();
	$this->post('/de/registration', signUpForm(21))->assertSessionHasErrors('registration');

	$this->travel(2)->minutes();
	signUp(20, from: 21);

	expect(User::count())->toBe(40);
});

/**
 * An account an admin makes in the dashboard is not a registration
 * ([[CreateAccount]]): the office enters a class by hand from the same
 * address the class would have used.
 */
it('leaves an admin creating customers alone', function () {
	signUp(20);

	$admin = User::factory()->admin()->create(['email_verified_at' => now()]);

	foreach (range(1, 3) as $number) {
		$this->actingAs($admin)->postJson('/api/admin/customers', [
			'gender' => 'female', 'first_name' => 'Anna', 'last_name' => 'Muster', 'company' => '',
			'email' => "anna{$number}@example.test", 'phone' => '044 123 45 67', 'street' => 'Bahnhofstrasse', 'street_no' => '1',
			'zip' => '8001', 'city' => 'Zürich', 'country' => 'ch', 'subscribe_newsletter' => false, 'roles' => [], 'addresses' => [],
		])->assertCreated();
	}
});

/**
 * `scenario:play` registers its students through `register()`, which is the
 * registration without the count ([[Stage]]): the console is always
 * 127.0.0.1, and a morning of scenarios would have used the hour up.
 */
it('does not count a registration made from the console', function () {
	foreach (range(1, 21) as $number) {
		app(RegisterUser::class)->register(signUpForm($number));
	}

	expect(User::count())->toBe(21);

	// And the visitor's allowance is untouched by them.
	signUp(20, from: 22);
});
