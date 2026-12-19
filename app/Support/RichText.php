<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\HtmlString;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Renders editor HTML. The content is admin-authored, but it is still rendered
 * unescaped, so it goes through an allowlist of tags **and of attributes** on
 * the way out ([[21-security]], *The output*).
 *
 * Until 2026-12-18 this was `strip_tags` with the same list of tags, which
 * keeps every attribute of a tag it keeps: `<a href="javascript:…">` and
 * `<p onmouseover="…">` came through. Everything written since the editors
 * arrived is cleaned on the way in ([[MessageHtml]], [[EditorHtml]]), but the
 * messages API was not until that day, and the messages and the copy ported
 * from legacy never passed either. This is the one gate all of it shares, in
 * the page, in the dashboard and in the mails.
 *
 * What it keeps is what `strip_tags` kept, so that nothing reads differently:
 * the same fifteen tags, and a tag that is not on the list is removed **with
 * its text left in place** (`Block`, not Symfony's default `Drop`: the ported
 * copy holds 135 `<span>` whose words belong to their sentence). Of the
 * attributes only a link's `href`, `target`, `rel` and `title` stay, and an
 * `href` only as `http`, `https`, `mailto`, `tel` or a relative path.
 *
 * Measured on production's data that day, old output against new, with the
 * server's PHP 8.3: 723 stored values in 14 columns hold markup. **No text
 * and no sequence of tags differs in any of them.** Twelve old messages lose
 * the inline styles and classes a paste from another program left behind
 * (`p.style` 130 times, `p.class` 91), and read in the site's own type from
 * here on. Four messages of 2023 and 2024 lose the `href` of a link that
 * never worked (`%22https:/…`, a quotation mark pasted into the address).
 *
 * The markup is written out again from the parsed tree, so its spelling
 * changes where its meaning does not: `<br>` leaves as `<br />`, and a `+`,
 * `@` or `=` in an address as its entity (`tel:&#43;41…`), which a browser
 * and a mail client read back as the character.
 *
 * No limit on the length: Symfony cuts its input at 20 000 bytes by default,
 * and two stored messages are longer.
 *
 * One difference between here and the server: PHP 8.4 parses with its own
 * HTML5 parser, PHP 8.3 with masterminds/html5, which swallows a `<` that
 * opens no tag (`3 < 4` reads `3  4`). No stored value has one, and what the
 * editors store is `&lt;`.
 */
final class RichText
{
	private const ELEMENTS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote'];

	private static ?HtmlSanitizer $sanitizer = null;

	public static function render(?string $html): HtmlString
	{
		return new HtmlString(self::sanitizer()->sanitize((string) $html));
	}

	private static function sanitizer(): HtmlSanitizer
	{
		if (self::$sanitizer !== null) {
			return self::$sanitizer;
		}

		$config = (new HtmlSanitizerConfig)
			->defaultAction(HtmlSanitizerAction::Block)
			->withMaxInputLength(-1);

		foreach (self::ELEMENTS as $element) {
			$config = $config->allowElement($element);
		}

		$config = $config
			->allowElement('a', ['href', 'target', 'rel', 'title'])
			->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
			->allowRelativeLinks();

		return self::$sanitizer = new HtmlSanitizer($config);
	}
}
