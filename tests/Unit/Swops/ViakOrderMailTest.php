<?php

declare(strict_types=1);

use App\Swops\Domain\ViakOrderMail;
use Carbon\CarbonImmutable;

function viakMail(array $over = []): array
{
	return array_merge(['id' => 'v1', 'date' => '2026-11-03T10:00:00+01:00', 'from' => 'Verkauf <verkauf@viak.ch>',
		'to' => 'wiesbaden@comline-shop.de', 'cc' => '', 'subject' => 'Bestellung 13042', 'body' => '',
		'thread_id' => null, 'dkim' => null], $over);
}

it('matches a VIAK order mail to ComLine', function () {
	expect(ViakOrderMail::matches(viakMail(), 13042, null))->toBeTrue()
		->and(ViakOrderMail::matches(viakMail(['subject' => '12851 Enscape']), 12851, null))->toBeTrue()
		->and(ViakOrderMail::matches(viakMail(['subject' => 'Bestellung 013042']), 13042, null))->toBeTrue();
});

it('does not match other recipients, senders or numbers', function () {
	expect(ViakOrderMail::matches(viakMail(['to' => 'kunde@example.test']), 13042, null))->toBeFalse()
		->and(ViakOrderMail::matches(viakMail(['from' => 'kunde@example.test']), 13042, null))->toBeFalse()
		->and(ViakOrderMail::matches(viakMail(['subject' => 'Bestellung 130420']), 13042, null))->toBeFalse();
});

it('does not match a mail dated before the order', function () {
	$orderDate = CarbonImmutable::parse('2026-11-03T10:01:00+01:00');
	expect(ViakOrderMail::matches(viakMail(), 13042, $orderDate))->toBeFalse()
		->and(ViakOrderMail::matches(viakMail(), 13042, $orderDate->subMinutes(2)))->toBeTrue();
});

it('counts a mail with an unreadable date', function () {
	$orderDate = CarbonImmutable::parse('2026-11-03T10:01:00+01:00');
	expect(ViakOrderMail::matches(viakMail(['date' => 'not a date']), 13042, $orderDate))->toBeTrue()
		->and(ViakOrderMail::matches(viakMail(['date' => null]), 13042, $orderDate))->toBeTrue();
});

it('reads recipients, cc and senders', function () {
	$mail = viakMail(['to' => 'A <a@example.test>', 'cc' => 'b@comline.de']);
	expect(ViakOrderMail::recipients($mail))->toBe(['a@example.test', 'b@comline.de'])
		->and(ViakOrderMail::isComline('x@comline.de'))->toBeTrue()
		->and(ViakOrderMail::fromComline(viakMail(['from' => 'x@comline-shop.de'])))->toBeTrue()
		->and(ViakOrderMail::isViakSent(viakMail()))->toBeTrue();
});
