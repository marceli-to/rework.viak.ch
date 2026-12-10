<?php

declare(strict_types=1);

use App\Swops\Domain\ComLineMail;
use Tests\Unit\Swops\Fixtures\ComLineBodies as B;

function comlineMail(string $subject, string $body, string $address = ComLineMail::LOGISTICS): array
{
	return ['id' => 'm1', 'date' => '2026-11-03',
		'from' => '"Logistikzentrum (NoReply) | ComLine GmbH" <'.strtoupper($address).'>',
		'to' => 'hallo@example.test', 'subject' => $subject, 'body' => $body, 'thread_id' => 't1'];
}

it('sender', function () {
	expect(ComLineMail::sender(comlineMail('x', '')))->toBe(ComLineMail::LOGISTICS)
		->and(ComLineMail::sender(['subject' => 'x']))->toBe('');
});

it('parse confirmation', function () {
	$m = ComLineMail::parse(comlineMail(B::CONF_SUBJECT, B::CONFIRMATION_BODY));
	expect($m->kind)->toBe('confirmation')
		->and($m->messageId)->toBe('m1')
		->and($m->shopNumber)->toBe(91001)
		->and($m->reference)->toBe('91001 / Muster AG')
		->and($m->comlineOrderNo)->toBe('57000001')
		->and($m->items)->toHaveCount(2)
		->and($m->items[0]->renewal)->toBeTrue()
		->and($m->items[0]->comlineArticle)->toBe('ZS-653192')
		->and($m->items[0]->makerArticle)->toBe('R-MXO-Y')
		->and($m->items[0]->name)->toBe('Maxon One Renewal (NFL) (1Y)')
		->and($m->items[1]->quantity)->toBe(2)
		->and($m->items[1]->renewal)->toBeFalse();
});

it('parse status', function () {
	$m = ComLineMail::parse(comlineMail(B::STATUS_SUBJECT, B::STATUS_BODY));
	expect($m->kind)->toBe('status')
		->and($m->comlineOrderNo)->toBe('57000001')
		->and($m->shipping)->toBe(ComLineMail::ESD)
		->and($m->items)->toHaveCount(1);
});

it('parse invoice', function () {
	$m = ComLineMail::parse(comlineMail(B::INVOICE_SUBJECT, B::INVOICE_BODY, ComLineMail::INVOICES));
	expect($m->kind)->toBe('invoice')
		->and($m->invoiceNo)->toBe('38000001')
		->and($m->items)->toBe([])
		->and($m->shopNumber)->toBe(91001);
});

it('crlf and lf bodies parse too', function () {
	foreach (["\r\n", "\n"] as $sep) {
		$c = ComLineMail::parse(comlineMail(B::CONF_SUBJECT, str_replace("\r", $sep, B::CONFIRMATION_BODY)));
		$s = ComLineMail::parse(comlineMail(B::STATUS_SUBJECT, str_replace("\r", $sep, B::STATUS_BODY)));
		$i = ComLineMail::parse(comlineMail(B::INVOICE_SUBJECT, str_replace("\r", $sep, B::INVOICE_BODY),
			ComLineMail::INVOICES));
		expect($c)->not->toBeNull()->and($c->items)->toHaveCount(2)
			->and($s)->not->toBeNull()->and($s->shipping)->toBe(ComLineMail::ESD)
			->and($i)->not->toBeNull()->and($i->invoiceNo)->toBe('38000001');
	}
});

it('not machine', function () {
	$other = comlineMail(B::CONF_SUBJECT, B::CONFIRMATION_BODY, 'someone@comline-shop.de');
	expect(ComLineMail::parse($other))->toBeNull()
		->and(ComLineMail::classify($other))->toBe('supplier_other')
		->and(ComLineMail::parse(comlineMail(B::CONF_SUBJECT, str_replace('*/R-MXO-Y', 'R-MXO-Y', B::CONFIRMATION_BODY))))->toBeNull()
		->and(ComLineMail::parse(comlineMail(B::STATUS_SUBJECT, str_replace('Versandart:', 'Art:', B::STATUS_BODY))))->toBeNull();
	$m = ComLineMail::parse(comlineMail(B::CONF_SUBJECT, str_replace('91001 / Muster AG', 'Muster AG', B::CONFIRMATION_BODY)));
	expect($m)->not->toBeNull()->and($m->shopNumber)->toBeNull();
	$corr = comlineMail('Ihre ComLine Rechnungskorrektur 38000002 | 1 | 2', B::INVOICE_BODY, ComLineMail::INVOICES);
	expect(ComLineMail::classify($corr))->toBe('invoice_correction')
		->and(ComLineMail::parse($corr))->toBeNull();
	$news = comlineMail('Angebote', 'Hallo', ComLineMail::NEWSLETTER);
	expect(ComLineMail::classify($news))->toBe('newsletter')
		->and(ComLineMail::classify(comlineMail('x', '', 'a@example.test')))->toBe('other')
		->and(ComLineMail::classify(comlineMail(B::CONF_SUBJECT, '', 'a@comline.de')))->toBe('supplier_other');
});

it('order no is exactly eight digits', function () {
	expect(ComLineMail::parse(comlineMail(B::CONF_SUBJECT, str_replace('57000001', '570000012', B::CONFIRMATION_BODY))))->toBeNull();
});

it('unknown subject from a machine sender', function () {
	foreach (['Ihre ComLine Lieferavis 57000001', 'Lieferstatus zu Ihrem ComLine-Auftrag 5700000'] as $subject) {
		$m = comlineMail($subject, B::STATUS_BODY);
		expect(ComLineMail::classify($m))->toBe('machine_unknown')->and(ComLineMail::parse($m))->toBeNull();
	}
	$credit = comlineMail('Ihre ComLine Gutschrift 38000003 | 15000001 | 91001', B::INVOICE_BODY, ComLineMail::INVOICES);
	expect(ComLineMail::classify($credit))->toBe('machine_unknown')->and(ComLineMail::parse($credit))->toBeNull()
		->and(ComLineMail::classify(comlineMail('Ihre ComLine Rechnungskorrektur 38000002 | 1 | 2', B::INVOICE_BODY, ComLineMail::INVOICES)))
		->toBe('invoice_correction')
		->and(ComLineMail::classify(comlineMail('Ihre ComLine Lieferavis 57000001', B::STATUS_BODY, 'someone@comline-shop.de')))
		->toBe('supplier_other');
});

it('renewal by name', function () {
	$body = str_replace('Chaos V-Ray Premium Annual */', 'Chaos V-Ray Premium Annual Renewal */', B::CONFIRMATION_BODY);
	expect(ComLineMail::parse(comlineMail(B::CONF_SUBJECT, $body))->items[1]->renewal)->toBeTrue();
});

it('parses a six-digit reference', function () {
	$body = str_replace('91001 / Muster AG', '013101 / Muster AG', B::CONFIRMATION_BODY);
	expect(ComLineMail::parse(comlineMail(B::CONF_SUBJECT, $body))->shopNumber)->toBe(13101);
});
