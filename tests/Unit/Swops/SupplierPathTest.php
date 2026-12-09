<?php

declare(strict_types=1);

use App\Swops\Domain\SupplierPath;

it('maps a manufacturer to its supplier path', function () {
	expect(SupplierPath::forManufacturer('Chaos'))->toBe('comline')
		->and(SupplierPath::forManufacturer('Maxon'))->toBe('comline')
		->and(SupplierPath::forManufacturer('McNeel'))->toBe('elis')
		->and(SupplierPath::forManufacturer('Epic Games'))->toBe('epic')
		->and(SupplierPath::forManufacturer('Act-3D'))->toBe('avangate')
		->and(SupplierPath::forManufacturer('Lumion'))->toBe('avangate')
		->and(SupplierPath::forManufacturer('Luxion'))->toBe('avangate')
		->and(SupplierPath::forManufacturer('Next Limit'))->toBe('direct')
		->and(SupplierPath::forManufacturer(null))->toBeNull();
});
