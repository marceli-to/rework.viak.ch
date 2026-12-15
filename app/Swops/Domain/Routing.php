<?php

declare(strict_types=1);

namespace App\Swops\Domain;

/**
 * Where a hand-on goes: the AI or a person. Port of `flow/routing.py`.
 *
 * A pair (rule, reason) in `AI_ROUTES` goes to the AI; so does a mail written by a person
 * (`human_mail`). Everything else, including any reason not in the table, goes to a person.
 * Rule 0 is the daily deadline check.
 */
final class Routing
{
	public const AI_ROUTES = [
		[2, 'no_shop_number'], [3, 'no_shop_number'],
		[2, 'order_not_found'], [3, 'order_not_found'],
		[2, 'article_unknown'], [3, 'article_unknown'],
		[2, 'lines_ambiguous'], [3, 'lines_ambiguous'],
		[2, 'quantity_mismatch'], [3, 'quantity_mismatch'],
		[2, 'not_machine_readable'], [3, 'not_machine_readable'],
		[0, 'deadline_ordered'],
		[0, 'deadline_confirmed'],
	];

	/** `'ai'` or `'person'` for a hand-on reason, or a follow-up, of `$rule`. */
	public static function route(?int $rule, ?string $reason): string
	{
		if ($reason === 'human_mail') {
			return 'ai';
		}
		foreach (self::AI_ROUTES as [$r, $why]) {
			if ($r === $rule && $why === $reason) {
				return 'ai';
			}
		}

		return 'person';
	}
}
