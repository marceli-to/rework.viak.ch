<?php

declare(strict_types=1);

use App\Actions\Accounts\RegisterUser;
use App\Actions\Accounts\ResetUserPassword;
use App\Models\Country;
use App\Models\User;
use App\Support\AccountInvite;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * One password rule for every place a password is set
 * ([[AppServiceProvider::passwordRule]], [[21-security]], 2026-12-18): ten
 * characters, and in production not one known from a breach. Until then the
 * five places wrote `min:8` out separately.
 *
 * **Nothing here reaches api.pwnedpasswords.com.** A request no test has an
 * answer for throws. That alone would not show a stray call, though: Laravel's
 * verifier catches what the request throws and lets the password pass. So
 * outside production every request is answered and recorded, and the tests
 * assert that none was sent.
 */
const NINE_CHARACTERS = 'neun-lang';
const TEN_CHARACTERS = 'zehn--lang';

beforeEach(function () {
	Mail::fake();
	Http::preventStrayRequests();
	Country::firstOrCreate(['code' => 'ch'], ['name' => 'Schweiz', 'order' => 1]);
});

function passwordPair(string $password): array
{
	return ['password' => $password, 'password_confirmation' => $password];
}

function registrationWith(string $password): array
{
	return [
		'gender' => 'female', 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'phone' => '+41 44 000 00 00',
		'street' => 'Bahnhofstrasse', 'street_no' => '1', 'zip' => '8001', 'city' => 'Zürich', 'country_code' => 'ch',
		'email' => 'ada@example.test', 'email_confirmation' => 'ada@example.test', 'accept_tos' => '1',
		...passwordPair($password),
	];
}

/**
 * What api.pwnedpasswords.com answers for a hash's first five characters: the
 * rest of every breached hash that starts with them, and how often each was
 * seen. `$password` is among them.
 */
function breachListKnows(string $password, int $seen = 1234): void
{
	$rest = substr(strtoupper(sha1($password)), 5);

	Http::fake(['api.pwnedpasswords.com/*' => Http::response(
		"0018A45C4D1DEF81644B54AB7F969B88D65:3\r\n{$rest}:{$seen}\r\n01330C689E5D64F660D6947A93AD634EF8F:0"
	)]);
}

