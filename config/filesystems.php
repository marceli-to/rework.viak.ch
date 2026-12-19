<?php

return [

	/*
	|--------------------------------------------------------------------------
	| Default Filesystem Disk
	|--------------------------------------------------------------------------
	|
	| Here you may specify the default filesystem disk that should be used
	| by the framework. The "local" disk, as well as a variety of cloud
	| based disks are available to your application for file storage.
	|
	*/

	'default' => env('FILESYSTEM_DISK', 'local'),

	/*
	|--------------------------------------------------------------------------
	| Filesystem Disks
	|--------------------------------------------------------------------------
	|
	| Below you may configure as many filesystem disks as necessary, and you
	| may even configure multiple disks for the same driver. Examples for
	| most supported storage drivers are configured here for reference.
	|
	| Supported drivers: "local", "ftp", "sftp", "s3"
	|
	*/

	'disks' => [

		'local' => [
			'driver' => 'local',
			'root' => storage_path('app/private'),
			// Off: with it on, Laravel registers `storage/{path}` for temporary
			// URLs, and nothing here makes one ([[21-security]], *Who may call
			// what*, 2).
			'serve' => false,
			'throw' => false,
			'report' => false,
		],

		'public' => [
			'driver' => 'local',
			'root' => storage_path('app/public'),
			'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
			'visibility' => 'public',
			'throw' => false,
			'report' => false,
		],

		/*
		 * Generated PDFs — invoices and participation confirmations
		 * ([[08-accounts]]).
		 *
		 * Deliberately **not** under `storage/app/public`, which is symlinked
		 * into the web root. Legacy put them there and stored the public path on
		 * the row, so all 1,162 documents are fetchable without authenticating,
		 * protected only by the uuid in the path being unguessable. Here they
		 * are served by a route with a policy behind it, and the disk cannot be
		 * reached any other way.
		 */
		'documents' => [
			'driver' => 'local',
			'root' => storage_path('app/documents'),
			'serve' => false,
			'throw' => false,
			'report' => false,
		],

		/*
		 * The files on a Veranstaltung (its *Kurs-Dokumente*) and on a message:
		 * as private as what they are attached to, so off the public disk and
		 * served only through [[MediaController]] and [[MediaPolicy]]. Legacy
		 * kept them in `uploads/` beside the images, reachable without
		 * authenticating. Images of pages stay public; Glide needs them there.
		 * [[Media::disk]] decides which is which.
		 */
		'attachments' => [
			'driver' => 'local',
			'root' => storage_path('app/attachments'),
			'serve' => false,
			'throw' => false,
			'report' => false,
		],

		/*
		 * Read-only snapshot of the legacy site's `storage/app/public`, used by
		 * the port commands the way the `legacy` database connection is. Never
		 * written to.
		 *
		 * It holds `files/` (generated invoice and participation PDFs, plus the
		 * loose participant lists) and `uploads/` (the images and file uploads).
		 * The image port cannot run without it: `media` needs width and height,
		 * and legacy's `images` table never stored them. See [[08-accounts]].
		 *
		 * Date the snapshot directory. Reconciling documents against a copy taken
		 * at a different moment from the database dump is what produced the
		 * unexplainable 495 in the first place.
		 */
		'legacy' => [
			'driver' => 'local',
			'root' => env('LEGACY_STORAGE_PATH', base_path('../viak-legacy-storage/current')),
			'throw' => false,
			'report' => false,
		],

		/*
		 * Where the nightly backup goes ([[21-security]], *The nightly backup*;
		 * [[GoogleDriveDisk]]): the folder *Backups/Nächtlich* of VIAK's shared
		 * drive *VIAK Data*, as a Google service account that folder alone is
		 * shared with.
		 *
		 * The key file lives in `storage/`, beside the OAuth keys and **outside
		 * `storage/app`**, so it is never inside a backup and never under the
		 * public link; it is gitignored. Leave GOOGLE_BACKUP_KEY_PATH unset on
		 * the server: the jailed shell and the crontab see the app under
		 * different absolute paths ([[Deploy]]), and this default is right in
		 * both. Without a folder id, the backups go to the drive's top level.
		 *
		 * `throw`, so a delete that fails stops the cleanup and is mailed rather
		 * than passing as done.
		 */
		'backup-drive' => [
			'driver' => 'google-drive',
			'key_path' => env('GOOGLE_BACKUP_KEY_PATH') ?: storage_path('google-backup-key.json'),
			'shared_drive_id' => env('GOOGLE_BACKUP_SHARED_DRIVE_ID'),
			'folder_id' => env('GOOGLE_BACKUP_FOLDER_ID'),
			'throw' => true,
			'report' => false,
		],

		's3' => [
			'driver' => 's3',
			'key' => env('AWS_ACCESS_KEY_ID'),
			'secret' => env('AWS_SECRET_ACCESS_KEY'),
			'region' => env('AWS_DEFAULT_REGION'),
			'bucket' => env('AWS_BUCKET'),
			'url' => env('AWS_URL'),
			'endpoint' => env('AWS_ENDPOINT'),
			'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
			'throw' => false,
			'report' => false,
		],

	],

	/*
	|--------------------------------------------------------------------------
	| Symbolic Links
	|--------------------------------------------------------------------------
	|
	| Here you may configure the symbolic links that will be created when the
	| `storage:link` Artisan command is executed. The array keys should be
	| the locations of the links and the values should be their targets.
	|
	*/

	'links' => [
		public_path('storage') => storage_path('app/public'),
	],

];
