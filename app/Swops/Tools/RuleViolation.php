<?php

declare(strict_types=1);

namespace App\Swops\Tools;

use RuntimeException;

/**
 * A tool's refusal: a stable code from the contract and a reason. Port of `RuleViolation` in
 * `core/rules.py`. PHP forbids a typed or readonly `$code` on an exception (the inherited
 * `Exception::$code` is untyped), so `$code` is a public untyped property, set once here and
 * always a string; `getCode()` returns the same string.
 */
final class RuleViolation extends RuntimeException
{
	/** @var string */
	public $code;

	public function __construct(string $code, public readonly string $reason)
	{
		parent::__construct("{$code}: {$reason}");
		$this->code = $code;
	}
}
