<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Software;
use App\Models\Testimonial;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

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
 * reviewers' own words, line breaks joined; no context (Marcel, 2026-11-30:
 * the first run's *Google-Bewertung* was taken off again).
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

		$all = Software::query()->get();
		$missing = [];

		foreach (array_unique(array_filter(array_column($rows, 'angebot'))) as $title) {
			// By title, else by slug: a title VIAK reworded keeps its slug.
			$software = $all->first(fn (Software $s) => mb_strtolower((string) $s->getTranslation('title', 'de', false)) === mb_strtolower($title))
				?? $all->first(fn (Software $s) => $s->getTranslation('slug', 'de', false) === Str::slug($title));

			if ($software === null) {
				$missing[] = $title;

				continue;
			}

			$angebote[$title] = $software;
		}

		if ($missing !== []) {
			foreach ($missing as $title) {
				$word = mb_strtolower(mb_substr($title, 0, 6));
				$near = $all->map(fn (Software $s) => (string) $s->getTranslation('title', 'de', false))
					->filter(fn (string $t) => str_contains(mb_strtolower($t), $word))->implode(', ');
				$this->components->error("{$title}: no Angebot with this title or slug.".($near !== '' ? " Close: {$near}" : ''));
			}

			$this->line('  Nothing written. Fix the Angebot column in database/data/google-reviews.csv.');

			return self::FAILURE;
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
