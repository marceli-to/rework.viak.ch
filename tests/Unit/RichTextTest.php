<?php

declare(strict_types=1);

use App\Support\RichText;

/*
 * The gate every stored text passes on its way out ([[21-security]], *The
 * output*). Until 2026-12-18 it kept the attributes of every tag it kept.
 */

it('keeps the tags the copy is written in', function () {
	$html = '<h2>Titel</h2><h3>Unter</h3><h4>Klein</h4><p>Ein <strong>fetter</strong>, <b>fetter</b>, <em>kursiver</em>, '
		.'<i>kursiver</i> und <u>unterstrichener</u> Satz.</p><ul><li>eins</li></ul><ol><li>zwei</li></ol><blockquote>Zitat</blockquote>';

	expect((string) RichText::render($html))->toBe($html);
});

it('keeps a link with its address, target, rel and title', function (string $href) {
	$html = '<a href="'.$href.'" target="_blank" rel="noopener" title="Zur Seite">hier</a>';

	expect(html_entity_decode((string) RichText::render($html)))->toBe($html);
})->with([
	'https' => 'https://visualisierungs-akademie.ch/de/angebote/kurse',
	'http' => 'http://example.ch',
	'mailto' => 'mailto:info@example.ch',
	'tel' => 'tel:+41441234567',
	'a path' => '/de/kontakt',
	'a path without its slash' => 'kontakt',
	'a fragment' => '#datenschutz',
]);

it('takes the address off a link that would run script', function (string $href) {
	expect((string) RichText::render('<p><a href="'.$href.'">klick</a></p>'))->toBe('<p><a>klick</a></p>');
})->with([
	'javascript:alert(1)',
	'JaVaScRiPt:alert(1)',
	' &#106;avascript:alert(1)',
	'java&#x09;script:alert(1)',
	'data:text/html,<script>alert(1)</script>',
	'vbscript:msgbox(1)',
]);

it('takes every other attribute off', function () {
	$html = '<p onmouseover="x()" style="position:fixed;inset:0" class="md-p" id="a" data-x="1">Hallo '
		.'<a href="https://example.ch" onclick="x()" style="background:url(javascript:x)">Welt</a></p>'
		.'<ul class="ul-list" data-mark="-"><li style="font-weight:700">eins</li></ul>';

	expect((string) RichText::render($html))
		->toBe('<p>Hallo <a href="https://example.ch">Welt</a></p><ul><li>eins</li></ul>');
});

it('removes a tag that is not on the list and leaves its words where they were', function () {
	expect((string) RichText::render('<div>Ein <span class="x">ganzer</span> Satz.</div><h1>Titel</h1><table><tr><td>Zelle</td></tr></table>'))
		->toBe('Ein ganzer Satz.TitelZelle');
});

it('leaves nothing that loads or runs', function () {
	$out = (string) RichText::render(
		'<script>alert(1)</script><iframe src="https://example.ch"></iframe><img src="x" onerror="alert(1)">'
		.'<svg onload="alert(1)"><circle /></svg><object data="x"></object><embed src="x">'
		.'<form action="/x"><input name="a"><button>los</button></form><p>Text</p>'
	);

	expect($out)->not->toContain('<script', '<iframe', '<img', '<svg', '<object', '<embed', '<form', '<input', '<button', 'onerror', 'onload')
		->and($out)->toEndWith('<p>Text</p>');
});

it('does not cut a long text short', function () {
	// Symfony's default stops reading at 20 000 bytes; two stored messages are longer.
	$html = str_repeat('<p>'.str_repeat('Wort ', 100).'</p>', 60).'<p>Schluss</p>';

	expect(strlen($html))->toBeGreaterThan(20000)
		->and((string) RichText::render($html))->toEndWith('<p>Schluss</p>');
});

it('renders nothing for nothing', function () {
	expect((string) RichText::render(null))->toBe('')
		->and((string) RichText::render(''))->toBe('');
});
