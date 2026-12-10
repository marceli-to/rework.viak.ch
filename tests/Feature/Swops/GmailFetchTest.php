<?php

declare(strict_types=1);

use App\Swops\Domain\ComLineMail;
use App\Swops\Gmail\GmailClient;
use App\Swops\Gmail\GmailMessageMapper;
use App\Swops\Models\SwopsEvent;
use App\Swops\Models\SwopsMail;
use App\Swops\Models\SwopsOutcome;
use App\Swops\Support\State;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Swops\Support\Fixtures;

// The read-only Gmail fetch: client, mapper to the mail shape of `record` in
// mailbox-mcp/gmail_reader.py, and `swops:fetch-mail`. Every test fakes Http; none reaches Google.

/** Gmail's `internalDate` (milliseconds) of an ISO 8601 instant. */
$ms = fn (string $iso): int => CarbonImmutable::parse($iso)->getTimestamp() * 1000;

/** base64url without padding, as Gmail sends bodies */
$b64 = fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');

/**
 * A Gmail API message: `$headers` is name => value, `$parts` a list of [mimeType, text] leaves.
 *
 * @param  array<string, string>  $headers
 * @param  list<array{0: string, 1: string}>  $parts
 */
$message = function (string $id, string $date, array $headers, array $parts, string $threadId = 'gt-1') use ($b64, $ms): array {
	$h = [];
	foreach ($headers as $name => $value) {
		$h[] = ['name' => $name, 'value' => $value];
	}
	$leaves = array_map(fn (array $p) => ['mimeType' => $p[0], 'body' => ['size' => strlen($p[1]), 'data' => $b64($p[1])]], $parts);

	return [
		'id' => $id,
		'threadId' => $threadId,
		'internalDate' => (string) ($ms($date)),
		'payload' => count($leaves) === 1
			? ['mimeType' => $parts[0][0], 'headers' => $h, 'body' => $leaves[0]['body']]
			: ['mimeType' => 'multipart/alternative', 'headers' => $h, 'body' => ['size' => 0], 'parts' => $leaves],
	];
};

/** A ComLine confirmation as Gmail returns it, DKIM-passed unless `$auth` says otherwise. */
$comline = function (string $id, string $date, string $messageId, array $extra = [], ?string $auth = null) use ($message): array {
	$mail = Fixtures::confirmation($id);

	return $message($id, $date, [
		'From' => $mail['from'], 'To' => 'hallo@example.test', 'Subject' => $mail['subject'], 'Message-ID' => $messageId,
		'Authentication-Results' => $auth ?? 'mx.google.com; dkim=pass header.i=@comline-shop.de header.s=sel; spf=pass',
		...$extra,
	], [['text/plain', $mail['body']]]);
};

/**
 * Fakes the OAuth token, the profile and the Gmail list (pages of ids) and get endpoints.
 *
 * @param  list<array<string, mixed>>  $messages
 * @param  list<list<string>>|null  $pages  ids per list page; default one page with every message, in the order given
 */
$fakeGmail = function (array $messages, ?array $pages = null, string $profile = 'mailbox@example.test') {
	Http::swap(new Factory);    // a fresh fake: the first stub that matches wins
	$byId = collect($messages)->keyBy('id');
	$pages ??= [$byId->keys()->all()];
	Http::fake(function (Request $request) use ($byId, $pages, $profile) {
		$url = $request->url();
		if (str_starts_with($url, 'https://oauth2.googleapis.com/token')) {
			return Http::response(['access_token' => 'tok-1', 'expires_in' => 3600, 'token_type' => 'Bearer']);
		}
		if (str_contains($url, '/users/me/profile')) {
			return Http::response(['emailAddress' => $profile]);
		}
		if (preg_match('#/users/me/messages/([^?/]+)#', $url, $m)) {
			return $byId->has($m[1]) ? Http::response($byId[$m[1]]) : Http::response(['error' => 'not found'], 404);
		}
		if (str_contains($url, '/users/me/messages')) {
			parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
			$i = isset($query['pageToken']) ? (int) substr($query['pageToken'], 1) : 0;

			return Http::response(array_filter([
				'messages' => array_map(fn (string $id) => ['id' => $id, 'threadId' => 'x'], $pages[$i]),
				'nextPageToken' => isset($pages[$i + 1]) ? 'p'.($i + 1) : null,
			]));
		}

		return Http::response([], 500);
	});
};

beforeEach(function () {
	Fixtures::manage();
	config([
		'swops.gmail.client_id' => 'cid', 'swops.gmail.client_secret' => 'csecret', 'swops.gmail.refresh_token' => 'rtok',
		'swops.gmail.mailbox' => 'mailbox@example.test',
	]);
});