describe('outside production', function () {
	beforeEach(function () {
		Http::fake();
	});

	it('is ten characters and nothing else', function () {
		expect(strlen(NINE_CHARACTERS))->toBe(9)
			->and(strlen(TEN_CHARACTERS))->toBe(10)
			->and(Password::defaults()->appliedRules())->toMatchArray([
				'min' => 10, 'max' => null, 'mixedCase' => false, 'letters' => false,
				'numbers' => false, 'symbols' => false, 'uncompromised' => false,
			]);
	});

	/*
	 * The five places: nine characters refused, ten taken, and the breach
	 * list never asked.
	 */

	it('holds a registration to it', function () {
		$this->from('/de/registration')->post('/de/registration', registrationWith(NINE_CHARACTERS))
			->assertRedirect('/de/registration')
			->assertSessionHasErrors(['password' => 'Passwort muss mindestens 10 Zeichen lang sein.']);

		expect(User::count())->toBe(0);

		$this->post('/de/registration', registrationWith(TEN_CHARACTERS))->assertSessionHasNoErrors()->assertRedirect('/de');

		expect(Hash::check(TEN_CHARACTERS, User::sole()->password))->toBeTrue();
		Http::assertNothingSent();
	});

	it('holds the reset link to it', function () {
		$user = User::factory()->create(['email' => 'kundin@example.test', 'password' => Hash::make('the-old-password')]);
		$reset = fn (string $password) => $this->post('/password/reset', [
			'token' => PasswordBroker::broker()->createToken($user), 'email' => 'kundin@example.test', ...passwordPair($password),
		]);

		$reset(NINE_CHARACTERS)->assertSessionHasErrors(['password' => 'Passwort muss mindestens 10 Zeichen lang sein.']);

		expect(Hash::check('the-old-password', $user->fresh()->password))->toBeTrue();

		$reset(TEN_CHARACTERS)->assertSessionHasNoErrors();

		expect(Hash::check(TEN_CHARACTERS, $user->fresh()->password))->toBeTrue();
		Http::assertNothingSent();
	});

	it('holds the invitation to it', function () {
		$user = User::factory()->expert()->create(['email_verified_at' => null]);
		$url = AccountInvite::url($user);

		$this->from($url)->post($url, passwordPair(NINE_CHARACTERS))
			->assertSessionHasErrors(['password' => 'Passwort muss mindestens 10 Zeichen lang sein.']);
		$this->assertGuest();

		// Refused, so the link is still good.
		$this->post($url, passwordPair(TEN_CHARACTERS))->assertSessionHasNoErrors()->assertRedirect();

		expect(Hash::check(TEN_CHARACTERS, $user->fresh()->password))->toBeTrue();
		$this->assertAuthenticatedAs($user);
		Http::assertNothingSent();
	});

	/** [[UpdateProfileRequest]] has three doors: the API and the two portals' forms. */
	it('holds the profile to it, through the API and both portals', function (string $door) {
		$user = ($door === 'expert' ? User::factory()->expert() : User::factory())
			->create(['email_verified_at' => now(), 'password' => Hash::make('the-old-password')]);

		$save = function (string $password) use ($door, $user) {
			$form = ['first_name' => 'Ada', 'last_name' => 'Lovelace', 'current_password' => 'the-old-password', ...passwordPair($password)];

			return match ($door) {
				'api' => $this->actingAs($user)->putJson('/api/profile', $form),
				'customer' => $this->actingAs($user)->post('/de/konto/bearbeiten', $form),
				'expert' => $this->actingAs($user)->post('/de/experte/profil/bearbeiten', $form),
			};
		};

		$refused = $save(NINE_CHARACTERS);
		$door === 'api'
			? $refused->assertStatus(422)->assertJsonPath('errors.password.0', 'Passwort muss mindestens 10 Zeichen lang sein.')
			: $refused->assertSessionHasErrors(['password' => 'Passwort muss mindestens 10 Zeichen lang sein.']);

		expect(Hash::check('the-old-password', $user->fresh()->password))->toBeTrue();

		$taken = $save(TEN_CHARACTERS);
		$door === 'api' ? $taken->assertOk() : $taken->assertSessionHasNoErrors()->assertRedirect();

		expect(Hash::check(TEN_CHARACTERS, $user->fresh()->password))->toBeTrue();
		Http::assertNothingSent();
	})->with(['api', 'customer', 'expert']);

	/** The dashboard's own form, whose rules come from [[ProfileSchema]]. */
	it('holds the dashboard profile to it, under the name the form gives the field', function () {
		$admin = User::factory()->admin()->create(['gender' => 'female', 'country_code' => 'ch', 'password' => Hash::make('the-old-password')]);
		$form = $this->actingAs($admin)->getJson('/api/admin/profile')->json('data');

		$this->putJson('/api/admin/profile', [...$form, 'current_password' => 'the-old-password', ...passwordPair(NINE_CHARACTERS)])
			->assertStatus(422)
			->assertJsonPath('errors.password.0', 'Neues Passwort muss mindestens 10 Zeichen lang sein.');

		$this->putJson('/api/admin/profile', [...$form, 'current_password' => 'the-old-password', ...passwordPair(TEN_CHARACTERS)])->assertOk();

		expect(Hash::check(TEN_CHARACTERS, $admin->fresh()->password))->toBeTrue();
		Http::assertNothingSent();
	});

	/**
	 * Three forms state the minimum, and the number is written out in each.
	 * Read from the rule here, so a rule that moves without them fails.
	 */
	it('says the same minimum on every form that states one', function () {
		$min = Password::defaults()->appliedRules()['min'];

		$this->actingAs(User::factory()->create(['email_verified_at' => now(), 'country_code' => 'ch']))
			->get('/de/konto/bearbeiten')->assertOk()->assertSee("min. {$min} Zeichen");

		$this->actingAs(User::factory()->expert()->create(['email_verified_at' => now(), 'country_code' => 'ch']))
			->get('/de/experte/profil/bearbeiten')->assertOk()->assertSee("min. {$min} Zeichen");

		// The dashboard draws what the schema sends. The hint is all it is
		// told of the rule, and it checks nothing itself.
		$fields = $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/forms/profile')->assertOk()->json('data.fields');

		expect(collect($fields)->firstWhere('label', 'Zugangsdaten')['fields'][1])->toBe([
			'type' => 'text', 'name' => 'password', 'label' => 'Neues Passwort',
			'input' => 'password', 'hint' => "Mindestens {$min} Zeichen. Leer lassen, um es zu behalten.",
		]);
	});

	/** Login compares the hash and nothing else: nobody is locked out by a rule that came later. */
	it('still signs in an account whose password is shorter than the rule', function () {
		$user = User::factory()->create(['email' => 'kundin@example.test', 'password' => Hash::make('kurz1234')]);

		$this->post('/login', ['email' => 'kundin@example.test', 'password' => 'kurz1234'])->assertRedirect('/de');

		$this->assertAuthenticatedAs($user);
		Http::assertNothingSent();
	});

	/** And a short password still confirms a change: `current_password` is a hash check too. */
	it('takes a short password as the current one', function () {
		$user = User::factory()->create(['email_verified_at' => now(), 'password' => Hash::make('kurz1234')]);

		$this->actingAs($user)
			->putJson('/api/profile', ['first_name' => 'Ada', 'last_name' => 'Lovelace', 'current_password' => 'kurz1234', ...passwordPair(TEN_CHARACTERS)])
			->assertOk();

		expect(Hash::check(TEN_CHARACTERS, $user->fresh()->password))->toBeTrue();
	});

	/**
	 * `lang/de/validation.php` held *Das Passwort ist falsch.* under
	 * `password`, the old name of the `current_password` rule, so the portal
	 * answered a wrong current password with the bare key,
	 * `validation.current_password`. The key had to become the `Password`
	 * rule's list of messages, and the sentence moved to the name that is read.
	 */
	it('says a wrong current password in German', function () {
		$user = User::factory()->create(['email_verified_at' => now(), 'password' => Hash::make('the-old-password')]);

		$this->actingAs($user)
			->post('/de/konto/bearbeiten', ['first_name' => 'Ada', 'last_name' => 'Lovelace', 'current_password' => 'falsch', ...passwordPair(TEN_CHARACTERS)])
			->assertSessionHasErrors(['current_password' => 'Das Passwort ist falsch.']);
	});
});

