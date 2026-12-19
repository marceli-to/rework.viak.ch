<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

/**
 * Setting a new password from the reset link ([[08-accounts]]).
 *
 * Fortify's `NewPasswordController` resolves this contract, and **nothing bound
 * it**: the link mail and the form both worked, and submitting the form was a
 * 500 (found on go-live night, 2026-12-14). Same rule as signing up.
 */
class ResetUserPassword implements ResetsUserPasswords
{
	/** @param  array<string, mixed>  $input */
	public function reset(User $user, array $input): void
	{
		Validator::make($input, [
			// The one rule every password meets ([[AppServiceProvider::passwordRule]]).
			'password' => ['required', 'string', 'confirmed', Password::defaults()],
		], [
			'password.confirmed' => 'Die beiden Passwörter stimmen nicht überein.',
		])->validate();

		// The model casts `password` to `hashed`.
		$user->forceFill(['password' => $input['password']])->save();
	}
}
