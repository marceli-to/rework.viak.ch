<?php

declare(strict_types=1);

namespace App\Support\Backups;

use Illuminate\Support\Facades\Storage;
use Spatie\Backup\Config\Config;
use Spatie\Backup\Events\BackupManifestWasCreated;

/**
 * Makes the backups' folder on each destination before the first zip goes
 * there ([[21-security]], *The nightly backup*).
 *
 * Before it copies, spatie lists that folder to see whether the disk answers
 * (`BackupDestination::isReachable`). A local disk lists a missing folder as
 * empty; the Google Drive adapter throws *File not found*
 * (`GoogleDriveAdapter::toVirtualPath`, read 2026-12-19), so the very first
 * backup would fail as "could not connect". Making the folder is a no-op once
 * it exists (`createDirectory` looks first).
 *
 * On `BackupManifestWasCreated`, inside the run's `try`: a disk that cannot be
 * reached fails the backup here, mailed, before the zip is built.
 */
final class CreateBackupFolder
{
	public function handle(BackupManifestWasCreated $event): void
	{
		$config = app(Config::class)->backup;

		foreach ($config->destination->disks as $disk) {
			Storage::disk($disk)->makeDirectory($config->name);
		}
	}
}
