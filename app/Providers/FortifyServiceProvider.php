<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Accounts\ChallengeUnlessTrusted;
use App\Actions\Accounts\RegisterUser;
use App\Actions\Accounts\ResetUserPassword;
use App\Http\Middleware\SignOutDeactivated;
use App\Http\Responses\FailedTwoFactorLoginResponse;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\RegisterResponse;
use App\Http\Responses\TwoFactorLoginResponse;
use App\Models\User;
use App\Support\Home;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Actions\CanonicalizeUsername;
use Laravel\Fortify\Actions\EnsureLoginIsNotThrottled;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Contracts\FailedTwoFactorLoginResponse as FailedTwoFactorLoginResponseContract;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Fortify;

/**
 * Fortify's screens ([[08-accounts]]).
 *
 * Fortify ships the routes and the logic and **no views at all** — until this
 * provider binds them, `GET /login` is a 500. Which is what it was: the package
 * was installed with chunk 08 and the screens were left to the frontend phase.
 *
 * The views are Blade under `site/auth/`, on the public layout, because that is
 * where they are on the live site — login is not part of the dashboard SPA.
 */
class FortifyServiceProvider extends ServiceProvider
{
	public function boot(): void
	{
		Fortify::loginView(fn () => view('site.auth.login'));
		Fortify::requestPasswordResetLinkView(fn () => view('site.auth.forgot-password'));
		Fortify::resetPasswordView(fn (Request $request) => view('site.auth.reset-password', ['request' => $request]));
		Fortify::verifyEmailView(fn () => view('site.auth.verify-email'));
		Fortify::registerView(fn () => view('site.auth.register'));
		Fortify::twoFactorChallengeView(fn () => view('site.auth.two-factor-challenge'));

		Fortify::createUsersUsing(RegisterUser::class);
		Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

		/*
		 * Fortify's own check, plus one: **a deactivated account does not sign
		 * in** (#16, [[07-dashboard]]). Said only after the password matched,
		 * so it tells nobody but the owner that the account exists.
		 */
		Fortify::authenticateUsing(function (Request $request): ?User {
			$user = User::query()->where(Fortify::username(), $request->input(Fortify::username()))->first();

			if (! $user || ! Hash::check((string) $request->input('password'), $user->password)) {
				return null;
			}

			if ($user->isDeactivated()) {
				throw ValidationException::withMessages([Fortify::username() => SignOutDeactivated::MESSAGE]);
			}

			return $user;
		});

		$this->app->singleton(LoginResponseContract::class, LoginResponse::class);
		$this->app->singleton(RegisterResponseContract::class, RegisterResponse::class);
		$this->app->singleton(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);
		$this->app->singleton(FailedTwoFactorLoginResponseContract::class, FailedTwoFactorLoginResponse::class);

		/*
		 * **The login pipeline, with the two-factor step in it** ([[TwoFactor]],
		 * [[21-security]], *Two-factor for admins*). Fortify's own list, in its
		 * order, with [[ChallengeUnlessTrusted]] where its two-factor step would
		 * be. Fortify adds that step only with its two-factor feature on, and
		 * the feature stays off: it would also register `/user/two-factor-*`,
		 * which set up a second factor behind the password alone.
		 */
		Fortify::authenticateThrough(fn (Request $request) => array_filter([
			config('fortify.limiters.login') ? null : EnsureLoginIsNotThrottled::class,
			config('fortify.lowercase_usernames') ? CanonicalizeUsername::class : null,
			ChallengeUnlessTrusted::class,
			AttemptToAuthenticate::class,
			PrepareAuthenticatedSession::class,
		]));

		/*
		 * **The `guest` middleware ignores `fortify.home`.** It looks for a route
		 * named `dashboard`, and this app has one — the SPA shell — so an
		 * already-signed-in student who opened `/login` was redirected into the
		 * admin dashboard. [[Home]] decides it by role instead.
		 */
		RedirectIfAuthenticated::redirectUsing(fn (Request $request) => Home::for($request->user()));

		/*
		 * Legacy has no rate limiting on login at all. Fortify's default is five
		 * a minute per email **and** IP, which is the one place this rebuild
		 * takes a default over parity: a login form without it is a password
		 * spray away from an account, and `08-accounts.md` already has one
		 * account-takeover finding on the live site.
		 *
		 * **The sixth attempt sees the form again**, its email kept and
		 * `auth.throttle` under it, not Laravel's bare 429 page (2026-10-21).
		 * The `Retry-After` header carries the seconds. A JSON request keeps the
		 * 429.
		 */
		RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
			->by(Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip()))
			->response(function (Request $request, array $headers) {
				$message = __('auth.throttle', ['seconds' => $headers['Retry-After'] ?? 60]);

				if ($request->expectsJson()) {
					return response()->json(['message' => $message], 429, $headers);
				}

				return back()->withErrors([Fortify::username() => $message])->onlyInput(Fortify::username());
			}));

		/*
		 * **The code at sign-in: five a minute and thirty an hour, per account**
		 * (the session's `login.id`, which the password step set). Per account
		 * rather than per session, because a new session is one password away.
		 * At thirty an hour, guessing one of the three codes a six-digit app
		 * accepts at a time takes over a year on average.
		 */
		RateLimiter::for('two-factor', fn (Request $request) => [
			Limit::perMinute(5)->by('two-factor:'.$request->session()->get('login.id')),
			Limit::perHour(30)->by('two-factor-hour:'.$request->session()->get('login.id')),
		]);

	}
}
