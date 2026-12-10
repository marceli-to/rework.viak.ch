<?php

declare(strict_types=1);

namespace App\Swops\Console;

use App\Swops\Models\SupplierArticle;
use Illuminate\Console\Command;

/**
 * Imports the sku to ComLine article map from `comline_articles.json` (sku to `article_no`,
 * `comline_title`, `source_file`, optional `uncertain`). Reads the file the Python builder writes
 * for `flow/articles.py`; upserts by SKU, an uncertain entry is stored unchecked.
 */
final class ImportArticles extends Command
{
	protected $signature = 'swops:import-articles {path : comline_articles.json}';

	protected $description = 'Import the supplier article map (sku to ComLine article no) from JSON';

	public function handle(): int
	{
		$path = (string) $this->argument('path');
		if (! is_file($path)) {
			$this->error("File not found: {$path}");

			return self::FAILURE;
		}
		$data = json_decode((string) file_get_contents($path), true);
		if (! is_array($data)) {
			$this->error("Not a JSON object: {$path}");

			return self::FAILURE;
		}
		$unchecked = 0;
		foreach ($data as $sku => $entry) {
			$checked = ! ($entry['uncertain'] ?? false);
			$unchecked += $checked ? 0 : 1;
			SupplierArticle::updateOrCreate(['sku' => (string) $sku], [
				'article_no' => $entry['article_no'],
				'comline_title' => $entry['comline_title'] ?? null,
				'checked' => $checked,
				'source' => $entry['source_file'] ?? null,
			]);
		}
		$this->line(count($data).' articles, '.$unchecked.' unchecked');

		return self::SUCCESS;
	}
}
