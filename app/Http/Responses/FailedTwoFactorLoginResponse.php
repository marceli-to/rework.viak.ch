<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedTwoFactorLoginResponse as FailedTwoFactorLoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

/** Fortify's, in German: the app has no `lang/de.json` for its English keys. */
class FailedTwoFactorLoginResponse implements FailedTwoFactorLoginResponseContract
{
	public function toResponse($request): Response
	{
		[$key, $message] = $request->filled('recovery_code')
			? ['recovery_code', 'Dieser Wiederherstellungscode gilt nicht.']
			: ['code', 'Dieser Code gilt nicht. Gib den aktuellen Code aus Deiner App ein.'];

		if ($request->wantsJson()) {
			throw ValidationException::withMessages([$key => [$message]]);
		}

		return redirect()->route('two-factor.login')->withErrors([$key => $message]);
	}
}
