<?php

declare(strict_types=1);

namespace App\Swops\Domain;

/**
 * Map a manufacturer name to the supplier path (ruling R23). Port of `builder/supplier_paths.py`.
 */
final class SupplierPath
{
	private const PREFIXES = [
		['comline', ['chaos', 'maxon']],
		['elis', ['mcneel']],
		['epic', ['epic']],
		['avangate', ['act-3d', 'lumion', 'luxion']],
	];

	public static function forManufacturer(?string $name): ?string
	{
		if ($name === null) {
			return null;
		}
		$m = mb_strtolower(trim($name));
		foreach (self::PREFIXES as [$path, $prefixes]) {
			foreach ($prefixes as $prefix) {
				if (str_starts_with($m, $prefix)) {
					return $path;
				}
			}
		}

		return 'direct';
	}
}
