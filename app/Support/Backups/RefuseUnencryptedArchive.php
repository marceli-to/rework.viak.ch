<?php

declare(strict_types=1);

namespace App\Support\Backups;

use RuntimeException;
use Spatie\Backup\Config\Config;
use Spatie\Backup\Events\BackupZipWasCreated;
use ZipArchive;

/**
 * **No backup leaves the server unencrypted** ([[21-security]], *The nightly
 * backup*). The archive holds every customer with address and password hash.
 *
 * spatie encrypts only when it has a password, and its `aes256` quietly means
 * no encryption on a PHP whose libzip lacks AES (`Encryption::algorithm()`
 * returns null). Both would upload a readable archive without a word. So this
 * looks at what was actually written: every file in the zip must be AES-256,
 * or the run stops before anything is copied to a disk.
 *
 * It listens to `BackupZipWasCreated`, which spatie fires inside the run's
 * `try` before the copy (`BackupJob::createZipContainingEveryFileInManifest`):
 * the exception becomes a failed backup, the temporary directory is deleted
 * and the failure is mailed. Read 2026-12-19, spatie/laravel-backup 10.3.
 */
final class RefuseUnencryptedArchive
{
	public function handle(BackupZipWasCreated $event): void
	{
		if ((string) app(Config::class)->backup->password === '') {
			throw new RuntimeException('BACKUP_ARCHIVE_PASSWORD is not set. The backup is not encrypted and is not copied anywhere.');
		}

		// Not defined on a PHP whose libzip cannot encrypt, and naming it there would
		// be an Error, which spatie does not catch and so would not mail.
		if (! defined(ZipArchive::class.'::EM_AES_256')) {
			throw new RuntimeException('This PHP cannot write AES-256 zips (libzip without encryption). The backup is not copied anywhere.');
		}

		$zip = new ZipArchive;

		if ($zip->open($event->pathToZip, ZipArchive::RDONLY) !== true) {
			throw new RuntimeException('The backup archive cannot be opened to check its encryption.');
		}

		try {
			for ($index = 0; $index < $zip->numFiles; $index++) {
				$entry = (array) $zip->statIndex($index);
				$name = (string) ($entry['name'] ?? '');

				// A folder holds no data and is never encrypted.
				if (str_ends_with($name, '/')) {
					continue;
				}

				if (($entry['encryption_method'] ?? ZipArchive::EM_NONE) !== ZipArchive::EM_AES_256) {
					throw new RuntimeException("The backup archive is not encrypted with AES-256 ({$name}). It is not copied anywhere.");
				}
			}
		} finally {
			$zip->close();
		}
	}
}
