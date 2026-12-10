<?php

declare(strict_types=1);

use App\Swops\Domain\Routing;

it('routes', function () {
	expect(Routing::route(2, 'no_shop_number'))->toBe('ai')
		->and(Routing::route(4, 'no_shop_number'))->toBe('person')
		->and(Routing::route(2, 'not_machine_readable'))->toBe('ai')
		->and(Routing::route(4, 'not_machine_readable'))->toBe('person')
		->and(Routing::route(3, 'not_machine_readable'))->toBe('ai')
		->and(Routing::route(1, 'order_not_found'))->toBe('person')
		->and(Routing::route(3, 'order_not_found'))->toBe('ai')
		->and(Routing::route(0, 'deadline_ordered'))->toBe('ai')
		->and(Routing::route(0, 'deadline_paid'))->toBe('person')
		->and(Routing::route(null, 'human_mail'))->toBe('ai')
		->and(Routing::route(3, 'something_new'))->toBe('person');
});

it('ai routes table', function () {
	$pairs = [];
	foreach ([2, 3] as $rule) {
		foreach (['no_shop_number', 'order_not_found', 'article_unknown', 'lines_ambiguous', 'quantity_mismatch'] as $reason) {
			$pairs[] = [$rule, $reason];
		}
	}
	array_push($pairs, [2, 'not_machine_readable'], [3, 'not_machine_readable'], [0, 'deadline_ordered'], [0, 'deadline_confirmed']);
	expect(Routing::AI_ROUTES)->toEqualCanonicalizing($pairs)
		->and(Routing::route(0, 'ai_no_action'))->toBe('person');
	$others = [Routing::route(1, 'other_supply_path'), Routing::route(4, 'invoice_repeat'), Routing::route(4, 'frozen'),
		Routing::route(1, 'already_ordered'), Routing::route(0, 'deadline_issued'), Routing::route(null, null)];
	expect(array_unique($others))->toBe(['person']);
});
