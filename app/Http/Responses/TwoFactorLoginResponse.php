<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Support\TrustedBrowsers;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * After a correct code at sign-in ([[21-security]], *Two-factor for admins*):
 * **the browser is trusted for 30 days** ([[TrustedBrowsers]]), then on to
 * where a password sign-in lands ([[LoginResponse]]). Always, without a box to
 * tick: decided so (Christoph, 2026-12-19), and the profile forgets a browser
 * that should not be.
 */
class TwoFactorLoginResponse implements TwoFactorLoginResponseContract
{
	public function toResponse($request): Response
	{
		$cookie = TrustedBrowsers::trust($request, $request->user());

		$response = $request->wantsJson()
			? new JsonResponse('', 204)
			: app(LoginResponse::class)->toResponse($request);

		return $response->withCookie($cookie);
	}
}
