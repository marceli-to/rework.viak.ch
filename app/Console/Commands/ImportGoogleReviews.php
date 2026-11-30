<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Software;
use App\Models\Testimonial;
use Illuminate\Console\Command;

/**
 * **Kundenmeinungen from Google** (VIAK, 2026-11-30, [[04-content]]):
 * `database/data/google-reviews.csv`, the Elfsight export of the Google
 * reviews VIAK sent as Excel, as testimonials. A one-off, run on staging,
 * from where `content:export` carries them to production with the rest.
 *
 * The file holds only the reviews with a text (79 of 102; stars alone make
 * no quote), each mapped by hand to the Angebot its text names: *Angebot*
 * is the software's German title, empty for a review that names none (it
 * is then *Allgemein* and shows where it is picked). *Publizieren* is *nein*
 * for the three in English and the one with three stars. Quotes are the
 * reviewers' own words, line breaks joined; the context is *Google-Bewertung*.
 *
 * An Angebot that is not found stops the run before anything is written.
 * Rerunnable: a review whose name and quote are already there is skipped.
 */
class ImportGoogleReviews extends Command
{
	protected $signature = 'catalogue:testimonials {--dry-run : Report what would be added without writing}';

	protected $description = 'Add the Google reviews in database/data/google-reviews.csv as testimonials';

	public function handle(): int
	{
		$rows = $this->rows();
		$angebote = [];

		foreach (array_unique(array_filter(array_column($rows, 'angebot'))) as $title) {
			$software = Software::query()->get()->first(
				fn (Software $software) => mb_strtolower((string) $software->getTranslation('title', 'de', false)) === mb_strtolower($title),
			);

			if ($software === null) {
				$this->components->error("{$title}: no Angebot with this title. Nothing written.");

				return self::FAILURE;
			}

			$angebote[$title] = $software;
		}

		$added = 0;
		$skipped = 0;
		$order = [];

		foreach ($rows as $row) {
			$subject = $angebote[$row['angebot']] ?? null;

			$exists = Testimonial::query()->where('name', $row['name'])->get()
				->contains(fn (Testimonial $t) => $t->getTranslation('quote', 'de', false) === $row['text']);

			if ($exists) {
				$skipped++;

				continue;
			}

			// After what the Angebot (or *Allgemein*) already has, newest first as the file is.
			$key = $subject?->id ?? 0;
			$order[$key] ??= (int) Testimonial::query()
				->where('subject_type', $subject ? $subject->getMorphClass() : null)
				->where('subject_id', $subject?->id)
				->max('order');

			if (! $this->option('dry-run')) {
				Testimonial::create([
					'quote' => ['de' => $row['text']],
					'name' => $row['name'],
					'context' => ['de' => 'Google-Bewertung'],
					'publish' => $row['publish'],
					'order' => ++$order[$key],
					'subject_type' => $subject?->getMorphClass(),
					'subject_id' => $subject?->id,
				]);
			}

			$added++;
		}

		$this->components->info(($this->option('dry-run') ? 'Would add ' : 'Added ')."{$added} testimonials, {$skipped} already there.");

		return self::SUCCESS;
	}

	/** @return list<array{name: string, angebot: string, publish: bool, text: string}> */
	private function rows(): array
	{
		$handle = fopen(database_path('data/google-reviews.csv'), 'r');
		$rows = [];
		$header = true;

		while (($row = fgetcsv($handle, null, ';', '"', '')) !== false) {
			if ($header) {
				$header = false;

				continue;
			}

			if (count($row) >= 7 && trim($row[6]) !== '') {
				$rows[] = [
					'name' => trim($row[3]),
					'angebot' => trim($row[4]),
					'publish' => trim($row[5]) === 'ja',
					'text' => trim($row[6]),
				];
			}
		}

		fclose($handle);

		return $rows;
	}
}
