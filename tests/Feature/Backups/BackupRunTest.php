<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Backup\Config\Config as BackupConfig;
use Spatie\Backup\Events\BackupManifestWasCreated;
use Spatie\Backup\Notifications\Notifiable;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Tasks\Backup\Manifest;
use Tests\Feature\Backups\Support\PhpGzipCompressor;

/**
 * `backup:run` end to end, against a folder on this machine in place of the
 * shared drive: nothing here reaches Google ([[21-security]], *The nightly
 * backup*). What leaves the server must be a zip that is AES-256 throughout
 * and opens with the password only; switched on without one, the run fails,
 * says why and leaves nothing behind.
 */

/**
 * Points the backup at a local folder and makes spatie read the config again:
 * its `Config` is resolved once, and its commands are built with it when
 * artisan starts, so both are dropped.
 *
 * @param  array<string, mixed>  $overrides
 * @return string the folder the zips land in
 */
$useLocalDestination = function (array $overrides = []): string {
	$root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'viak-backup-'.Str::random(8);

	config([
		'filesystems.disks.backup-test' => ['driver' => 'local', 'root' => $root, 'throw' => true],
		'backup.backup.destination.disks' => ['backup-test'],
		'backup.monitor_backups.0.disks' => ['backup-test'],
		'backup.backup.temporary_directory' => $root.'-temp',
		'backup.backup.password' => 'correct horse battery staple',
		...$overrides,
	]);

	app()->forgetInstance(BackupConfig::class);
	app(ConsoleKernel::class)->setArtisan(null);

	return $root;
};

/** A folder with one file, as the source in place of storage/app. */
$sourceWithOneFile = function (): string {
	$source = sys_get_temp_dir().DIRECTORY_SEPARATOR.'viak-source-'.Str::random(8);
	File::ensureDirectoryExists($source.'/documents');
	File::put($source.'/documents/rechnung-000616.pdf', '%PDF-1.7 Rechnung 000616');

	config(['backup.backup.source.files.include' => [$source], 'backup.backup.source.files.exclude' => []]);

	return $source;
};

/** @return list<string> the zips the run left on the destination */
$zipsIn = fn (string $root): array => glob($root.'/visualisierungs-akademie/*.zip') ?: [];

/** Every entry's name, with `/` whatever the machine wrote. */
$entries = function (ZipArchive $zip): array {
	$names = [];

	for ($index = 0; $index < $zip->numFiles; $index++) {
		$names[$index] = str_replace('\\', '/', (string) $zip->getNameIndex($index));
	}

	return $names;
};

beforeEach(function () {
	Notification::fake();
	$this->cleanUp = [];
});

afterEach(function () {
	foreach ($this->cleanUp as $path) {
		is_dir($path) ? File::deleteDirectory($path) : File::delete($path);
	}
});

it('uploads a zip that is AES-256 throughout and opens with the password only', function () use ($useLocalDestination, $sourceWithOneFile, $zipsIn, $entries) {
	$source = $sourceWithOneFile();
	$root = $useLocalDestination(['backup.backup.source.files.include' => [$source]]);
	array_push($this->cleanUp, $source, $root, $root.'-temp');

	$this->artisan('backup:run', ['--only-files' => true])->assertSuccessful();

	expect($zips = $zipsIn($root))->toHaveCount(1);

	$zip = new ZipArchive;
	expect($zip->open($zips[0], ZipArchive::RDONLY))->toBeTrue();
	$file = collect($entries($zip))->search(fn (string $name) => str_ends_with($name, 'documents/rechnung-000616.pdf'));
	expect($file)->not->toBeFalse()
		->and($zip->statIndex($file)['encryption_method'])->toBe(ZipArchive::EM_AES_256)
		// without the password the bytes cannot be had
		->and($zip->getFromIndex($file))->toBeFalse();

	$zip->setPassword('a wrong guess');
	expect($zip->getFromIndex($file))->toBeFalse();

	$zip->setPassword('correct horse battery staple');
	expect($zip->getFromIndex($file))->toBe('%PDF-1.7 Rechnung 000616');
	$zip->close();

	// spatie's work folder is gone, and nobody was mailed about a success
	expect(is_dir($root.'-temp/temp'))->toBeFalse();
	Notification::assertNothingSent();
});

it('fails without a password, says why, and leaves nothing on the drive', function () use ($useLocalDestination, $sourceWithOneFile, $zipsIn) {
	$source = $sourceWithOneFile();
	$root = $useLocalDestination([
		'backup.enabled' => true,
		'backup.backup.password' => null,
		'backup.backup.source.files.include' => [$source],
	]);
	array_push($this->cleanUp, $source, $root, $root.'-temp');

	$this->artisan('backup:run', ['--only-files' => true])->assertFailed();

	expect($zipsIn($root))->toBe([])
		->and(is_dir($root.'-temp/temp'))->toBeFalse();
	Notification::assertSentTo(new Notifiable, BackupHasFailedNotification::class,
		fn (BackupHasFailedNotification $notification) => str_contains($notification->event->exception->getMessage(), 'BACKUP_ARCHIVE_PASSWORD is not set'));
});

