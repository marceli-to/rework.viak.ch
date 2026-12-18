<?php

declare(strict_types=1);

namespace App\Swops\Elis;

use App\Swops\Orders\OrderView;

/**
 * Who eLIS delivers to: the `toCustomer` of `POST /orders`. The one place that decides it.
 *
 * The address is the order's licence delivery address (*Lizenzen an*); the names, company and
 * country are those of the invoice address given with the order, else the account's. **When the
 * licences go to another address than the buyer's, eLIS so files the buyer's name under the
 * recipient's address: question 6 of `.rework/20-elis.md`, to settle in the sandbox.** The
 * language is German (the site has no other); whether eLIS then writes its mail in German is to
 * see there too.
 */
final class Customer
{
	/** @return array<string, string> `email` always; an empty value is left out */
	public static function for(OrderView $o): array
	{
		$address = (array) ($o->order()->invoice_address ?? []);
		$user = $o->order()->user;
		$pick = fn (string $key): string => trim((string) (($address !== [] ? $address[$key] ?? null : $user?->{$key}) ?? ''));

		return array_filter([
			'email' => (string) $o->deliveryEmail(),
			'firstName' => $pick('first_name'),
			'lastName' => $pick('last_name'),
			'companyName' => $pick('company'),
			'countryId' => $pick('country_code'),
			'preferredLanguageId' => 'de',
		], fn (string $value) => $value !== '');
	}
}
