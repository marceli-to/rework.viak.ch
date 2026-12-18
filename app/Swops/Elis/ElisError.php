<?php

declare(strict_types=1);

namespace App\Swops\Elis;

use RuntimeException;

/**
 * A call to eLIS that failed. `$error` is eLIS's own code (`error_data_duplicate_invoice`),
 * `http_<status>` for an answer without a readable code, `unreachable` for no answer at all, or
 * `bad_answer` for one that lacks what was asked for. It never carries the answer's body, a
 * description or a previous exception: a 401 from eLIS repeats the API key it was sent.
 */
final class ElisError extends RuntimeException
{
	public function __construct(public readonly string $error)
	{
		parent::__construct("eLIS: {$error}");
	}

	/** eLIS refused the order because our invoice number is already taken. */
	public function duplicate(): bool
	{
		return $this->error === 'error_data_duplicate_invoice';
	}

	/** The call may have reached eLIS and done its work: nobody knows without looking. */
	public function unknownOutcome(): bool
	{
		return $this->error === 'unreachable' || $this->error === 'bad_answer' || str_starts_with($this->error, 'http_5');
	}
}
