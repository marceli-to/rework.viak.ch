<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Gender;
use App\Enums\Role;
use App\Mail\EmailVerification;
use App\Mail\PasswordReset;
use App\Models\Concerns\HasMedia;
use App\Models\Concerns\HasUuid;
use App\Support\Search\IndexedForSearch;
use App\Support\TrustedBrowsers;
use App\Support\TwoFactor;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Implements `MustVerifyEmail` deliberately ([[08-accounts]]).
 *
 * Legacy carried the column and the trait but never the contract, so nothing
 * enforced it — and `CustomerController::update` changed an address without
 * clearing `email_verified_at`, meaning a brand-new address inherited verified
 * status without ever being proven. 16 of the 578 users are unverified today.
 */
#[Fillable([
	'first_name', 'last_name', 'company', 'email', 'licence_email', 'password',
	'street', 'street_no', 'zip', 'city', 'country_code', 'phone',
	'gender', 'subscribe_newsletter',
])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements MustVerifyEmail
{
	use HasApiTokens;

	/** @use HasFactory<UserFactory> */
	use HasFactory;

	/*
	 * An expert's two portraits — the square teaser on the Experten page and
	 * the 16:9 visual on their own page. The port had written 48 rows against
	 * `User` since 2026-09-18 with no relation to read them back, which
	 * `Open-Questions.md` lists under the unfilled morphs.
	 */
	use HasMedia;
	use HasUuid;

	// An expert's page is in the site search (#56, 2026-11-17); everyone else has no row.
	use IndexedForSearch;
	use Notifiable;
	use SoftDeletes;

	// Fortify's secret, recovery codes and QR code ([[TwoFactor]]); its routes are not used.
	use TwoFactorAuthenticatable;

	/** @var Collection<int, Role>|null */
	private ?Collection $roleNames = null;

	/**
	 * **A new password, or a second factor set up again or removed, forgets
	 * every trusted browser** ([[TrustedBrowsers]]). Here rather than in each
	 * place that changes them (the reset, the profile, the dashboard, the
	 * invite), so no new one can forget to.
	 */
	protected static function booted(): void
	{
		static::updated(function (User $user): void {
			if ($user->wasChanged(['password', 'two_factor_secret', 'two_factor_confirmed_at'])) {
				TrustedBrowsers::forgetAll($user);
			}
		});
	}

	/** @return array<string, string> */
	protected function casts(): array
	{
		return [
			'email_verified_at' => 'datetime',
			'deactivated_at' => 'datetime',
			'heard_from_at' => 'datetime',
			// Where the visit that signed up came from ([[Attribution]]); not fillable.
			'attribution' => 'array',
			'password' => 'hashed',
			'gender' => Gender::class,
			'subscribe_newsletter' => 'boolean',
			'two_factor_confirmed_at' => 'datetime',
		];
	}

	/**
	 * Roles held, as a pivot. Cached per request because authorisation asks
	 * repeatedly and these never change mid-request.
	 *
	 * @return Collection<int, Role>
	 */
	public function roles(): Collection
	{
		return $this->roleNames ??= DB::table('role_user')
			->where('user_id', $this->getKey())
			->pluck('role')
			->map(fn (string $role) => Role::from($role));
	}

	/**
	 * Exactly these roles, no others — the dashboard's *Benutzer-Rollen*.
	 *
	 * @param  array<int, Role>  $roles
	 */
	public function syncRoles(array $roles): void
	{
		DB::transaction(function () use ($roles): void {
			DB::table('role_user')->where('user_id', $this->getKey())->delete();
			DB::table('role_user')->insert(array_map(fn (Role $role) => ['user_id' => $this->getKey(), 'role' => $role->value], $roles));
		});

		$this->roleNames = null;
	}

	/**
	 * VIAK's own *Bestätigung Anmeldung* instead of Laravel's stock mail
	 * ([[EmailVerification]], [[10-mail]]). Called on registration and when an
	 * address changes ([[UpdateProfile]]).
	 */
	public function sendEmailVerificationNotification(): void
	{
		Mail::to($this)->send(new EmailVerification($this));
	}

	/** *Passwort zurücksetzen* in German, not Laravel's English stock ([[PasswordReset]]). */
	public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
	{
		Mail::to($this)->send(new PasswordReset($this, $token));
	}

	/**
	 * What the role **grants**. Holding Admin grants nothing while it rests
	 * ([[adminRightsRest]]), and every check of the admin's rights comes
	 * through here: `role:admin` ([[EnsureUserHasRole]]), [[isAdmin]], [[Home]],
	 * the policies and [[McpAccess]]. What a person *holds*, for the
	 * *Benutzer-Rollen* form and the lists, is [[holdsRole]].
	 */
	public function hasRole(Role $role): bool
	{
		if ($role === Role::Admin && $this->adminRightsRest()) {
			return false;
		}

		return $this->holdsRole($role);
	}

	/** Whether the pivot has the role, granted or resting. */
	public function holdsRole(Role $role): bool
	{
		return $this->roles()->contains($role);
	}

	/** A second factor set up and confirmed by a first code ([[TwoFactor]]). */
	public function hasTwoFactor(): bool
	{
		return ! empty($this->two_factor_secret) && $this->two_factor_confirmed_at !== null;
	}

	/**
	 * **The admin role rests**: held, from the switch date on, by an account
	 * without a second factor ([[21-security]], *Two-factor for admins*). The
	 * role stays in the pivot and comes back the moment a factor is confirmed;
	 * nobody has to give it back. Decided over sending such an admin to set it
	 * up (Christoph, 2026-12-19): whoever knows the password of an admin
	 * nobody uses would set up their own app first.
	 */
	public function adminRightsRest(): bool
	{
		return $this->holdsRole(Role::Admin) && TwoFactor::required() && ! $this->hasTwoFactor();
	}

	/** @return HasMany<TrustedBrowser, $this> */
	public function trustedBrowsers(): HasMany
	{
		return $this->hasMany(TrustedBrowser::class);
	}

	/**
	 * Display name. Legacy stored the surname in a column called `name`,
	 * which made `$user->name` mean one thing on User and another on every
	 * other model. The columns are `first_name` and `last_name` now; this
	 * composes them for the one job the old column actually did.
	 */
	protected function name(): Attribute
	{
		return Attribute::get(fn (): string => trim("{$this->first_name} {$this->last_name}"));
	}

	public function country(): BelongsTo
	{
		return $this->belongsTo(Country::class, 'country_code', 'code');
	}

	/** Alternate invoice addresses — an employer paying, usually. */
	public function addresses(): HasMany
	{
		return $this->hasMany(UserAddress::class);
	}

	/** Where licences go (#46): the address given, else the account's own. */
	public function licenceEmail(): string
	{
		return $this->licence_email ?: (string) $this->email;
	}

	/** Licences bought, or entered for them by VIAK ([[05-licences]]). */
	public function licenceOrders(): HasMany
	{
		return $this->hasMany(LicenceOrder::class);
	}

	public function bookings(): HasMany
	{
		return $this->hasMany(Booking::class);
	}

	public function expertProfile(): HasOne
	{
		return $this->hasOne(ExpertProfile::class);
	}

	/** Generated PDFs — invoices and participation confirmations. */
	public function documents(): HasMany
	{
		return $this->hasMany(UserDocument::class);
	}

	public function checkouts(): HasMany
	{
		return $this->hasMany(Checkout::class);
	}

	/**
	 * Saved courses. 17 rows in three years across the whole site, which sets
	 * the budget rather than the question: a pivot, two methods and a star on
	 * a course card — no facade, no Action layer, no dashboard screen
	 * ([[06-bookings]]).
	 */
	public function bookmarks(): BelongsToMany
	{
		return $this->belongsToMany(Event::class, 'bookmarks')->withTimestamps();
	}

	public function hasBookmarked(Event $event): bool
	{
		return $this->bookmarks()->whereKey($event->getKey())->exists();
	}

	/**
	 * Saving an event you have already booked is noise, so booking clears it.
	 * Legacy did the same thing from inside `Booking::create()`; this keeps the
	 * behaviour and gives it a name.
	 */
	public function forgetBookmark(Event $event): void
	{
		$this->bookmarks()->detach($event->getKey());
	}

	/** Course dates this user teaches. Only experts and admins have any. */
	public function eventsAsExpert(): BelongsToMany
	{
		return $this->belongsToMany(Event::class, 'event_expert');
	}

	/**
	 * The Experten page, exactly as the legacy `ExpertController` builds it:
	 * the role, both flags, ordered by hand. Holding the role is necessary but
	 * not sufficient — 17 people have a bio and 10 are listed.
	 */
	public function scopePubliclyListedExperts(Builder $query): void
	{
		$query
			->join('expert_profiles', 'expert_profiles.user_id', '=', 'users.id')
			->whereIn('users.id', fn ($q) => $q->select('user_id')->from('role_user')->where('role', Role::Expert->value))
			->where('expert_profiles.publish', true)
			->where('expert_profiles.visible', true)
			->orderBy('expert_profiles.order')
			->select('users.*');
	}

	/** Everyone holding `$role` — the dashboard's Experten list, a course date's experts. */
	public function scopeWithRole(Builder $query, Role $role): void
	{
		$query->whereIn('users.id', fn ($q) => $q->select('user_id')->from('role_user')->where('role', $role->value));
	}

	/**
	 * Does anything on record point at this person — a date they taught, a
	 * booking, an invoice, a document, a message, a checkout? Then they are
	 * deactivated, never deleted (#16, [[07-dashboard]]): all of it has to
	 * keep pointing at a real person. The tables restrict the delete anyway;
	 * this asks first, so the dashboard can say why.
	 */
	public function hasHistory(): bool
	{
		return $this->eventsAsExpert()->exists()
			|| collect(['bookings', 'invoices', 'user_documents', 'messages', 'checkouts'])
				->contains(fn (string $table) => DB::table($table)->where('user_id', $this->getKey())->exists());
	}

	/**
	 * Deactivated, never deleted (#16): cannot sign in, and a session already
	 * open is ended on its next request ([[SignOutDeactivated]]).
	 */
	public function isDeactivated(): bool
	{
		return $this->deactivated_at !== null;
	}

	public function isAdmin(): bool
	{
		return $this->hasRole(Role::Admin);
	}

	/**
	 * Teaches courses. Holding the role is necessary but not sufficient for
	 * appearing on the public Experten page — that also needs the publish and
	 * visible flags, as it does today.
	 */
	public function isExpert(): bool
	{
		return $this->hasRole(Role::Expert);
	}

	/**
	 * The customer's own address, as the checkout prints it under
	 * *Kursteilnehmer* — legacy's `getAddressAttribute()`, as lines rather than
	 * as an HTML string with `<br>` in it ([[UserAddress]]).
	 *
	 * @return array<int, string>
	 */
	public function addressLines(): array
	{
		return array_values(array_filter([
			$this->company,
			trim("{$this->first_name} {$this->last_name}"),
			trim("{$this->street} {$this->street_no}"),
			trim("{$this->zip} {$this->city}"),
		], 'filled'));
	}
}
