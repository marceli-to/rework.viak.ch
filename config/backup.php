<?php

use Spatie\Backup\Notifications\Notifiable;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;
use Spatie\Backup\Tasks\Cleanup\Strategies\DefaultStrategy;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes;
use Spatie\DbDumper\Compressors\GzipCompressor;

/*
 * **The nightly backup, off the server** ([[21-security]], *The nightly
 * backup*; [[Deploy]], *Production*). Decided 2026-12-19, the day a look into
 * Plesk found that nothing backed up production's files or database: every
 * night the database and `storage/app` go into one AES-256 zip, and the zip
 * into a folder of VIAK's shared drive *VIAK Data* in Google Drive. Plesk's own backup
 * on the same server is the second layer, for a quick restore, and is set up
 * in the panel.
 *
 * spatie/laravel-backup 10.3, the last release that runs on PHP 8.3 (10.4 asks
 * for 8.4, and the crontab's PHP is 8.3.21). Trimmed to what is used; what is
 * left out takes spatie's default (`Config::fromArray` merges the package's
 * own file under this one).
 *
 * **spatie reads this file on every `artisan` start**, not only for a backup:
 * its commands are built eagerly, and an invalid value (a mail address
 * without `@`) throws there. That would stop the scheduler and with it the
 * queue and every mail. So nothing here may depend on an `.env` value being
 * well formed; see `notifications.mail.to`.
 */

// A placeholder that reaches nobody (`.test`), for a missing or malformed address.
$notify = array_values(array_filter(
	array_map('trim', explode(',', (string) env('BACKUP_NOTIFICATION_MAIL'))),
	fn (string $address): bool => filter_var($address, FILTER_VALIDATE_EMAIL) !== false,
)) ?: ['backups@viak.test'];