it('refreshes the token and lists all pages', function () use ($fakeGmail) {
	$fakeGmail([], [['a', 'b'], ['c']]);
	$client = app(GmailClient::class);

	expect($client->accessToken())->toBe('tok-1')->and($client->accessToken())->toBe('tok-1')
		->and($client->listIds('after:1 -in:spam -in:trash'))->toBe(['a', 'b', 'c'])
		->and(Cache::get('swops:gmail:access_token'))->toBe('tok-1');

	Http::assertSent(fn (Request $r) => $r->url() === 'https://oauth2.googleapis.com/token' && $r->method() === 'POST'
		&& $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'rtok' && $r['client_id'] === 'cid' && $r['client_secret'] === 'csecret');
	Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://gmail.googleapis.com/gmail/v1/users/me/messages?')
		&& $r->hasHeader('Authorization', 'Bearer tok-1') && str_contains($r->url(), 'q=after%3A1') && ! str_contains($r->url(), 'pageToken'));
	Http::assertSent(fn (Request $r) => str_contains($r->url(), 'pageToken=p1'));
	Http::assertSentCount(3);    // one token request (cached), two list pages
});

it('refuses a token of another mailbox', function () use ($fakeGmail) {
	$fakeGmail([], null, 'other@example.test');
	expect(fn () => app(GmailClient::class)->assertMailbox())->toThrow(RuntimeException::class);

	$fakeGmail([], null, 'MailBox@Example.Test');
	app(GmailClient::class)->assertMailbox();    // case-insensitive
	Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/users/me/profile'));

	// and the fetch stops before it reads a mail
	$fakeGmail([], null, 'other@example.test');
	expect(fn () => $this->artisan('swops:fetch-mail')->run())->toThrow(RuntimeException::class);
	Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/users/me/messages'));
	expect(State::get(State::MAIL_FETCH))->toBeNull();    // a failed fetch moves nothing
});

it('remembers when the last successful fetch started', function () use ($fakeGmail, $comline) {
	Carbon::setTestNow(CarbonImmutable::parse('2026-11-16T10:30:00+00:00'));
	$fakeGmail([$comline('c1', '2026-11-16T10:00:00+00:00', '<c1@comline-shop.de>')]);
	$this->artisan('swops:fetch-mail')->assertSuccessful();
	expect(State::get(State::MAIL_FETCH)?->getTimestamp())->toBe(CarbonImmutable::parse('2026-11-16T10:30:00+00:00')->getTimestamp());
	Carbon::setTestNow();
});

it('stores a fetched batch oldest first', function () use ($fakeGmail, $comline, $message) {
	Fixtures::order('91001', payment: 'paid');    // paid, no payment event: only VIAK's order mail orders it
	$confirmation = $comline('c1', '2026-11-16T10:00:00+00:00', '<conf1@comline-shop.de>');
	$viak = $message('v1', '2026-11-16T09:00:00+00:00', [
		'From' => 'Verkauf <verkauf@viak.ch>', 'To' => 'wiesbaden@comline-shop.de', 'Subject' => 'Bestellung 91001', 'Message-ID' => '<v1@viak.ch>',
	], [['text/plain', "Grüezi\nbitte bestellen."]]);
	$fakeGmail([$confirmation, $viak]);    // newest first, as Gmail lists

	$this->artisan('swops:fetch-mail')->expectsOutput('2 new mails')->assertSuccessful();
	expect(SwopsMail::orderBy('id')->pluck('gmail_id')->all())->toBe(['v1', 'c1']);

	$this->artisan('swops:process')->assertSuccessful();
	$outcome = SwopsOutcome::where('event_id', 'c1')->sole();
	expect([$outcome->event_type, $outcome->rule, $outcome->kind])->toBe(['mail', 2, 'act']);
});

it('reads dkim from Authentication-Results', function () use ($fakeGmail, $comline) {
	Fixtures::order('91001', payment: 'paid');
	$pass = $comline('c1', '2026-11-16T10:00:00+00:00', '<c1@comline-shop.de>');
	$other = $comline('c2', '2026-11-16T10:01:00+00:00', '<c2@comline-shop.de>', auth: 'mx.google.com; dkim=pass header.i=@relay.example.test; spf=pass');
	$fail = $comline('c3', '2026-11-16T10:02:00+00:00', '<c3@comline-shop.de>', auth: 'mx.google.com; dkim=fail (bad signature) header.d=comline-shop.de; spf=pass');
	$domain = $comline('c4', '2026-11-16T10:03:00+00:00', '<c4@comline-shop.de>', auth: 'mx.google.com; dkim=pass header.d=comline-shop.de header.s=sel');
	$none = $comline('c5', '2026-11-16T10:04:00+00:00', '<c5@comline-shop.de>', auth: 'mx.google.com; spf=pass');

	expect(array_map(fn (array $m) => GmailMessageMapper::toMail($m)['dkim'], [$pass, $other, $fail, $domain, $none]))
		->toBe(['pass', 'none', 'fail', 'pass', 'none']);

	$fakeGmail([$pass, $other, $fail]);
	$this->artisan('swops:fetch-mail')->assertSuccessful();
	$this->artisan('swops:process')->assertSuccessful();
	$second = SwopsOutcome::where('event_id', 'c2')->sole();
	expect([$second->kind, $second->reason])->toBe(['hand_on', 'sender_not_authenticated'])
		->and(SwopsOutcome::where('event_id', 'c3')->sole()->reason)->toBe('sender_not_authenticated')
		->and(SwopsOutcome::where('event_id', 'c1')->sole()->reason)->not->toBe('sender_not_authenticated');
});

