<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
	protected static ?string $password;

	/** @return array<string, mixed> */
	public function definition(): array
	{
		return [
			'first_name' => fake()->firstName(),
			'last_name' => fake()->lastName(),
			'email' => fake()->unique()->safeEmail(),
			'email_verified_at' => now(),
			'password' => static::$password ??= Hash::make('password'),
			'remember_token' => Str::random(10),
		];
	}

	public function unverified(): static
	{
		return $this->state(fn (array $attributes) => [
			'email_verified_at' => null,
		]);
	}

	/** The base32 secret [[withTwoFactor]] sets; a test reads the current code off it. */
	public const TWO_FACTOR_SECRET = 'JBSWY3DPEHPK3PXP';

	/** @var list<string> */
	public const RECOVERY_CODES = ['recovery-one-111', 'recovery-two-222'];

	/** A second factor set up and confirmed (TASK-9), encrypted as Fortify stores it. */
	public function withTwoFactor(): static
	{
		return $this->state(fn (array $attributes) => [
			'two_factor_secret' => Fortify::currentEncrypter()->encrypt(self::TWO_FACTOR_SECRET),
			'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(self::RECOVERY_CODES)),
			'two_factor_confirmed_at' => now(),
		]);
	}

	public function admin(): static
	{
		return $this->withRole(Role::Admin);
	}

	public function expert(): static
	{
		return $this->withRole(Role::Expert);
	}

	/**
	 * Roles live in a pivot, so they are attached once the user exists.
	 * Chainable — `User::factory()->admin()->expert()` is a real combination,
	 * and one that exists in production.
	 */
	private function withRole(Role $role): static
	{
		return $this->afterCreating(function (User $user) use ($role): void {
			DB::table('role_user')->insertOrIgnore([
				'user_id' => $user->id,
				'role' => $role->value,
			]);
		});
	}
}
