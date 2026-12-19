<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One line of the Studenten list, as legacy's shows it: name and city, the
 * address to write to, the number to call ([[07-dashboard]]).
 *
 * @mixin User
 */
class CustomerRowResource extends JsonResource
{
	public function toArray(Request $request): array
	{
		return [
			'uuid' => $this->uuid,
			'name' => $this->name,
			'city' => $this->city,
			'email' => $this->email,
			'phone' => $this->phone,
			/*
			 * For an account holding Admin, whether it has a second factor
			 * (TASK-9, [[21-security]]); null for everyone else, whom the
			 * list marks with nothing. `holds_admin` is the index's subquery.
			 */
			'two_factor' => $this->holds_admin ? $this->hasTwoFactor() : null,
		];
	}
}
