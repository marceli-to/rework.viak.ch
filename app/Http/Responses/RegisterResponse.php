<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Support\Home;
use App\Support\Tracking;
use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;

/**
 * Where a registration lands ([[08-accounts]]).
 *
 * The same rule as [[LoginResponse]], and `intended()` matters more here: the
 * commonest reason to register at all is that the checkout asked for an account.
 *
 * It is also the one place an account is **made by its owner**, so `sign_up`
 * for Google is stated here ([[Tracking]], [[19-conversion-tracking]]). An
 * account VIAK creates in the dashboard, or an invitation accepted, never
 * passes through it.
 */
class RegisterResponse implements RegisterResponseContract
{
	public function toResponse($request): RedirectResponse
	{
		Tracking::push(['event' => 'sign_up', 'method' => 'email']);

		return redirect()->intended(Home::for($request->user()));
	}
}
