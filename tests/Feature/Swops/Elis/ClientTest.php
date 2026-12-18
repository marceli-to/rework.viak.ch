<?php

declare(strict_types=1);

use App\Swops\Elis\Elis;
use App\Swops\Elis\ElisClient;
use App\Swops\Elis\ElisError;
use App\Swops\Elis\FakeElisClient;
use App\Swops\Elis\HttpElisClient;
use App\Swops\SwopsServiceProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;

// The eLIS client: what it sends, what it keeps of the answer, and that nothing but the fake is bound outside production.

$client = fn () => new HttpElisClient('https://elis.test', 'K-123', '0-4-26');

beforeEach(fn () => Http::preventStrayRequests());

it('reads the stock as valid licences per product', function () use ($client) {
	Http::fake(['elis.test/inventory' => Http::response([
		['productId' => 'R90', 'valid' => 50, 'offline' => 0, 'returned' => 0, 'exchanged' => 0],
		['productId' => 'R90U', 'valid' => 30, 'offline' => 1, 'returned' => 2, 'exchanged' => 0],
	])]);

	expect($client()->inventory())->toBe(['R90' => 50, 'R90U' => 30]);
	Http::assertSent(fn (Request $r) => $r->hasHeader('Elis-Api-Key', 'K-123') && $r->hasHeader('Accept-Language', 'de'));
});

it('counts the licences delivered under an invoice number, without the returned ones', function () use ($client) {
	Http::fake(['elis.test/licenses*' => Http::response([
		['id' => 'a', 'productId' => 'R90U', 'returned' => false, 'licenseKey' => 'SECRET'],
		['id' => 'b', 'productId' => 'R90U', 'returned' => false, 'licenseKey' => 'SECRET'],
		['id' => 'c', 'productId' => 'R90', 'returned' => true, 'licenseKey' => 'SECRET'],
	])]);

	expect($client()->deliveredUnder('091001'))->toBe(['R90U' => 2]);
	Http::assertSent(fn (Request $r) => $r['groupId'] === '0-4-26' && $r['invoiceNumber'] === '091001');
});

it('reads no licences from an empty list and from null', function (mixed $body) use ($client) {
	Http::fake(['elis.test/licenses*' => Http::response($body)]);

	expect($client()->deliveredUnder('091001'))->toBe([]);
})->with([[[]], ['null']]);

it('delivers with one order and keeps only its id', function (string $key) use ($client) {
	Http::fake(['elis.test/orders' => Http::response(['order' => ['id' => 4711], $key => [['id' => 'x', 'licenseKey' => 'SECRET']]])]);

	$id = $client()->deliver(['R90U' => 2], ['email' => 'lizenz@example.test', 'preferredLanguageId' => 'de'], '091001');

	expect($id)->toBe('4711');
	Http::assertSent(function (Request $r) {
		$data = $r->data();

		return $r->method() === 'POST' && $r->url() === 'https://elis.test/orders'
			&& $data['quantities'] === ['R90U' => 2]
			&& $data['toCustomer'] === ['email' => 'lizenz@example.test', 'preferredLanguageId' => 'de']
			&& $data['invoiceNumber'] === '091001' && $data['notifyCustomer'] === true
			&& ! array_key_exists('remarks', $data) && ! array_key_exists('attachments', $data);
	});
})->with(['licences', 'licenses']);

it('names a refused duplicate', function () use ($client) {
	Http::fake(['elis.test/orders' => Http::response(['error' => 'error_data_duplicate_invoice', 'description' => 'd', 'details' => 'x'], 400)]);

	try {
		$client()->deliver(['R90U' => 1], ['email' => 'a@example.test'], '091001');
		$this->fail('no error');
	} catch (ElisError $e) {
		expect($e->error)->toBe('error_data_duplicate_invoice')->and($e->duplicate())->toBeTrue();
	}
});

it('never carries the body of a 401, which repeats the key', function () use ($client) {
	Http::fake(['elis.test/*' => Http::response(
		'{"error":"error_security_invalid_api_key","description":"The API Key sent is invalid","details":"API Key Sent: K-123"}', 401, ['Content-Type' => 'text/html'])]);

	try {
		$client()->inventory();
		$this->fail('no error');
	} catch (ElisError $e) {
		expect($e->error)->toBe('error_security_invalid_api_key')->and($e->duplicate())->toBeFalse();
		expect($e->getMessage().$e->getTraceAsString().print_r($e->getPrevious(), true))->not->toContain('K-123')->not->toContain('API Key Sent');
	}
});

it('reports an error without a readable code by its status', function () use ($client) {
	Http::fake(['elis.test/*' => Http::response('<html>Not found K-123</html>', 404)]);

	expect(fn () => $client()->inventory())->toThrow(fn (ElisError $e) => expect($e->error)->toBe('http_404'));
});

it('reports a connection failure as unreachable', function () use ($client) {
	Http::fake(fn () => throw new ConnectionException('timeout K-123'));

	expect(fn () => $client()->inventory())->toThrow(function (ElisError $e) {
		expect($e->error)->toBe('unreachable')->and($e->getMessage())->not->toContain('K-123')->and($e->getPrevious())->toBeNull();
	});
});

it('reports an answer without an order id', function () use ($client) {
	Http::fake(['elis.test/orders' => Http::response(['order' => null])]);

	expect(fn () => $client()->deliver(['R90U' => 1], ['email' => 'a@example.test'], '091001'))
		->toThrow(fn (ElisError $e) => expect($e->error)->toBe('bad_answer'));
});

it('refuses to exist without a key', function () {
	expect(fn () => new HttpElisClient('https://elis.test', '', '0-4-26'))->toThrow(RuntimeException::class);
});

// --- the binding ---------------------------------------------------------------

