<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Media;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Alt texts for the pictures on the public site, from
 * `database/data/media-alts.json` ([[09-public-site]], *Alt texts per image*,
 * 2026-12-16).
 *
 * 661 of 737 images on production had none. The file holds one text per
 * picture that a public page showed that day, keyed by the file name, which is
 * what a media row and the page's URL share: written by looking at each image,
 * with the page's keyword in it where one fits (the software, *Kurs*,
 * *Innenvisualisierung*). The people's portraits are not in it; their cards
 * and pages name them already.
 *
 * **It fills, never overwrites**: an image whose alt text someone set in the
 * dashboard keeps it. Reports by default, saves with `--write`; a rerun finds
 * nothing to do.
 */
class ImportMediaAlts extends Command
{
	protected $signature = 'media:import-alts {--write : Save the alt texts; without it, only report}';

	protected $description = 'Give the public pictures without an alt text the one written for them';

	public function handle(): int
	{
		/** @var array<string, string> $alts */
		$alts = json_decode((string) file_get_contents(database_path('data/media-alts.json')), true, flags: JSON_THROW_ON_ERROR);

		$filled = 0;
		$missing = [];

		foreach ($alts as $file => $alt) {
			$empty = Media::query()
				->where('file', $file)
				->where(fn (Builder $query) => $query->whereNull('alt')->orWhere('alt', ''))
				->get();

			if ($empty->isEmpty() && ! Media::query()->where('file', $file)->exists()) {
				$missing[] = $file;

				continue;
			}

			foreach ($empty as $media) {
				$this->option('write') && $media->update(['alt' => $alt]);
				$filled++;
			}
		}

		if ($missing !== []) {
			$this->components->warn(count($missing).' files are not in the media table: '.implode(', ', $missing));
		}

		$this->components->info($this->option('write')
			? "{$filled} images given an alt text."
			: "{$filled} images would get an alt text. Run again with --write to save.");

		return self::SUCCESS;
	}
}
