<?php

declare(strict_types=1);

namespace App\Support\Backups;

use Google\Client;
use Google\Service\Drive;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Filesystem\FilesystemAdapter;
use League\Flysystem\Filesystem;
use Masbug\Flysystem\GoogleDriveAdapter;
use RuntimeException;

/**
 * The disk the nightly backup goes to (`backup-drive`, [[21-security]],
 * *The nightly backup*): a folder in VIAK's shared drive *VIAK Backups*,
 * reached as a Google service account that is a member of that shared drive
 * and of nothing else.
 *
 * **A shared drive, not a folder shared with the account**: a service account
 * has no storage of its own, so a file it uploads into somebody's My Drive
 * fails on quota. In a shared drive the file belongs to the drive.
 *
 * The adapter is masbug/flysystem-google-drive-ext (read 2026-12-19). Three
 * things in it this relies on:
 *
 * - **The upload is chunked.** Above 100 MB it opens a resumable upload and
 *   sends the stream in 100 MB pieces, each a `LimitStream` over the open
 *   file (`GoogleDriveAdapter::upload`, `StreamableUpload::nextChunk`), and
 *   Guzzle streams a body over 1 MB to curl rather than building a string.
 *   The archive is about 800 MB and the CLI has 256 MB; spatie hands it over
 *   as an open file (`BackupDestination::write`, `writeStream`).
 * - **Shared drives**: `setTeamDriveId` adds `supportsAllDrives` to every
 *   call and `corpora=drive`, `driveId`, `includeItemsFromAllDrives` to the
 *   listings. With a folder id as `sharedFolderId` the root stays that
 *   folder; without one the drive's own id is its root folder.
 * - **Nothing goes out while the disk is built**, so a misconfigured disk
 *   fails here, with a sentence, and spatie mails it as a failed backup.
 *
 * Deleting moves a file to the shared drive's trash (the adapter's default),
 * where Google keeps it 30 days: a cleanup that went wrong, or someone with
 * the key, cannot destroy a backup at once.
 */
final class GoogleDriveDisk
{
	/**
	 * Per request, of which the longest is one 100 MB piece of the upload: a
	 * stalled connection would otherwise hold the run, and its lock, for hours.
	 */
	private const TIMEOUT_SECONDS = 900;

	/** @param array<string, mixed> $config the disk's entry in `config/filesystems.php` */
	public static function make(array $config): FilesystemAdapter
	{
		$keyPath = (string) ($config['key_path'] ?? '');
		$driveId = (string) ($config['shared_drive_id'] ?? '');
		$folderId = (string) ($config['folder_id'] ?? '');

		if ($driveId === '') {
			throw new RuntimeException('The backup disk has no shared drive: GOOGLE_BACKUP_SHARED_DRIVE_ID is not set.');
		}

		if ($keyPath === '' || ! is_file($keyPath) || ! is_readable($keyPath)) {
			throw new RuntimeException("The backup disk has no service-account key: no readable file at {$keyPath} (GOOGLE_BACKUP_KEY_PATH).");
		}

		$key = json_decode((string) file_get_contents($keyPath), true);

		if (! is_array($key) || ($key['type'] ?? null) !== 'service_account') {
			throw new RuntimeException("The file at {$keyPath} is not a Google service-account key (GOOGLE_BACKUP_KEY_PATH).");
		}

		$client = new Client;
		$client->setAuthConfig($key);
		// The whole Drive scope: the narrower `drive.file` sees only files this
		// app created, and the folder was made by a person. What the account can
		// reach at all is decided by its membership, one shared drive.
		$client->setScopes([Drive::DRIVE]);
		// Google's own default client, plus the timeouts.
		$client->setHttpClient(new GuzzleClient([
			'base_uri' => $client->getConfig('base_path'),
			'http_errors' => false,
			'connect_timeout' => 15,
			'timeout' => self::TIMEOUT_SECONDS,
		]));

		$adapter = new GoogleDriveAdapter(new Drive($client), null, [
			'sharedFolderId' => $folderId !== '' ? $folderId : $driveId,
		]);
		$adapter->setTeamDriveId($driveId);

		return new FilesystemAdapter(new Filesystem($adapter), $adapter, $config);
	}
}