return [

	/*
	 * The one switch, off by default. The schedule runs the three commands only
	 * in production and only with this on (`routes/console.php`). Switched on
	 * but without a password or a key file, the nightly run fails and mails
	 * why ([[RefuseUnencryptedArchive]], [[GoogleDriveDisk]]): it never uploads
	 * an archive in the clear, and it does not stay silent.
	 */
	'enabled' => (bool) env('BACKUP_ENABLED', false),

	'backup' => [
		/*
		 * The folder on the disk that holds the zips. Fixed rather than
		 * APP_NAME: the cleanup and the monitor find the backups by it, and a
		 * renamed app would leave every older backup outside both.
		 */
		'name' => 'visualisierungs-akademie',

		'source' => [
			'files' => [
				/*
				 * The uploads and the generated files: images, invoices and
				 * participation confirmations, course documents and message
				 * attachments, content exports. Not the code (it is in git),
				 * not `.env` (kept apart, [[21-security]]), not
				 * `storage/oauth-*.key` nor the logs.
				 */
				'include' => [
					storage_path('app'),
				],

				/*
				 * What can be made again, and spatie's own work folder:
				 *
				 * - `glide-cache`: the resized images, which Glide makes again
				 *   on the first request ([[ImageController]]);
				 * - `dompdf`: dompdf's compiled fonts, made again on the next
				 *   PDF (`config/documents.php`);
				 * - `backup-temp`: where this very zip is being written. spatie
				 *   leaves out its own `temp` folder by itself; the parent is
				 *   named here so nothing it might leave behind is ever packed.
				 */
				'exclude' => [
					storage_path('app/glide-cache'),
					storage_path('app/dompdf'),
					storage_path('app/backup-temp'),
				],

				'follow_links' => false,
				'ignore_unreadable_directories' => false,

				// Names in the zip start at `storage/app/…`, so a restore is
				// unpacking it in the app's folder.
				'relative_path' => base_path(),
			],

			/*
			 * The app's one database. The dump's options are on the connection
			 * (`config/database.php`, `mysql.dump`): one transaction, so it is
			 * consistent without locking the site, and the binary's folder.
			 * utf8mb4 comes from the connection's charset.
			 */
			'databases' => [
				'mysql',
			],
		],

		// Gzip inside the zip: about 14 MB of SQL became 1.4 MB by hand on 2026-12-19.
		'database_dump_compressor' => GzipCompressor::class,
		'database_dump_file_timestamp_format' => null,
		'database_dump_filename_base' => 'database',
		'database_dump_file_extension' => '',

		'destination' => [
			/*
			 * Stored, not compressed: the files are almost all images and PDFs,
			 * which deflate does not make smaller, and the dump is gzipped
			 * already. Compressing 800 MB at level 9 would cost the shared host
			 * minutes of CPU for nothing.
			 */
			'compression_method' => ZipArchive::CM_STORE,
			'compression_level' => 0,
			'filename_prefix' => '',
			'disks' => [
				'backup-drive',
			],
			'continue_on_failure' => false,
		],

		'temporary_directory' => storage_path('app/backup-temp'),

		/*
		 * AES-256, every file. The password is in Passbolt, with the hand-made
		 * backup's ([[21-security]], *The order to act in*). Missing, the run
		 * fails instead of uploading in the clear ([[RefuseUnencryptedArchive]]).
		 * A zip hides the contents, not the file names.
		 */
		'password' => env('BACKUP_ARCHIVE_PASSWORD'),
		'encryption' => 'aes256',

		'tries' => 1,
		'retry_delay' => 0,
	],

	/*
	 * Mail only, and only when something is wrong: a failed backup, a failed
	 * cleanup, a monitor that finds the newest backup too old or the drive too
	 * full. Not on success, which would be a mail every night that nobody
	 * reads; the monitor's silence at 09:15 is the good news. spatie looks the
	 * channels up for each of the six classes, so the quiet three stay listed,
	 * with none.
	 *
	 * The mails are spatie's own, in German (`app.locale` is `de`, and the
	 * package ships `de`). Outside production they go to MAIL_CATCH_ALL like
	 * every mail ([[AppServiceProvider]]).
	 */
	'notifications' => [
		'notifications' => [
			BackupHasFailedNotification::class => ['mail'],
			UnhealthyBackupWasFoundNotification::class => ['mail'],
			CleanupHasFailedNotification::class => ['mail'],
			BackupWasSuccessfulNotification::class => [],
			HealthyBackupWasFoundNotification::class => [],
			CleanupWasSuccessfulNotification::class => [],
		],

		'notifiable' => Notifiable::class,

		'mail' => [
			'to' => $notify,

			'from' => [
				'address' => env('MAIL_FROM_ADDRESS') ?: 'hello@example.com',
				'name' => env('MAIL_FROM_NAME') ?: 'Visualisierungs-Akademie',
			],
		],

		'slack' => [
			'webhook_url' => '',
			'channel' => null,
			'username' => null,
			'icon' => null,
		],
	],

	'log_channel' => null,

	/*
	 * Every morning at 09:15 (`routes/console.php`). The newest backup must be
	 * younger than two days: one night plus slack, because once a year, the
	 * night the clocks go forward, 02:30 does not exist and nothing runs. A
	 * night that fails is mailed by the run itself. Two days still catches a
	 * schedule that stopped running the backup without failing. It does not
	 * catch a scheduler that stopped altogether: the monitor runs from the same
	 * crontab line.
	 *
	 * 20 GB on the drive, the same ceiling as the cleanup's below.
	 */
	'monitor_backups' => [
		[
			'name' => 'visualisierungs-akademie',
			'disks' => ['backup-drive'],
			'health_checks' => [
				MaximumAgeInDays::class => 2,
				MaximumStorageInMegabytes::class => 20000,
			],
		],
	],

	'cleanup' => [
		'strategy' => DefaultStrategy::class,

		/*
		 * **7 daily, 4 weekly, 12 monthly** (Christoph, 2026-12-19), in
		 * spatie's periods, which follow one another back from today:
		 *
		 * - every backup of the last 7 days: one a night, so 7 daily;
		 * - then 0 days of "one a day", which would only repeat that;
		 * - then 4 weeks keeping the newest of each calendar week;
		 * - then 12 months keeping the newest of each calendar month;
		 * - then 0 years: anything older than those 13 months or so goes.
		 *
		 * A period counts calendar weeks and months it touches, so it holds 4
		 * to 5 weekly and 12 to 13 monthly backups, about 25 in all: at 800 MB
		 * each, close to 20 GB.
		 *
		 * The size cap is the last guard, so the drive stays under 20 GB, which
		 * is what the monitor checks: the cleanup runs at 02:00 and the next
		 * backup lands at 02:30, so it keeps a backup's room free and deletes
		 * the oldest until the total is under 19 GB. Once the uploads grow
		 * that far, the oldest monthly backups go first. spatie never deletes
		 * the newest backup.
		 */
		'default_strategy' => [
			'keep_all_backups_for_days' => 7,
			'keep_daily_backups_for_days' => 0,
			'keep_weekly_backups_for_weeks' => 4,
			'keep_monthly_backups_for_months' => 12,
			'keep_yearly_backups_for_years' => 0,
			'delete_oldest_backups_when_using_more_megabytes_than' => 19000,
		],

		'tries' => 1,
		'retry_delay' => 0,
	],

];
