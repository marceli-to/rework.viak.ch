<?php

declare(strict_types=1);

use App\Support\Backups\GoogleDriveDisk;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use Masbug\Flysystem\GoogleDriveAdapter;
use Spatie\Backup\Config\Config as BackupConfig;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes;
use Spatie\DbDumper\Compressors\GzipCompressor;

/**
 * The nightly backup's settings ([[21-security]], *The nightly backup*):
 * what goes in, how it is locked, where it goes, how long it stays, who
 * hears of trouble, and when it runs. The run itself is `BackupRunTest`.
 */

/**
 * A config file read again with the given `.env` values, as the server would
 * read it: the values the suite booted with are the testing ones.
 *
 * @param  array<string, string|null>  $env
 */
$readConfig = function (string $file, array $env): array {
	$previous = [];

	foreach ($env as $key => $value) {
		$previous[$key] = [getenv($key), $_ENV[$key] ?? null, $_SERVER[$key] ?? null];
		$value === null ? putenv($key) : putenv("{$key}={$value}");
		unset($_ENV[$key], $_SERVER[$key]);
	}

	try {
		return require config_path($file);
	} finally {
		foreach ($previous as $key => [$getenv, $envValue, $serverValue]) {
			$getenv === false ? putenv($key) : putenv("{$key}={$getenv}");

			if ($envValue !== null) {
				$_ENV[$key] = $envValue;
			}

			if ($serverValue !== null) {
				$_SERVER[$key] = $serverValue;
			}
		}
	}
};

/** The schedule built again from `routes/console.php`, with the switch as configured now. */
$backupEvents = function (): array {
	app()->forgetInstance(Schedule::class);
	ScheduleFacade::clearResolvedInstance();
	require base_path('routes/console.php');

	return collect(app(Schedule::class)->events())
		->filter(fn (Event $event) => str_contains((string) $event->command, 'backup:'))
		->mapWithKeys(fn (Event $event) => [(string) preg_replace('/^.*\s/', '', (string) $event->command) => $event])
		->all();
};

it('packs the database and storage/app, without what can be made again', function () {
	expect(config('backup.backup.source.databases'))->toBe(['mysql'])
		->and(config('backup.backup.source.files.include'))->toBe([storage_path('app')])
		->and(config('backup.backup.source.files.exclude'))->toBe([
			storage_path('app/glide-cache'),
			storage_path('app/dompdf'),
			storage_path('app/backup-temp'),
		])
		->and(config('backup.backup.temporary_directory'))->toBe(storage_path('app/backup-temp'))
		->and(config('backup.backup.database_dump_compressor'))->toBe(GzipCompressor::class)
		->and(config('database.connections.mysql.dump.use_single_transaction'))->toBeTrue()
		->and(config('database.connections.mysql.charset'))->toBe('utf8mb4');
});

it('finds mysqldump in /usr/bin unless told otherwise', function () use ($readConfig) {
	expect($readConfig('database.php', ['BACKUP_DUMP_BINARY_PATH' => null])['connections']['mysql']['dump']['dump_binary_path'])->toBe('/usr/bin')
		->and($readConfig('database.php', ['BACKUP_DUMP_BINARY_PATH' => 'C:/mysql/bin'])['connections']['mysql']['dump']['dump_binary_path'])->toBe('C:/mysql/bin');
});

it('encrypts the archive with AES-256 and the password from the environment', function () use ($readConfig) {
	$config = $readConfig('backup.php', ['BACKUP_ARCHIVE_PASSWORD' => 'from-the-env']);

	expect($config['backup']['password'])->toBe('from-the-env')
		->and($config['backup']['encryption'])->toBe('aes256')
		->and(BackupConfig::fromArray($config)->backup->encryption->algorithm())->toBe(ZipArchive::EM_AES_256)
		->and($readConfig('backup.php', ['BACKUP_ARCHIVE_PASSWORD' => null])['backup']['password'])->toBeNull();
});

