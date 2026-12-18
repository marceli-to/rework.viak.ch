<?php

declare(strict_types=1);

namespace App\Swops\Elis;

/**
 * The settings of the eLIS path (`config('swops.elis')`) read in one place: the mode of the write
 * operation `deliver_elis`, the article table, and whether the real warehouse may be reached at all.
 * No Python counterpart: the reference has no eLIS rule.
 */
final class Elis
{
	/**
	 * The mode follows Software Ops' own (Günes, 2026-12-18), not a setting of its own:
	 *
	 * - `off` while Software Ops is off or no `ELIS_KEY` is set (eLIS lines stay a person's, as
	 *   before). Taking the key away stops eLIS alone and leaves the rest of Software Ops running;
	 * - `approve` while Software Ops runs in shadow, as in phase 1: every delivery by the button;
	 * - `alone` once Software Ops runs `live`: delivered on payment unless the order asks for a person.
	 *
	 * Any mode but `live` asks for the button. `swops.mode` is fixed to `shadow` in phase 1, so
	 * `alone` comes with the phase that brings the live mode, for eLIS and ComLine together. That
	 * departs from hard rule 7 of `operations.md` (a mode per write operation), by Günes' decision.
	 */
	public static function mode(): string
	{
		if (! config('swops.enabled') || blank(config('swops.elis.key'))) {
			return 'off';
		}

		return config('swops.mode') === 'live' ? 'alone' : 'approve';
	}

	public static function on(): bool
	{
		return self::mode() !== 'off';
	}

	/**
	 * The supply paths that are not handed to a person as `other_supply_path`: none and ComLine, and
	 * eLIS while its path is on (then rule 6 has those lines).
	 *
	 * @return list<?string>
	 */
	public static function ownPaths(): array
	{
		return self::on() ? [null, 'comline', 'elis'] : [null, 'comline'];
	}

	/** The eLIS product of one of our articles, null when the table has none (the Lab articles). */
	public static function product(?string $sku): ?string
	{
		$product = $sku === null ? null : config('swops.elis.products')[$sku] ?? null;

		return is_string($product) && $product !== '' ? $product : null;
	}

	/** An EDU or Lab product: a person checks the student status, so it is never delivered alone. */
	public static function personOnly(string $product): bool
	{
		return preg_match('/-(E|LAB)\z/', $product) === 1;
	}

	/**
	 * Whether the real client is bound: in production, or against the sandbox address. Nothing else
	 * reaches eLIS, whatever key a `.env` holds: the production warehouse hands out real licences.
	 */
	public static function real(): bool
	{
		return app()->isProduction() || str_ends_with(rtrim((string) config('swops.elis.url'), '/'), '/sandbox');
	}
}
