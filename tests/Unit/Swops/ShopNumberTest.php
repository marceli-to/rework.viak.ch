<?php

declare(strict_types=1);

use App\Swops\Domain\ShopNumber;

it('normalizes and pads', function () {
	expect(ShopNumber::normalize('013101'))->toBe(13101)
		->and(ShopNumber::normalize(13101))->toBe(13101)
		->and(ShopNumber::pad(13101))->toBe('013101');
});

it('finds a digit-bounded token with leading zeros', function () {
	expect(ShopNumber::tokenIn(13101, 'Bestellung13101'))->toBeTrue()
		->and(ShopNumber::tokenIn(13101, 'Bestellung 013101'))->toBeTrue()
		->and(ShopNumber::tokenIn(13101, 'Auftrag 130101'))->toBeFalse()
		->and(ShopNumber::tokenIn(13101, '131012'))->toBeFalse();
});

it('finds a letter-or-digit-bounded token', function () {
	expect(ShopNumber::namedIn(13101, 'Nr. 013101.'))->toBeTrue()
		->and(ShopNumber::namedIn(13101, 'A13101'))->toBeFalse();
});