it('binds the fake outside production, whatever the settings hold', function () {
	config(['swops.elis.url' => 'https://elisapi.mcneel.com', 'swops.elis.key' => 'K-123']);
	app()->forgetInstance(ElisClient::class);

	expect(Elis::real())->toBeFalse()->and(app(ElisClient::class))->toBeInstanceOf(FakeElisClient::class);
});

it('binds the real client for the sandbox address', function (string $url) {
	config(['swops.elis.url' => $url, 'swops.elis.key' => 'K-123']);
	app()->forgetInstance(ElisClient::class);

	expect(Elis::real())->toBeTrue()->and(app(ElisClient::class))->toBeInstanceOf(HttpElisClient::class);
})->with(['https://elisapi.mcneel.com/sandbox', 'https://elisapi.mcneel.com/sandbox/']);

// Günes, 2026-12-18: no setting of its own; the button in shadow, on its own once Software Ops is live.
it('follows Software Ops: off without it or without a key, the button but when live', function (bool $enabled, ?string $key, string $swops, string $mode) {
	config(['swops.enabled' => $enabled, 'swops.elis.key' => $key, 'swops.mode' => $swops]);

	expect(Elis::mode())->toBe($mode)->and(Elis::on())->toBe($mode !== 'off');
})->with([
	'Software Ops off' => [false, 'K-123', 'shadow', 'off'],
	'no key' => [true, null, 'shadow', 'off'],
	'an empty key' => [true, '', 'live', 'off'],
	'shadow' => [true, 'K-123', 'shadow', 'approve'],
	'the replay and the tests' => [true, 'K-123', 'simulate', 'approve'],
	'live' => [true, 'K-123', 'live', 'alone'],
	'anything else asks for the button' => [true, 'K-123', 'LIVE', 'approve'],
]);

it('is off by default in the tests, whatever a developer\'s .env holds', function () {
	expect(config('swops.elis.key'))->toBeEmpty();
});

it('maps our articles to eLIS products, the Lab ones not', function () {
	expect(Elis::product('RHN-1013'))->toBe('R90U')->and(Elis::product('RHN-1003'))->toBe('R90')
		->and(Elis::product('RHN-1093'))->toBeNull()->and(Elis::product(null))->toBeNull()
		->and(Elis::personOnly('R90U-E'))->toBeTrue()->and(Elis::personOnly('R90-LAB'))->toBeTrue()
		->and(Elis::personOnly('R90U'))->toBeFalse();
});

// --- the fake ------------------------------------------------------------------

it('fakes a warehouse: stock goes down, a number is taken once', function () {
	$fake = new FakeElisClient;

	expect($fake->deliver(['R90U' => 2], ['email' => 'a@example.test'], '091001'))->toBe('1')
		->and($fake->inventory()['R90U'])->toBe(28)
		->and($fake->deliveredUnder('091001'))->toBe(['R90U' => 2])
		->and($fake->deliveredUnder('091002'))->toBe([]);
	expect(fn () => $fake->deliver(['R90U' => 1], ['email' => 'a@example.test'], '091001'))
		->toThrow(fn (ElisError $e) => expect($e->duplicate())->toBeTrue());
	expect(fn () => $fake->deliver(['R90-E' => 2], ['email' => 'a@example.test'], '091003'))
		->toThrow(fn (ElisError $e) => expect($e->error)->toBe('error_data_invalid_quantity'));
	expect($fake->orders)->toHaveCount(1);
});

it('fakes a lost answer: delivered, but the call fails', function () {
	$fake = new FakeElisClient;
	$fake->loseAnswer = true;

	expect(fn () => $fake->deliver(['R90U' => 2], ['email' => 'a@example.test'], '091001'))
		->toThrow(fn (ElisError $e) => expect($e->error)->toBe('unreachable'));
	expect($fake->deliveredUnder('091001'))->toBe(['R90U' => 2])->and($fake->loseAnswer)->toBeFalse();
});

it('fakes a failure once', function () {
	$fake = new FakeElisClient;
	$fake->failNext = 'error_security_invalid_api_key';

	expect(fn () => $fake->inventory())->toThrow(ElisError::class);
	expect($fake->inventory())->toHaveKey('R90');
});

// --- after the review ----------------------------------------------------------

it('never takes a server error for a definite no, whatever code its body names', function () use ($client) {
	Http::fake(['elis.test/orders' => Http::response(['error' => 'error_data', 'details' => 'x'], 500)]);

	expect(fn () => $client()->deliver(['R90U' => 1], ['email' => 'a@example.test'], '091001'))
		->toThrow(fn (ElisError $e) => expect($e->error)->toBe('http_500')->and($e->unknownOutcome())->toBeTrue());
});

it('falls back to the warehouse id when the setting is there but empty', function () {
	// `ELIS_GROUP=` in a .env copied from the example gives an empty string, not the default
	$config = file_get_contents(config_path('swops.php'));

	expect($config)->toContain("env('ELIS_GROUP') ?: '0-4-26'");
});

it('keeps the key out of Telescope when the real client runs on a development machine', function () {
	if (! class_exists(Telescope::class)) {
		$this->markTestSkipped('Telescope is not installed.');
	}

	expect(Telescope::$hiddenRequestHeaders)->toContain('elis-api-key');
	$entry = new IncomingEntry(['uri' => 'https://elisapi.mcneel.com/sandbox/orders', 'method' => 'POST']);
	$entry->type('client_request');
	$other = (new IncomingEntry(['uri' => 'https://example.test/x']))->type('client_request');
	expect(SwopsServiceProvider::telescopeKeeps($entry))->toBeFalse()
		->and(SwopsServiceProvider::telescopeKeeps($other))->toBeTrue();
});
