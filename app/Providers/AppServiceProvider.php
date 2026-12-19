<?php

namespace App\Providers;

use App\Support\Accounting\AccountingSystem;
use App\Support\Accounting\FakeAccountingSystem;
use App\Support\Accounting\RunMyAccounts;
use App\Support\Backups\CreateBackupFolder;
use App\Support\Backups\GoogleDriveDisk;
use App\Support\Backups\RefuseUnencryptedArchive;
use App\Support\Mcp\McpAccess;
use App\Support\Newsletter\FakeNewsletterList;
use App\Support\Newsletter\Mailchimp;
use App\Support\Newsletter\NewsletterList;
use App\Support\Payments\FakePaymentGateway;
use App\Support\Payments\PaymentGateway;
use App\Support\Payments\StripeGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\NotPwnedVerifier;
use Illuminate\Validation\Rules\Password;
use Laravel\Passport\Passport;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Spatie\Backup\Events\BackupManifestWasCreated;
use Spatie\Backup\Events\BackupZipWasCreated;

class AppServiceProvider extends ServiceProvider
{
	/**
	 * Register any application services.
	 */
	public function register(): void
	{
		$this->registerAccountingSystem();
		$this->registerPaymentGateway();
		$this->registerNewsletterList();
		$this->registerTelescopeLocally();

		// OAuth serves the claude.ai connector only: the authorization-code flow, no device codes ([[17-mcp]]).
		Passport::$deviceCodeGrantEnabled = false;
	}

	/**
	 * Telescope on a laptop and nowhere else ([[TelescopeServiceProvider]]).
	 * `class_exists` because it is a dev dependency: a `--no-dev` install has
	 * no such class, and must not need one.
	 */
	private function registerTelescopeLocally(): void
	{
		if ($this->app->isLocal() && class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
			$this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
			$this->app->register(TelescopeServiceProvider::class);
		}
	}

	/**
	 * Binds the bookkeeping client ([[AccountingSystem]]).
	 *
	 * The fake is the default and the real client is the exception, not the
	 * other way round: **nothing may be posted to VIAK's live accounting from
	 * anywhere but production.** Both conditions are checked here — the
	 * environment and the credentials — so neither a stray key in a local .env
	 * nor a production deploy with an empty config can do the wrong thing
	 * quietly. Missing credentials in production make [[RunMyAccounts]] throw,
	 * which is the correct failure: an invoice the customer has and the books
	 * do not is worse than an error.
	 */
	private function registerAccountingSystem(): void
	{
		$this->app->singleton(AccountingSystem::class, function ($app): AccountingSystem {
			$config = config('services.run_my_accounts');

			if (! $app->isProduction()) {
				return new FakeAccountingSystem;
			}

			return new RunMyAccounts(
				baseUrl: (string) $config['base_url'],
				apiKey: (string) $config['key'],
				createPath: (string) $config['create_path'],
				statusPath: (string) $config['status_path'],
				paymentPath: (string) $config['payment_path'],
				prefix: (string) $config['prefix'],
			);
		});
	}

	/**
	 * Binds the newsletter list ([[NewsletterList]]): Mailchimp in production,
	 * the fake everywhere else, whatever the .env holds. Staging's database
	 * holds real customers, and the list is VIAK's live audience.
	 */
	private function registerNewsletterList(): void
	{
		$this->app->singleton(NewsletterList::class, function ($app): NewsletterList {
			if (! $app->isProduction()) {
				return new FakeNewsletterList;
			}

			return new Mailchimp(
				apiKey: (string) config('services.mailchimp.key'),
				listId: (string) config('services.mailchimp.list_id'),
				tag: (string) config('services.mailchimp.tag'),
			);
		});
	}

	/**
	 * Binds card payment ([[PaymentGateway]]), on the accounting system's
	 * principle: **no real money moves from a prototype.**
	 *
	 * - no key, outside production: the local fake ([[FakePaymentGateway]]);
	 * - a key: Stripe, but a **live** key only in production. A test key
	 *   moves no money, so a laptop may use one to try Stripe's own page;
	 * - production without a key throws, rather than handing out the fake,
	 *   whose *Bezahlen* button would settle invoices for nothing.
	 */
	private function registerPaymentGateway(): void
	{
		$this->app->singleton(PaymentGateway::class, function ($app): PaymentGateway {
			$secret = (string) config('services.stripe.secret');

			if ($secret === '') {
				if ($app->isProduction()) {
					throw new RuntimeException('Stripe is not configured. Refusing to take card payments with the fake.');
				}

				return new FakePaymentGateway;
			}

			if (! $app->isProduction() && ! str_starts_with($secret, 'sk_test_')) {
				throw new RuntimeException('Only a Stripe test key (sk_test_…) may be used outside production.');
			}

			return new StripeGateway(
				$secret,
				(string) config('services.stripe.webhook_secret'),
				(array) config('services.stripe.payment_methods') ?: ['card'],
			);
		});
	}

	/**
	 * Bootstrap any application services.
	 */
	public function boot(): void
	{
		$this->catchMailOutsideProduction();
		$this->passwordRule();
		$this->limitBasket();
		$this->offsiteBackup();

		// A token opens `/mcp` and nothing else ([[McpAccess]]).
		Sanctum::authenticateAccessTokensUsing(
			fn (PersonalAccessToken $token, bool $isValid): bool => McpAccess::admits($token, $isValid, request()),
		);

		// OAuth for the claude.ai connector ([[17-mcp]]). Short-lived access
		// tokens that claude.ai renews; a connection unused for 90 days lapses.
		// The consent screen is ours: Passport ships none.
		Passport::authorizationView('site.auth.oauth-authorize');
		Passport::tokensExpireIn(now()->addHour());
		Passport::refreshTokensExpireIn(now()->addDays(90));
	}

