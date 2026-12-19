<?php

declare(strict_types=1);

namespace App\Support\Backups;

use Composer\CaBundle\CaBundle;
use Google\Client;
use Google\Service\Drive;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Filesystem\FilesystemAdapter;
use League\Flysystem\Filesystem;
use RuntimeException;

/**
 * The disk the nightly backup goes to (`backup-drive`, [[21-security]],
 * *The nightly backup*): a folder in VIAK's shared drive *VIAK Data*, reached
 * as a Google service account that the folder is shared with, and nothing
 * else of the drive (Christoph, 2026-12-19: the drive's `Backups` folder, not
 * a shared drive of its own).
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
 * - **Shared drives**: `enableTeamDriveSupport` adds `supportsAllDrives` to
 *   every call. **With a folder**, the listings ask `corpora=allDrives`, not
 *   `corpora=drive` with the drive's id (`setTeamDriveId`): an account that
 *   is not a member of the drive, only of the folder, may not search the
 *   drive as a whole, and every listing the adapter makes is by parent
 *   (`"…" in parents`), so nothing wider is read. Without a folder the
 *   account is a member of the drive and its id is the root.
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
		// Google's own default client, plus the timeouts and a CA bundle.
		$http = new GuzzleClient([
			'base_uri' => $client->getConfig('base_path'),
			'http_errors' => false,
			'connect_timeout' => 15,
			'timeout' => self::TIMEOUT_SECONDS,
			'verify' => self::caBundle(),
		]);
		$client->setHttpClient($http);

		if ($folderId === '') {
			$adapter = new DriveAdapter(new Drive($client), null, ['sharedFolderId' => $driveId]);
			$adapter->setTeamDriveId($driveId);
		} else {
			$adapter = new DriveAdapter(new Drive($client), null, [
				'sharedFolderId' => $folderId,
				'parameters' => ['files.list' => ['corpora' => 'allDrives', 'includeItemsFromAllDrives' => true]],
			]);
			$adapter->enableTeamDriveSupport();
		}

		$adapter->fetchTokensThrough($http);

		return new FilesystemAdapter(new Filesystem($adapter), $adapter, $config);
	}

	/**
	 * The certificates Google's are checked against. **Production's jailed
	 * shell has none of the system's** (no `/etc/pki/tls`; its curl is built on
	 * NSS, which finds no database either), so the first backup by hand failed
	 * with *certificate verify failed*, 2026-12-19. Stripe's bundle, which the
	 * Run My Accounts commands borrow there ([[Deploy]]), holds twelve roots
	 * and not Google's. composer/ca-bundle answers the system's file where
	 * there is one, else its own copy of Mozilla's list; either way a path, so
	 * the check stays on.
	 */
	private static function caBundle(): string
	{
		return CaBundle::getSystemCaRootBundlePath();
	}
}
