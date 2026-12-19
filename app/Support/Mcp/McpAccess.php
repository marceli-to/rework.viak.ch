<?php

declare(strict_types=1);

namespace App\Support\Mcp;

use App\Models\User;
use App\Support\TwoFactor;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\AccessToken;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Who may use a personal access token, and where ([[17-mcp]]).
 *
 * **A token opens the MCP endpoint and nothing else.** `auth:sanctum` guards
 * the whole `/api`, the dashboard's writes included, and Sanctum accepts any
 * valid bearer token there. Until the MCP server, the app issued no tokens, so
 * that never mattered; a token handed to an AI client must not become a key
 * to *Rechnung stornieren*. So Sanctum asks here before it takes one
 * (`Sanctum::authenticateAccessTokensUsing`, in [[AppServiceProvider]]), and
 * the answer is yes only for:
 *
 * - the `mcp` route;
 * - a token carrying the `mcp` ability (every token the dashboard issues);
 * - an admin whose account is not deactivated. Losing the role, or the
 *   account, shuts the token without anyone having to revoke it.
 *
 * The dashboard's own session is untouched: it never goes through a token.
 *
 * **OAuth tokens** (the claude.ai connector, Passport) get the same answer
 * from [[admitsOAuth]]: the `mcp:use` scope instead of the ability, the same
 * admin who is not deactivated. Two-factor sits in front of both since TASK-9:
 * the OAuth consent comes after `/login`, which asks for the code, and a
 * personal token is made only after a code and ends ([[expiresAt]]). An admin
 * whose role rests is no admin here ([[User::adminRightsRest]]).
 * Passport's guard is named on `/mcp` only, so such a token opens nothing else.
 */
class McpAccess
{
	public const ABILITY = 'mcp';

	public const ROUTE = 'mcp';

	public static function admits(PersonalAccessToken $token, bool $isValid, Request $request): bool
	{
		if (! $isValid || ! $request->routeIs(self::ROUTE) || ! $token->can(self::ABILITY)) {
			return false;
		}

		$expiresAt = self::expiresAt($token);

		if ($expiresAt !== null && $expiresAt->isPast()) {
			return false;
		}

		return self::isAdmitted($token->tokenable);
	}

	public static function admitsOAuth(AccessToken $token, ?User $user): bool
	{
		return $token->can(Registrar::OAUTH_SCOPE) && self::isAdmitted($user);
	}

	/**
	 * **When a personal token stops** (TASK-9, [[21-security]]): 90 days
	 * after it was made, a token made since then carrying its own end; one
	 * made before, without an end, 90 days after the switch date. Null while
	 * no date is set: such a token runs as it always did until VIAK names one.
	 */
	public static function expiresAt(PersonalAccessToken $token): ?CarbonInterface
	{
		if ($token->expires_at !== null) {
			return $token->expires_at;
		}

		return TwoFactor::requiredFrom()?->addDays(TwoFactor::TOKEN_DAYS);
	}

	public static function isAdmitted(mixed $user): bool
	{
		return $user instanceof User && $user->isAdmin() && ! $user->isDeactivated();
	}
}
