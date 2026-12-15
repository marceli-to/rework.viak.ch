<?php

declare(strict_types=1);

namespace App\Swops\Domain;

/**
 * Match the item lines of a ComLine machine mail to the lines of a shop order. Port of
 * `article_key` and `match_lines` in `flow/articles.py`; the caller passes only the order's
 * ComLine lines (`comline_lines`).
 */
final class Articles
{
	public static function key(?string $article): string
	{
		$key = strtoupper(trim($article ?? ''));

		return str_starts_with($key, 'R-') ? substr($key, 2) : $key;
	}

	/**
	 * @param  list<array{uuid: string, article: ?string, quantity: int}>  $lines
	 * @param  list<MailItem>  $items
	 */
	public static function matchLines(array $lines, array $items): LineMatch
	{
		if ($lines === []) {
			return new LineMatch([], 'no_lines');
		}
		$totals = [];
		$matched = [];
		foreach ($items as $item) {
			$key = self::key($item->makerArticle);
			$found = array_values(array_filter($lines, fn (array $l) => self::key($l['article']) === $key));
			if ($found === []) {
				return new LineMatch([], 'article_unknown', $item->makerArticle);
			}
			if (count($found) > 1) {
				return new LineMatch([], 'lines_ambiguous', $item->makerArticle);
			}
			$matched[$key] = $found[0];
			$totals[$key] = ($totals[$key] ?? 0) + $item->quantity;
		}
		$result = [];
		foreach ($totals as $key => $quantity) {
			$line = $matched[$key];
			if ($quantity !== $line['quantity']) {
				return new LineMatch([], 'quantity_mismatch', $line['article'] ?? '');
			}
			$result[$line['uuid']] = $quantity;
		}

		return new LineMatch($result, null);
	}
}
