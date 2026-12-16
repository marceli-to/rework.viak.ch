<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\SiteUrl;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * One expert's page — legacy's `ExpertController`, rebuilt ([[09-public-site]]).
 * The list that was its other half is on *Über uns* now ([[AboutController]]).
 */
class ExpertController extends Controller
{
	/**
	 * Resolved by **uuid**, as legacy does; the slug is decorative and a stale
	 * one 301s to the current spelling ([[SiteUrl::expert]]).
	 *
	 * **An expert who is no longer listed 301s to *Über uns***, the page that
	 * lists the experts (2026-12-15, `09-public-site.md` *SEO and GEO*). Expert
	 * pages are indexed and some bring visitors from Google (Oliver Schmid's,
	 * Semrush 2026-12-11); unlisting an expert in the dashboard would have
	 * turned that into a 404. Someone holding the role without a profile never
	 * had a page, and still 404s.
	 */
	public function show(string $slug, string $uuid): View|RedirectResponse
	{
		$expert = User::query()
			->publiclyListedExperts()
			->where('users.uuid', $uuid)
			->with(['expertProfile', 'media', 'eventsAsExpert' => self::teaching(...)])
			->first();

		if ($expert === null) {
			abort_unless(User::query()->where('uuid', $uuid)->whereHas('expertProfile')->exists(), 404);

			return redirect(SiteUrl::about(), 301);
		}

		if ($slug !== SiteUrl::expertSlug($expert)) {
			return redirect(SiteUrl::expert($expert), 301);
		}

		return view('site.experts.show', ['expert' => $expert]);
	}

	/**
	 * The course dates behind the *Kurse* list here and on the cards on *Über uns* — legacy's
	 * `User::getCourses()`, every event of theirs from today on.
	 *
	 * **Three filters legacy does not have**: published, not cancelled, and a
	 * published course. Legacy lists an expert's unpublished and cancelled
	 * dates too, so a course could appear here and 404 when clicked. On the
	 * 2026-09-11 data the filters change nothing — all ten experts list the same
	 * courses either way, checked on 2026-09-24 — so they cost no parity and
	 * close the gap before it opens.
	 *
	 * **Ordered by id, not by date.** Legacy reads the pivot without an order
	 * and gets the dates in the order they were entered, and the de-duplicated
	 * course list inherits it; ordering by date gives the same courses in a
	 * different order on seven of the ten experts. `upcoming()` is not used for
	 * that reason — it orders by date.
	 */
	public static function teaching(BelongsToMany $query): void
	{
		$query
			->published()
			->active()
			->whereDate('events.date', '>=', today())
			->whereHas('course', fn ($course) => $course->published())
			->with('course')
			->orderBy('events.id');
	}
}
