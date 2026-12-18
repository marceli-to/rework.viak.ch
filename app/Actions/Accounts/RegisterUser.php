<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Enums\Gender;
use App\Http\Middleware\SignOutDeactivated;
use App\Models\Country;
use App\Models\User;
use App\Support\Attribution;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/**
 * Signing up ([[08-accounts]]).
 *
 * The replacement for legacy's `StudentRegisterController`, and the field list
 * is legacy's form exactly: salutation, name, company, phone, address, email
 * twice, password twice, the terms, the newsletter. Legacy's *Betriebssystem*
 * is gone, by decision on 2026-10-23.
 *
 * Two things legacy does that are worth keeping, and one that is not:
 *
 * - **The email is typed twice and paste is blocked on the second.** A typo
 *   here is an account nobody can recover, because every reset goes to the
 *   address that was mistyped.
 * - **Accepting the terms is required**, and it is not stored — legacy has no
 *   column for it and neither does this. It gates the form, nothing more.
 * - Legacy signs the new user in **without verifying the address first**, then
 *   mails a verification link that nothing enforces. Here `MustVerifyEmail` is
 *   on the model and Fortify's `verified` middleware is what enforces it.
 */
class RegisterUser implements CreatesNewUsers
{
	/**
	 * **Twenty accounts an hour from one address** ([[21-security]],
	 * 2026-12-18). Registration had no limit of its own, so a script could
	 * fill the customer list and send a verification mail to every address it
	 * made up. Twenty is generous on purpose: a whole class signs up from one
	 * school or company network before a course.
	 */
	public const PER_HOUR = 20;

	/** Said on the form in place of a 429 page, as [[ContactController]] does. */
	public const TOO_MANY = 'Von diesem Internetanschluss wurden in der letzten Stunde zu viele Konten eröffnet. Bitte versuche es später nochmals oder melde dich bei uns.';

	/**
	 * A visitor's registration: Fortify's entry, the only public path that
	 * makes an account, limited per address ([[PER_HOUR]]) and then
	 * [[register]].
	 *
	 * **Only an account that was made counts.** A form sent back for a typo
	 * uses nothing up, or a class of twenty with a few mistyped addresses would
	 * lock itself out before the last one was in. A refused attempt makes no
	 * row and sends no mail, which is what the limit is for. It does still say
	 * whether an address has an account (*schon vergeben*), and this does not
	 * slow that down.
	 *
	 * The limit sits here rather than on Fortify's route so that it holds for
	 * whatever calls the contract: a checkout that registered on the way would
	 * be counted without knowing about it. An account an admin creates
	 * ([[CreateAccount]]) and an invitation accepted ([[InviteController]],
	 * which only sets a password on an account that exists) never come through
	 * here.
	 *
	 * @param  array<string, mixed>  $input
	 */
	public function create(array $input): User
	{
		$key = 'register:'.request()->ip();

		if (RateLimiter::tooManyAttempts($key, self::PER_HOUR)) {
			throw ValidationException::withMessages(['registration' => self::TOO_MANY]);
		}

		$user = $this->register($input);

		RateLimiter::hit($key, 3600);

		return $user;
	}

	/**
	 * The registration itself, with no limit: what [[create]] does once the
	 * address is within its allowance, and what a scenario played from the
	 * console calls ([[Stage]]), which is nobody's visit.
	 *
	 * @param  array<string, mixed>  $input
	 */
	public function register(array $input): User
	{
		Validator::make($input, [
			'gender' => ['required', 'string', 'in:'.implode(',', array_column(Gender::cases(), 'value'))],
			'first_name' => ['required', 'string', 'max:255'],
			'last_name' => ['required', 'string', 'max:255'],
			'company' => ['nullable', 'string', 'max:255'],
			'phone' => ['required', 'string', 'max:30'],
			'street' => ['required', 'string', 'max:255'],
			'street_no' => ['nullable', 'string', 'max:5'],
			'zip' => ['required', 'string', 'max:10'],
			'city' => ['required', 'string', 'max:255'],
			'country_code' => ['required', 'string', 'exists:countries,code'],
			'email' => [
				'bail', 'required', 'string', 'email', 'max:255', 'confirmed',
				// A deactivated account is not reopened by registering again
				// (Marcel, 2026-09-29): the person is told to get in touch and an
				// admin reactivates it. Said before *already taken*, which would
				// only send them to a password reset that cannot sign them in.
				function (string $attribute, mixed $value, Closure $fail): void {
					if (User::query()->where('email', $value)->whereNotNull('deactivated_at')->exists()) {
						$fail(SignOutDeactivated::MESSAGE);
					}
				},
				'unique:users,email',
			],
			// The one rule every password meets ([[AppServiceProvider::passwordRule]]).
			'password' => ['required', 'string', 'confirmed', Password::defaults()],
			'accept_tos' => ['accepted'],
			'subscribe_newsletter' => ['nullable', 'boolean'],
		], [
			'email.confirmed' => 'Die beiden E-Mail-Adressen stimmen nicht überein.',
			'password.confirmed' => 'Die beiden Passwörter stimmen nicht überein.',
			'accept_tos.accepted' => 'Bitte akzeptieren Sie die AGB.',
		])->validate();

		$user = DB::transaction(function () use ($input): User {
			$user = User::create([
				'gender' => Gender::from($input['gender']),
				'first_name' => $input['first_name'],
				'last_name' => $input['last_name'],
				'company' => $input['company'] ?? null,
				'phone' => $input['phone'],
				'street' => $input['street'],
				'street_no' => $input['street_no'] ?? null,
				'zip' => $input['zip'],
				'city' => $input['city'],
				'country_code' => $input['country_code'],
				'email' => $input['email'],
				'password' => Hash::make($input['password']),
				'subscribe_newsletter' => (bool) ($input['subscribe_newsletter'] ?? false),
			]);

			// Where the visit that signed up came from ([[Attribution]]). It
			// outlasts the session: the first booking is often days later, on
			// a visit that came from nowhere.
			if (($attribution = Attribution::current()) !== null) {
				$user->forceFill(['attribution' => $attribution])->save();
			}

			// No role: everyone who signs up is a customer, which every
			// account is (`12-customers.md`). Expert and admin are granted in
			// the dashboard, never claimed at registration.

			return $user;
		});

		app(SyncNewsletter::class)->execute($user);

		return $user;
	}

	/** @return array<string, string> the country list the form offers, code => name */
	public static function countries(): array
	{
		return Country::query()->orderBy('order')->orderBy('name')->pluck('name', 'code')->all();
	}
}
