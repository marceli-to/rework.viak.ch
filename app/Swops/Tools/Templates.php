<?php

declare(strict_types=1);

namespace App\Swops\Tools;

use InvalidArgumentException;

/**
 * The fixed mail texts in `app/Swops/Templates`, byte-for-byte copies of `core/templates/*.txt`
 * (UTF-8, LF), except the signature line, which is `{{signature}}` (`SWOPS_SIGNATURE`) so no name
 * sits in the repo. Port of `_template` in `core/tools.py`.
 */
final class Templates
{
	/** `$name` without `.txt`, e.g. `comline_order`. */
	public static function get(string $name): string
	{
		$path = dirname(__DIR__)."/Templates/{$name}.txt";
		if (preg_match('/\A[a-z_]+\z/', $name) !== 1 || ! is_file($path)) {
			throw new InvalidArgumentException("no such template: {$name}");
		}

		return (string) file_get_contents($path);
	}
}