it('sends the zip to the shared drive only', function () {
	expect(config('backup.backup.destination.disks'))->toBe(['backup-drive'])
		->and(config('backup.monitor_backups.0.disks'))->toBe(['backup-drive'])
		->and(config('filesystems.disks.backup-drive.driver'))->toBe('google-drive');
});

/** The key beside the OAuth keys: never in a backup, never under the public link, never in git. */
it('keeps the service-account key in storage/ but outside storage/app', function () use ($readConfig) {
	$path = $readConfig('filesystems.php', ['GOOGLE_BACKUP_KEY_PATH' => null])['disks']['backup-drive']['key_path'];

	expect($path)->toBe(storage_path('google-backup-key.json'))
		->and(str_starts_with($path, storage_path('app')))->toBeFalse()
		->and(file_get_contents(base_path('.gitignore')))->toContain('/storage/google-backup-key.json');
});

it('keeps 7 daily, 4 weekly and 12 monthly backups, under 20 GB', function () {
	expect(config('backup.cleanup.default_strategy'))->toBe([
		'keep_all_backups_for_days' => 7,
		'keep_daily_backups_for_days' => 0,
		'keep_weekly_backups_for_weeks' => 4,
		'keep_monthly_backups_for_months' => 12,
		'keep_yearly_backups_for_years' => 0,
		// a backup's room below the monitor's 20 GB: the cleanup runs before the night's zip lands
		'delete_oldest_backups_when_using_more_megabytes_than' => 19000,
	])->and(config('backup.monitor_backups.0.health_checks'))->toBe([
		MaximumAgeInDays::class => 2,
		MaximumStorageInMegabytes::class => 20000,
	]);
});

it('mails failures and an unhealthy backup, never a success', function () {
	expect(app(BackupConfig::class)->notifications->notifications)->toBe([
		BackupHasFailedNotification::class => ['mail'],
		UnhealthyBackupWasFoundNotification::class => ['mail'],
		CleanupHasFailedNotification::class => ['mail'],
		BackupWasSuccessfulNotification::class => [],
		HealthyBackupWasFoundNotification::class => [],
		CleanupWasSuccessfulNotification::class => [],
	])->and(trans('backup::notifications.backup_failed_subject', ['application_name' => 'X']))
		->toBe('Backup von X konnte nicht erstellt werden');
});

/**
 * spatie builds its commands, and so reads this config, on every `artisan`
 * start: a malformed address there would stop the scheduler, the queue and
 * every mail with it.
 */
it('falls back to an address that reaches nobody rather than break artisan', function (?string $env, array $to) use ($readConfig) {
	$config = $readConfig('backup.php', ['BACKUP_NOTIFICATION_MAIL' => $env]);

	expect($config['notifications']['mail']['to'])->toBe($to)
		->and(BackupConfig::fromArray($config)->notifications->mail->to)->toBe($to);
})->with([
	'unset' => [null, ['backups@viak.test']],
	'malformed' => ['christoph at viak', ['backups@viak.test']],
	'one' => ['ops@viak.ch', ['ops@viak.ch']],
	'two, one malformed' => [' ops@viak.ch, nope ,it@viak.ch', ['ops@viak.ch', 'it@viak.ch']],
]);

it('is off unless switched on', function () use ($readConfig) {
	expect($readConfig('backup.php', ['BACKUP_ENABLED' => null])['enabled'])->toBeFalse()
		->and($readConfig('backup.php', ['BACKUP_ENABLED' => 'true'])['enabled'])->toBeTrue();
});

it('schedules nothing while switched off', function () use ($backupEvents) {
	config(['backup.enabled' => false]);

	expect($backupEvents())->toBe([]);
});

/**
 * Cleanup, run, monitor, in Swiss time, production only; the run in the
 * background so the minute's queue worker is not held up by the upload.
 */