it('falls back to html text', function () use ($message) {
	$status = Fixtures::status('s1');
	$html = '<html><head><style>p { color: red }</style><script>var x = "<p>";</script></head><body>'
		.implode('<br>', explode("\r", $status['body'])).'</body></html>';
	$headers = ['From' => $status['from'], 'To' => 'hallo@example.test', 'Subject' => $status['subject'], 'Message-ID' => '<s1@comline-shop.de>'];

	$mail = GmailMessageMapper::toMail($message('s1', '2026-11-16T10:00:00+00:00', $headers, [['text/html', $html]]));

	expect($mail['body'])->not->toContain('<')->not->toContain('color: red')->toContain("Ihre Bestellnummer: 91001\n")
		->and(ComLineMail::parse($mail))->not->toBeNull()
		->and(ComLineMail::parse($mail)->kind)->toBe('status');

	// with a text/plain part the HTML part is ignored; plain parts are joined by a newline
	$both = $message('s2', '2026-11-16T10:00:00+00:00', $headers, [['text/plain', 'eins'], ['text/html', '<b>zwei</b>'], ['text/plain', 'drei']]);
	expect(GmailMessageMapper::toMail($both)['body'])->toBe("eins\ndrei");
});

it('threads by references, not by Gmail thread', function () use ($fakeGmail, $comline, $message) {
	$long = str_repeat('x', 150).'@mail.example.test';
	$first = $comline('c1', '2026-11-16T10:00:00+00:00', '<conf1@comline-shop.de>');
	$second = $comline('c2', '2026-11-16T10:05:00+00:00', '<conf2@comline-shop.de>');    // same Gmail threadId gt-1, no References
	$reply = $message('r1', '2026-11-16T11:00:00+00:00', [
		'From' => 'Verkauf <verkauf@viak.ch>', 'To' => 'wiesbaden@comline-shop.de', 'Subject' => 'AW: Bestellung',
		'Message-ID' => '<r1@viak.ch>', 'References' => '<conf1@comline-shop.de> <other@viak.ch>', 'In-Reply-To' => '<other@viak.ch>',
	], [['text/plain', 'Danke']]);
	$inReplyOnly = $message('r2', '2026-11-16T11:05:00+00:00', [
		'From' => 'Verkauf <verkauf@viak.ch>', 'To' => 'wiesbaden@comline-shop.de', 'Subject' => 'AW: Bestellung',
		'Message-ID' => '<r2@viak.ch>', 'In-Reply-To' => '<conf2@comline-shop.de>',
	], [['text/plain', 'Danke']]);
	$longRoot = $message('r3', '2026-11-16T11:10:00+00:00', [
		'From' => 'Verkauf <verkauf@viak.ch>', 'To' => 'wiesbaden@comline-shop.de', 'Subject' => 'AW: Bestellung',
		'Message-ID' => '<r3@viak.ch>', 'References' => "<{$long}>\r\n <r2@viak.ch>",
	], [['text/plain', 'Danke']]);
	$map = fn (array $m) => GmailMessageMapper::toMail($m);

	expect($map($first)['thread_id'])->toBe('conf1@comline-shop.de')
		->and($map($second)['thread_id'])->toBe('conf2@comline-shop.de')
		->and($map($first)['message_id'])->toBe('<conf1@comline-shop.de>')
		->and($map($reply)['thread_id'])->toBe($map($first)['thread_id'])
		->and($map($inReplyOnly)['thread_id'])->toBe('conf2@comline-shop.de');

	$fakeGmail([$first, $second, $reply, $inReplyOnly, $longRoot]);
	$this->artisan('swops:fetch-mail')->expectsOutput('5 new mails')->assertSuccessful();
	expect(SwopsMail::where('gmail_id', 'r1')->value('thread_id'))->toBe('conf1@comline-shop.de')
		->and(SwopsMail::where('gmail_id', 'r3')->value('thread_id'))->toBe($long);    // longer than 64, stored intact
});

