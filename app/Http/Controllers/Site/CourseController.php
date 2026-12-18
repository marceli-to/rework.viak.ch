<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Event;
use App\Support\AnalyticsItem;
use App\Support\CourseFilter;
use App\Support\Recommendations;
use App\Support\SiteUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The public course pages. Server-rendered rather than fetched by the SPA —
 * these are the pages that need to be indexable.
 */
class CourseController extends Controller
{
	/**
	 * **The whole catalogue is rendered; the query string decides what is
	 * hidden.** It used to be a `whereHas` that dropped the rows, which meant
	 * every change of filter was a navigation — and on a phone, where the filter
	 * is a full-screen panel, a navigation closes the panel you are still using.
	 *
	 * So the filtering moved one step later: the server says which courses match
	 * and the view marks the rest `hidden`, which Alpine then takes over
	 * ([[09-public-site]]). The page is still filtered without JavaScript, a
	 * shared link still lands on the same view, and a crawler now sees all of
	 * `/de/kurse` instead of a slice of it.
	 *
	 * The cost is loading 32 rows where a filtered request loaded fewer — which
	 * is what the unfiltered page, by far the common one, already did. It stops
	 * being the right trade the day this list needs pagination.
	 */
	public function index(Request $request): View
	{
		$courses = Course::query()
			->published()
			->with([
				// The card shows a category, the next date, the expert teaching
				// it and the fee — all eager-loaded, or the grid asks per card.
				'categories',
				'media',
				'events' => fn ($query) => $query->published()->active()->upcoming()->with('experts'),
				// The rest are what the filter offers and matches on; loading
				// them here is also what lets the panel offer only the terms
				// some course on the page actually carries.
				'software', 'levels', 'languages', 'tags',
			])
			->ordered()
			->get();

		return view('site.courses.index', [
			'courses' => $courses,
			'filter' => CourseFilter::for($courses, $request->query()),
		]);
	}

	/**
	 * Resolved by the locale's slug rather than a uuid.
	 *
	 * Legacy's route was `/de/kurs/{slug}/{uuid}` and the **uuid** is what
	 * resolved — the slug was decorative, so `/de/kurs/anything/{uuid}` renders
	 * the course on the live site today. The rework resolves by slug and 301s
	 * the uuid form; see `redirectLegacy()` below.
	 */
	public function show(Request $request, string $slug): View
	{
		$course = Course::query()
			->published()
			->where('slug->'.app()->getLocale(), $slug)
			->with([
				'software', 'categories', 'levels', 'media',
				'videos' => fn ($query) => $query->published()->ordered(),
				'events' => fn ($query) => $query->published()->active()->upcoming()
					->with(['dates', 'location', 'experts'])
					// Each row asks how many laptops are left; one count here
					// instead of a query per row ([[Event::rentalsLeft]]).
					->withCount(['bookings as rentals_taken_count' => fn ($query) => $query->active()->where('has_rental', true)]),
			])
			->firstOrFail();

		$user = $request->user();

		return view('site.courses.show', [
			'course' => $course,
			'browse' => $this->browse($course),
			// *Kundenmeinungen*: the published testimonials about this course
			// ([[Course::testimonialsAbout]]).
			'testimonials' => $course->testimonialsAbout()->published()->ordered()->get(),
			// *Das könnte dich auch interessieren*: what VIAK picked in the
			// course's form, as under a software's page ([[Recommendations]];
			// Marcel, 2026-11-25, after the client settled no bundle price).
			'recommended' => Recommendations::for([$course], [$course->id]),
			/*
			 * Two flat id lists rather than a query per card. Both are empty for
			 * a guest, which is the common case and costs nothing.
			 */
			'bookmarked' => $user?->bookmarks()->pluck('events.id')->all() ?? [],
			'booked' => $user?->bookings()->active()->pluck('event_id')->all() ?? [],
			// `view_item`, its dates as the items ([[AnalyticsItem]]).
			'viewItem' => AnalyticsItem::viewItem($course->events
				->filter(fn (Event $event) => $event->state->acceptsBookings())
				->map(fn (Event $event) => AnalyticsItem::course($event->setRelation('course', $course)))
				->values()->all()),
		]);
	}

	/**
	 * The previous and next course in the catalogue, for the pair of arrows at
	 * the foot of the page.
	 *
	 * **It wraps.** Legacy's `getBrowse()` sends the first course's *previous*
	 * to the last one and the last course's *next* to the first, rather than
	 * hiding an arrow, so the pair is always two links. It returns nothing at
	 * all when there is only one course to browse.
	 *
	 * Ordered by the catalogue's own order, which is the same list `index()`
	 * renders — so the arrows walk the page the visitor came from.
	 *
	 * @return array{prev: Course, next: Course}|null
	 */
	private function browse(Course $course): ?array
	{
		$ids = Course::query()->published()->ordered()->pluck('id')->all();

		if (count($ids) <= 1) {
			return null;
		}

		$at = array_search($course->id, $ids, true);

		if ($at === false) {
			return null;
		}

		$courses = Course::query()
			->whereIn('id', [
				$ids[$at - 1] ?? end($ids),
				$ids[$at + 1] ?? $ids[0],
			])
			->get()
			->keyBy('id');

		return [
			'prev' => $courses[$ids[$at - 1] ?? end($ids)],
			'next' => $courses[$ids[$at + 1] ?? $ids[0]],
		];
	}

	/**
	 * Legacy's `/de/kurse`, 301 to `/de/angebote/kurse` with its query
	 * string, so a filtered link stays filtered ([[14-angebote]]).
	 */
	public function redirectList(Request $request): RedirectResponse
	{
		$query = $request->getQueryString();

		return redirect(SiteUrl::courses().($query ? "?{$query}" : ''), 301);
	}

	/** `/de/kurs/{slug}`, 301 to `/de/angebote/kurse/{slug}`: no lookup, one hop. */
	public function redirectSlug(string $slug): RedirectResponse
	{
		return redirect(SiteUrl::course($slug), 301);
	}

	/**
	 * The indexed legacy URL, 301'd to the slug form.
	 *
	 * Resolves by **uuid**, exactly as legacy did, because that is the half of
	 * the old URL that identifies anything — and because a slug can be edited
	 * while the uuid cannot. `01-schema.md` carries legacy uuids across rather
	 * than regenerating them, precisely so links like this keep working.
	 *
	 * About 60 URLs across the site depend on this, so it is small; it is also
	 * the difference between keeping three years of ranking and starting again.
	 *
	 * **A course we hold but do not publish 301s to the course list**, as an
	 * unlisted expert does to Über uns ([[ExpertController]]). Search Console's
	 * export before the switch had four such URLs answering 404, *Facebook &
	 * Instagram Ads* with 931 impressions ([[18-seo]], *Search Console
	 * baseline*). Published again, the course takes its URL back by itself. A
	 * uuid we never had stays a 404; so does a deleted course, which `query()`
	 * leaves out.
	 */
	public function redirectLegacy(string $slug, string $uuid): RedirectResponse
	{
		$course = Course::query()->where('uuid', $uuid)->firstOrFail();

		if (! $course->publish) {
			return redirect(SiteUrl::courses(), 301);
		}

		return redirect(
			SiteUrl::course($course->getTranslation('slug', app()->getLocale())),
			301,
		);
	}
}