it('cleans at 02:00, backs up at 02:30 and checks at 09:15, in production only', function () use ($backupEvents) {
	config(['backup.enabled' => true]);

	$events = $backupEvents();

	// [cron, without overlapping, in the background]
	expect(array_map(fn (Event $event) => [$event->expression, $event->withoutOverlapping, $event->runInBackground], $events))->toBe([
		'backup:clean' => ['0 2 * * *', true, false],
		'backup:run' => ['30 2 * * *', true, true],
		'backup:monitor' => ['15 9 * * *', true, false],
	]);

	foreach ($events as $event) {
		$zone = $event->timezone instanceof DateTimeZone ? $event->timezone->getName() : (string) $event->timezone;

		expect($zone)->toBe('Europe/Zurich')
			->and($event->environments)->toBe(['production'])
			->and($event->runsInEnvironment('production'))->toBeTrue()
			->and($event->runsInEnvironment('staging'))->toBeFalse()
			->and($event->runsInEnvironment('local'))->toBeFalse()
			// twelve hours, not a day: a run killed with the server must not block the next night
			->and($event->expiresAt)->toBe(720);
	}
});

/** The disk is built without a request to Google, so a mistake is a sentence in the failure mail. */
it('refuses to build the drive without a shared drive or a service-account key', function (array $disk, string $message) {
	$key = tempnam(sys_get_temp_dir(), 'key');
	file_put_contents($key, json_encode(['type' => 'authorized_user', 'client_id' => 'x']));

	$config = array_replace(['driver' => 'google-drive', 'shared_drive_id' => '0AExampleDrive', 'key_path' => $key], $disk);

	try {
		expect(fn () => GoogleDriveDisk::make($config))->toThrow(RuntimeException::class, $message);
	} finally {
		unlink($key);
	}
})->with([
	'no shared drive' => [['shared_drive_id' => null], 'GOOGLE_BACKUP_SHARED_DRIVE_ID is not set'],
	'no key file' => [['key_path' => '/nowhere/google-backup-key.json'], 'no readable file at /nowhere/google-backup-key.json'],
	'a user key, not a service account' => [[], 'is not a Google service-account key'],
]);

it('roots the disk in the folder of the shared drive, and asks for every drive', function (?string $folder, string $root, array $listing) {
	$key = tempnam(sys_get_temp_dir(), 'key');
	// Shaped like a key, never used: building the disk sends nothing.
	file_put_contents($key, json_encode([
		'type' => 'service_account',
		'client_id' => '1',
		'client_email' => 'backup@viak-backups.iam.gserviceaccount.com',
		'private_key' => "-----BEGIN PRIVATE KEY-----\nnot-a-key\n-----END PRIVATE KEY-----\n",
	]));

	try {
		$disk = GoogleDriveDisk::make(['shared_drive_id' => '0AExampleDrive', 'folder_id' => $folder, 'key_path' => $key]);
	} finally {
		unlink($key);
	}

	$adapter = $disk->getAdapter();
	[$actualRoot, $params] = Closure::bind(fn () => [$this->root, $this->optParams], $adapter, GoogleDriveAdapter::class)();

	expect($disk)->toBeInstanceOf(FilesystemAdapter::class)
		->and($adapter)->toBeInstanceOf(GoogleDriveAdapter::class)
		->and($actualRoot)->toBe($root)
		->and($params['files.create']['supportsAllDrives'])->toBeTrue()
		->and($params['files.list'])->toMatchArray($listing);

	// A member of the folder only may not search the drive by its id.
	if ($folder !== null) {
		expect($params['files.list'])->not->toHaveKey('driveId');
	}
})->with([
	'a folder shared with the account' => ['1FolderInTheDrive', '1FolderInTheDrive', ['corpora' => 'allDrives', 'includeItemsFromAllDrives' => true, 'supportsAllDrives' => true]],
	'the top of the drive, as a member' => [null, '0AExampleDrive', ['corpora' => 'drive', 'driveId' => '0AExampleDrive', 'includeItemsFromAllDrives' => true]],
]);
