<?php

declare(strict_types=1);

namespace Tests\Feature\Backups\Support;

use Spatie\DbDumper\Compressors\Compressor;

/**
 * `gzip` for a machine that has none (Windows): this PHP, reading the dump
 * from the pipe and writing it gzipped. The same format and the same `.gz`
 * as the server's `gzip`, which is what `config/backup.php` names.
 */
final class PhpGzipCompressor implements Compressor
{
	public function useCommand(): string
	{
		return '"'.PHP_BINARY.'" -r "echo gzencode(stream_get_contents(STDIN));"';
	}

	public function useExtension(): string
	{
		return 'gz';
	}
}