it('does not fetch known mails twice', function () use ($fakeGmail, $comline) {
	$mails = [$comline('c1', '2026-11-16T10:00:00+00:00', '<c1@comline-shop.de>'), $comline('c2', '2026-11-16T10:05:00+00:00', '<c2@comline-shop.de>')];
	$fakeGmail($mails);
	Carbon::setTestNow(CarbonImmutable::parse('2026-11-16T10:30:00+00:00'));

	$this->artisan('swops:fetch-mail')->expectsOutput('2 new mails')->assertSuccessful();
	// first run: managed_since (2000-01-01 Zurich) minus 7 days, only ComLine-related mail, no drafts
	$first = CarbonImmutable::parse('1999-12-25', 'Europe/Zurich')->getTimestamp();
	$comlineOnly = '{from:comline-shop.de from:comline.de to:comline-shop.de to:comline.de cc:comline-shop.de cc:comline.de}';
	Http::assertSent(fn (Request $r) => str_contains($r->url(), 'q='.rawurlencode("{$comlineOnly} after:{$first} -in:spam -in:trash -in:draft")));

	$gets = fn (): int => Http::recorded(fn (Request $r) => preg_match('#/users/me/messages/c\d#', $r->url()) === 1)->count();
	expect($gets())->toBe(2);

	$this->artisan('swops:fetch-mail')->expectsOutput('0 new mails')->assertSuccessful();
	// second run: start of the last successful fetch minus overlap_days (2)
	$second = CarbonImmutable::parse('2026-11-16T10:30:00+00:00')->subDays(2)->getTimestamp();
	Http::assertSent(fn (Request $r) => str_contains($r->url(), 'q='.rawurlencode("{$comlineOnly} after:{$second} -in:spam -in:trash -in:draft")));
	expect($gets())->toBe(2)->and(SwopsMail::count())->toBe(2);
	Carbon::setTestNow();
});

it('never stores a draft', function () use ($fakeGmail, $comline, $message) {
	Fixtures::order('91001', payment: 'paid');    // a stored order mail to ComLine would derive person_ordered
	$draft = [...$message('d1', '2026-11-16T09:00:00+00:00', [
		'From' => 'Verkauf <verkauf@viak.ch>', 'To' => 'wiesbaden@comline-shop.de', 'Subject' => 'Bestellung 91001', 'Message-ID' => '<d1@viak.ch>',
	], [['text/plain', "Grüezi\nbitte bestellen."]]), 'labelIds' => ['DRAFT']];
	$received = [...$comline('c1', '2026-11-16T10:00:00+00:00', '<c1@comline-shop.de>'), 'labelIds' => ['INBOX', 'UNREAD']];
	$fakeGmail([$draft, $received]);    // as if the search had let the draft through

	$this->artisan('swops:fetch-mail')->expectsOutput('1 new mails')->assertSuccessful();
	expect(SwopsMail::pluck('gmail_id')->all())->toBe(['c1'])
		->and(SwopsEvent::pluck('event_id')->all())->toBe(['c1']);
});

it('bounds every Gmail request with timeouts', function () {
	$seen = [];
	Http::swap(new Factory);
	Http::fake(function (Request $request, array $options) use (&$seen) {
		$seen[] = [$options['timeout'] ?? null, $options['connect_timeout'] ?? null];
		$url = $request->url();

		return match (true) {
			str_starts_with($url, 'https://oauth2.googleapis.com/token') => Http::response(['access_token' => 'tok-1', 'expires_in' => 3600]),
			str_contains($url, '/users/me/profile') => Http::response(['emailAddress' => 'mailbox@example.test']),
			str_contains($url, '/users/me/messages/') => Http::response(['id' => 'a', 'payload' => []]),
			default => Http::response(['messages' => [['id' => 'a']]]),
		};
	});
	$client = app(GmailClient::class);

	$client->assertMailbox();
	$client->listIds('after:1');
	$client->get('a');

	expect([GmailClient::TIMEOUT, GmailClient::CONNECT_TIMEOUT])->toBe([30, 10])
		->and($seen)->toBe(array_fill(0, 4, [30, 10]));    // token, profile, list, get
});

it('refuses to fetch without a configured mailbox', function () use ($fakeGmail) {
	config(['swops.gmail.mailbox' => null]);
	$fakeGmail([]);

	expect(fn () => app(GmailClient::class)->assertMailbox())->toThrow(RuntimeException::class, 'SWOPS_GMAIL_MAILBOX is not set')
		->and(fn () => $this->artisan('swops:fetch-mail')->run())->toThrow(RuntimeException::class, 'SWOPS_GMAIL_MAILBOX is not set');
	Http::assertNothingSent();
});

it('stops when managed_since is not set', function () use ($fakeGmail) {
	config(['swops.managed_since' => null]);
	$fakeGmail([]);

	$this->artisan('swops:fetch-mail')->expectsOutput('managed_since not set')->assertFailed();
	Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/users/me/messages'));
});
