<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Actions\Events\CreateEvent;
use App\Actions\Events\SetEventState;
use App\Actions\Events\UpdateEvent;
use App\Enums\EventState;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveEventRequest;
use App\Http\Requests\Events\SetEventStateRequest;
use App\Http\Resources\Admin\EventFormResource;
use App\Http\Resources\Admin\EventRowResource;
use App\Models\Course;
use App\Models\Event;
use Illuminate\Http\JsonResponse;

/**
 * A course date, for the admin ([[07-dashboard]]). The upcoming ones are listed
 * through the catalogue ([[Admin\CourseController]]); every one of a course
 * here, with its form and what acts on one.
 */
class EventController extends Controller
{
	/**
	 * *Alle Veranstaltungen* of one course — legacy's `course/event/Index.vue`
	 * and its `EventController::get`: upcoming, past and cancelled, each its
	 * own list. Upcoming soonest first, past latest first; cancelled ones in
	 * neither, latest first too. Today counts as upcoming ([[Event::scopeUpcoming]]).
	 */
	public function index(Course $course): JsonResponse
	{
		$events = $course->events()
			->with(['dates', 'location', 'experts'])
			->withCount([
				'bookings' => fn ($query) => $query->active(),
				'bookings as rentals_taken_count' => fn ($query) => $query->active()->where('has_rental', true),
			]);

		$rows = fn ($query) => EventRowResource::collection($query->get())->resolve();

		return response()->json(['data' => [
			'course' => [
				'uuid' => $course->uuid,
				'number' => $course->number,
				'title' => $course->getTranslation('title', 'de'),
			],
			'upcoming' => $rows((clone $events)->active()->upcoming()),
			'past' => $rows((clone $events)->active()->past()),
			'cancelled' => $rows((clone $events)->inState(EventState::Cancelled)->orderByDesc('date')),
		]]);
	}

	public function show(Event $event): EventFormResource
	{
		return new EventFormResource($event->load(['course', 'dates', 'location', 'experts']));
	}

	public function store(SaveEventRequest $request, Course $course, CreateEvent $create): JsonResponse
	{
		$event = $create->execute($course, $request->eventAttributes(), $request->dates(), $request->expertIds());

		return (new EventFormResource($event->load(['course', 'dates', 'location', 'experts'])))
			->response()
			->setStatusCode(201);
	}

	public function update(SaveEventRequest $request, Event $event, UpdateEvent $update): EventFormResource
	{
		$event = $update->execute($event, $request->eventAttributes(), $request->dates(), $request->expertIds());

		return new EventFormResource($event->load(['course', 'dates', 'location', 'experts']));
	}

	public function setState(SetEventStateRequest $request, Event $event, SetEventState $setState): EventRowResource
	{
		$event = $setState->execute($event, $request->state());

		return new EventRowResource($event
			->load(['course', 'dates', 'location', 'experts'])
			->loadCount([
				'bookings' => fn ($query) => $query->active(),
				'bookings as rentals_taken_count' => fn ($query) => $query->active()->where('has_rental', true),
			]));
	}

	/** Only without bookings, as legacy had it; cancelled ones count. */
	public function destroy(Event $event): JsonResponse
	{
		if ($event->bookings()->exists()) {
			return response()->json([
				'message' => 'Diese Veranstaltung hat Buchungen und kann nicht gelöscht werden.',
			], 422);
		}

		$event->delete();

		return response()->json(status: 204);
	}
}