it('fails on a missing key file with a sentence that names it', function () use ($useLocalDestination, $sourceWithOneFile) {
	$source = $sourceWithOneFile();
	$root = $useLocalDestination([
		'backup.backup.destination.disks' => ['backup-drive'],
		'backup.backup.source.files.include' => [$source],
		'filesystems.disks.backup-drive.shared_drive_id' => '0AExampleDrive',
		'filesystems.disks.backup-drive.key_path' => storage_path('no-such-key.json'),
	]);
	array_push($this->cleanUp, $source, $root, $root.'-temp');

	$this->artisan('backup:run', ['--only-files' => true])->assertFailed();

	Notification::assertSentTo(new Notifiable, BackupHasFailedNotification::class,
		fn (BackupHasFailedNotification $notification) => str_contains($notification->event->exception->getMessage(), 'GOOGLE_BACKUP_KEY_PATH'));
});

/**
 * Google's adapter throws on listing a folder that is not there, which spatie
 * reads as an unreachable disk, so the first night would fail without this.
 */
it('makes the backups folder on the destination before it is looked for', function () use ($useLocalDestination) {
	$root = $useLocalDestination();
	$this->cleanUp[] = $root;
	Storage::fake('backup-test');

	event(new BackupManifestWasCreated(Manifest::create(tempnam(sys_get_temp_dir(), 'manifest'))));

	Storage::disk('backup-test')->assertExists('visualisierungs-akademie');
});

/**
 * The whole of it, with the real dump: mysqldump on this database, gzipped,
 * and storage/app as configured, so this packs the machine's storage/app
 * whole. Needs a MySQL client, so it runs only when told where it is:
 *
 *     $env:BACKUP_DUMP_BINARY_PATH = "$env:USERPROFILE\mysql-8.4\bin"
 *     php artisan test --group=backup-integration
 *
 * Windows has no `gzip`, which spatie pipes the dump through: there PHP gzips
 * it instead ([[PhpGzipCompressor]]). BACKUP_TEST_KEEP_ZIP=<file> keeps a copy
 * of the zip, to try it with 7-Zip.
 */
it('packs the dump and storage/app, without the caches', function () use ($useLocalDestination, $zipsIn, $entries) {
	$marker = 'backup-test-'.Str::random(8);
	$kept = storage_path("app/private/{$marker}.txt");
	$cached = storage_path("app/glide-cache/{$marker}.jpg");
	// a cache folder made only for this test goes again with it
	$this->cleanUp[] = is_dir(dirname($cached)) ? $cached : dirname($cached);
	File::ensureDirectoryExists(dirname($kept));
	File::ensureDirectoryExists(dirname($cached));
	File::put($kept, 'Teilnahmebestätigung');
	File::put($cached, 'a resized image');

	$noGzip = PHP_OS_FAMILY === 'Windows' && trim((string) shell_exec('where gzip 2>NUL')) === '';
	$root = $useLocalDestination($noGzip ? ['backup.backup.database_dump_compressor' => PhpGzipCompressor::class] : []);
	array_push($this->cleanUp, $kept, $root, $root.'-temp');

	$this->artisan('backup:run')->assertSuccessful();

	expect($zips = $zipsIn($root))->toHaveCount(1);

	if ($keep = env('BACKUP_TEST_KEEP_ZIP')) {
		File::copy($zips[0], $keep);
	}

	$zip = new ZipArchive;
	expect($zip->open($zips[0], ZipArchive::RDONLY))->toBeTrue();
	$names = $entries($zip);

	$dump = array_search('db-dumps/mysql-'.config('database.connections.mysql.database').'.sql.gz', $names, true);
	$file = array_search("storage/app/private/{$marker}.txt", $names, true);

	expect($dump)->not->toBeFalse()
		->and($file)->not->toBeFalse()
		->and(collect($names)->contains(fn (string $name) => str_contains($name, 'glide-cache')))->toBeFalse()
		->and(collect($names)->contains(fn (string $name) => str_contains($name, 'backup-temp')))->toBeFalse()
		->and($zip->getFromIndex($dump))->toBeFalse();

	$zip->setPassword('correct horse battery staple');
	$sql = gzdecode((string) $zip->getFromIndex($dump));

	expect($sql)->toContain('CREATE TABLE `users`')
		->and($zip->getFromIndex($file))->toBe('Teilnahmebestätigung');
	$zip->close();
})->group('backup-integration')
	->skip(! env('BACKUP_DUMP_BINARY_PATH'), 'set BACKUP_DUMP_BINARY_PATH to the folder of a mysqldump');