/*
 * On the rule and the actions, not through a form: a production request in a
 * test stops at CSRF first, as `ContactFormTest` notes.
 */
describe('in production', function () {
	beforeEach(function () {
		$this->app->detectEnvironment(fn () => 'production');
	});

	it('asks the breach list, with five characters of the hash and nothing else', function () {
		breachListKnows('ein-bekanntes-passwort');

		expect(Password::defaults()->appliedRules())->toMatchArray(['min' => 10, 'uncompromised' => true]);

		$check = Validator::make(passwordPair('ein-bekanntes-passwort'), ['password' => ['required', 'string', 'confirmed', Password::defaults()]]);

		expect($check->fails())->toBeTrue()
			->and($check->errors()->all())->toBe(['Dieses Passwort ist in einem bekannten Datenleck aufgetaucht. Bitte wähle ein anderes.']);

		$hash = strtoupper(sha1('ein-bekanntes-passwort'));

		Http::assertSentCount(1);
		Http::assertSent(fn (Request $request) => $request->url() === 'https://api.pwnedpasswords.com/range/'.substr($hash, 0, 5)
			&& $request->method() === 'GET'
			&& $request->body() === ''
			&& $request->hasHeader('Add-Padding', 'true'));
	});

	it('takes a password the breach list does not know', function () {
		breachListKnows('ein-anderes-passwort');

		expect(Validator::make(passwordPair('niemand-kennt-dieses'), ['password' => ['confirmed', Password::defaults()]])->passes())->toBeTrue();

		Http::assertSentCount(1);
	});

	/** The length comes first: a password that is too short is never asked about. */
	it('does not ask about a password that is too short', function () {
		Http::fake();

		$check = Validator::make(passwordPair(NINE_CHARACTERS), ['password' => ['confirmed', Password::defaults()]]);

		expect($check->errors()->all())->toBe(['Passwort muss mindestens 10 Zeichen lang sein.']);
		Http::assertNothingSent();
	});

	it('refuses a breached password where one is set', function () {
		breachListKnows('ein-bekanntes-passwort', seen: 1);
		$message = 'Dieses Passwort ist in einem bekannten Datenleck aufgetaucht. Bitte wähle ein anderes.';

		expect(fn () => app(RegisterUser::class)->register(registrationWith('ein-bekanntes-passwort')))
			->toThrow(fn (ValidationException $e) => expect($e->errors())->toBe(['password' => [$message]]));

		$user = User::factory()->create(['password' => Hash::make('the-old-password')]);

		expect(fn () => app(ResetUserPassword::class)->reset($user, passwordPair('ein-bekanntes-passwort')))
			->toThrow(fn (ValidationException $e) => expect($e->errors())->toBe(['password' => [$message]]));

		expect(User::count())->toBe(1)
			->and(Hash::check('the-old-password', $user->fresh()->password))->toBeTrue();
	});

	/**
	 * An outage there must not close registration here: Laravel's verifier
	 * reports what went wrong and lets the password pass.
	 */
	it('lets the password pass when the breach list cannot be reached, and reports it', function () {
		Exceptions::fake();
		Http::fake(['api.pwnedpasswords.com/*' => Http::failedConnection()]);

		expect(Validator::make(passwordPair('ein-bekanntes-passwort'), ['password' => ['confirmed', Password::defaults()]])->passes())->toBeTrue();

		Exceptions::assertReported(ConnectionException::class);
	});

	it('lets the password pass when the breach list answers with an error', function () {
		Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 503)]);

		expect(Validator::make(passwordPair('ein-bekanntes-passwort'), ['password' => ['confirmed', Password::defaults()]])->passes())->toBeTrue();

		Http::assertSentCount(1);
	});

	/** Laravel waits 30 seconds for it by default, longer than anyone waits on a form. */
	it('waits five seconds for the breach list, not thirty', function () {
		$timeout = fn () => (new ReflectionProperty(app(UncompromisedVerifier::class), 'timeout'))->getValue(app(UncompromisedVerifier::class));

		expect($timeout())->toBe(5);

		// The validator's provider is deferred and binds its own verifier
		// when it loads: still five after it has.
		Validator::make([], [])->passes();

		expect($timeout())->toBe(5);
	});
});
