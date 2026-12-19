<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Support\Home;
use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

/**
 * Where a login lands ([[08-accounts]]).
 *
 * Fortify's own sends everyone to `config('fortify.home')`. This keeps
 * `intended()` — which is what carries a guest back to the checkout step they
 * were bounced off — and makes the fallback depend on who signed in rather than
 * on one path for all three roles. [[Home]] has the reasoning.
 */
class LoginResponse implements LoginResponseContract
{
	public function toResponse($request): RedirectResponse
	{
		/*
		 * **An admin whose role rests** goes to the page that says so and mails
		 * the setup link, whatever they came for ([[TwoFactorSetupController]]):
		 * the page they were bounced off would only refuse them.
		 */
		if ($request->user()->adminRightsRest()) {
			$request->session()->forget('url.intended');

			return redirect()->route('two-factor.required');
		}

		return redirect()->intended(Home::for($request->user()));
	}
}
