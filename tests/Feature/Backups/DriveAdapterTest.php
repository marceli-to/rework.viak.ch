<?php

declare(strict_types=1);

use App\Support\Backups\DriveAdapter;
use App\Support\Backups\GoogleDriveDisk;
use Google\Client;
use Google\Service\Drive;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

/*
 * The first backup by hand on production failed on the token request,
 * 2026-12-19: the adapter fetched it through a client of Google's own,
 * without the CA bundle, and the jailed shell has none ([[DriveAdapter]],
 * [[GoogleDriveDisk]]).
 */

/** A service-account key with a real RSA key, so the token request can be signed. */
$serviceAccountKey = function (): ?array {
	$pem = null;
	$options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
	// Windows PHP finds no openssl.cnf of its own; Herd ships one beside it.
	$herdConfig = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';

	if (is_file($herdConfig)) {
		$options['config'] = $herdConfig;
	}

	$key = @openssl_pkey_new($options);

	if ($key === false || ! openssl_pkey_export($key, $pem, null, $options)) {
		return null;
	}

	return [
		'type' => 'service_account',
		'client_id' => '1',
		'client_email' => 'backup@viak-backups.iam.gserviceaccount.com',
		'private_key' => $pem,
		'token_uri' => 'https://oauth2.googleapis.com/token',
	];
};

it('fetches the service account token through the client it is given', function () use ($serviceAccountKey) {
	$key = $serviceAccountKey();

	if ($key === null) {
		$this->markTestSkipped('This PHP cannot make an RSA key (no openssl.cnf).');
	}

	$client = new Client;
	$client->setAuthConfig($key);
	$client->setScopes([Drive::DRIVE]);

	$sent = [];
	$stack = HandlerStack::create(new MockHandler([
		new Response(200, ['Content-Type' => 'application/json'], json_encode(['access_token' => 'token-from-the-mock', 'expires_in' => 3600, 'token_type' => 'Bearer'])),
	]));
	$stack->push(Middleware::history($sent));

	$adapter = new DriveAdapter(new Drive($client), null, ['sharedFolderId' => '1Folder']);
	$adapter->fetchTokensThrough(new GuzzleClient(['handler' => $stack]));
	$adapter->refreshToken();

	expect($sent)->toHaveCount(1)
		->and((string) $sent[0]['request']->getUri())->toBe('https://oauth2.googleapis.com/token')
		->and($client->getAccessToken()['access_token'] ?? null)->toBe('token-from-the-mock');

	// A token still valid is not fetched again.
	$adapter->refreshToken();
	expect($sent)->toHaveCount(1);
});

it('gives the disk a CA bundle and hands its client to the token request', function () {
	$key = tempnam(sys_get_temp_dir(), 'key');
	file_put_contents($key, json_encode([
		'type' => 'service_account',
		'client_id' => '1',
		'client_email' => 'backup@viak-backups.iam.gserviceaccount.com',
		'private_key' => "-----BEGIN PRIVATE KEY-----\nnot-a-key\n-----END PRIVATE KEY-----\n",
	]));

	try {
		$disk = GoogleDriveDisk::make(['shared_drive_id' => '0AExampleDrive', 'folder_id' => '1Folder', 'key_path' => $key]);
	} finally {
		unlink($key);
	}

	$adapter = $disk->getAdapter();
	$http = (fn () => $this->authHttp)->call($adapter);
	$verify = $http->getConfig('verify');

	expect($adapter)->toBeInstanceOf(DriveAdapter::class)
		->and($verify)->toBeString()
		->and(is_readable($verify))->toBeTrue()
		->and((string) file_get_contents($verify))->toContain('BEGIN CERTIFICATE');
});