	/**
	 * **Outside production, every mail goes to one address** ([[10-mail]]).
	 *
	 * The ported database holds VIAK's real students and experts, so a
	 * prototype that mails from it would mail VIAK's customers. Same rule as
	 * the accounting system above: mocked until cutover. Legacy had it twice
	 * (`Mail::alwaysTo(env('MAIL_TO'))` and `Tasks/Job` swapping recipients);
	 * here it is once, for mailables and notifications alike, in every process,
	 * the queue worker's included.
	 *
	 * With no `MAIL_CATCH_ALL` set, mail goes to an address under `.test`,
	 * which by definition reaches nobody: forgetting the setting cannot mail a
	 * customer. Locally the mailer points at MailHog as well.
	 */
	private function catchMailOutsideProduction(): void
	{
		if ($this->app->isProduction()) {
			return;
		}

		Mail::alwaysTo(config('mail.catch_all') ?: 'catch-all@viak.test');
	}

	/**
	 * **One password rule, for every place a password is set**
	 * ([[21-security]], [[08-accounts]]): registration, the reset link, the
	 * invite, the portals' profile and the dashboard's. Each asks for
	 * `Password::defaults()`. Until 2026-12-18 the five wrote `min:8` out
	 * separately, with no further check.
	 *
	 * **Ten characters**, and in production **not a password known from a
	 * breach**. `uncompromised()` asks api.pwnedpasswords.com for every breached
	 * hash that starts with the same five characters as the SHA-1 of this one
	 * and compares the rest here, so neither the password nor its whole hash
	 * leaves the server. It runs only once the length passes.
	 *
	 * **When that service cannot be reached the password passes**: Laravel
	 * reports the failure and carries on, so an outage there does not close
	 * registration here. Its own wait is 30 seconds, as long as PHP's default
	 * limit for a whole request and far longer than anyone waits on a form.
	 * Five here.
	 *
	 * **Production only**, read when a rule is asked for: tests and a laptop
	 * never call out. A stored password is never checked against this. Login
	 * compares the hash and nothing else ([[FortifyServiceProvider]]), so an
	 * account with eight characters from before keeps signing in and meets the
	 * rule the next time its password is changed.
	 *
	 * The forms that state the minimum say ten as well: the portals' *min. 10
	 * Zeichen* and [[ProfileSchema]]'s hint. `PasswordRuleTest` reads the
	 * number from the rule and looks for it in all three.
	 */
	private function passwordRule(): void
	{
		Password::defaults(function (): Password {
			$rule = Password::min(10);

			return $this->app->isProduction() ? $rule->uncompromised() : $rule;
		});

		// `extend`, not a binding: the validator's provider is deferred and
		// binds its own verifier when it loads, over anything bound here.
		$this->app->extend(
			UncompromisedVerifier::class,
			fn (UncompromisedVerifier $verifier, $app) => new NotPwnedVerifier($app[HttpFactory::class], 5),
		);
	}

	/**
	 * The nightly backup to Google Drive ([[21-security]], *The nightly
	 * backup*; `config/backup.php`). The `google-drive` disk driver, which the
	 * `backup-drive` disk uses ([[GoogleDriveDisk]]); the backups' folder made
	 * before the first upload looks for it ([[CreateBackupFolder]]); and the
	 * check that stops an archive that is not encrypted before it is copied
	 * anywhere ([[RefuseUnencryptedArchive]]). Always, in every environment: a
	 * backup run by hand on a laptop is held to the same rule.
	 */
	private function offsiteBackup(): void
	{
		Storage::extend('google-drive', fn ($app, array $config) => GoogleDriveDisk::make($config));

		Event::listen(BackupManifestWasCreated::class, CreateBackupFolder::class);
		Event::listen(BackupZipWasCreated::class, RefuseUnencryptedArchive::class);
	}

	/**
	 * Sixty a minute for each of the basket's two public endpoints
	 * (`routes/api.php`, [[21-security]], 2026-12-18), counted per account when
	 * signed in and per address otherwise.
	 *
	 * The basket asks for its price on every change, and once on every page
	 * while it holds something (`resources/js/site/stores/basket.js`), so
	 * sixty is far above one person and still stops a loop.
	 *
	 * **A named limiter rather than `throttle:60,1`**, for two reasons. The
	 * plain form counts every route that uses it in one counter per address, so
	 * the two endpoints and the site search would have spent each other's
	 * allowance: the path is part of the key here. And its refusal is Laravel's
	 * English *Too Many Attempts.*, which the basket prints as it comes: this
	 * one answers in German.
	 */
	private function limitBasket(): void
	{
		RateLimiter::for('basket', fn (Request $request) => Limit::perMinute(60)
			->by($request->path().'|'.($request->user()?->getAuthIdentifier() ?? $request->ip()))
			->response(fn (Request $request, array $headers) => response()->json([
				'message' => 'Zu viele Anfragen in kurzer Zeit. Bitte versuche es in einer Minute nochmals.',
			], 429, $headers)));
	}
}
