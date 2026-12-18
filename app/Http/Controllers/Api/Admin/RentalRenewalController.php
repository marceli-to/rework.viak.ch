<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SendRentalReminderRequest;
use App\Mail\RentalRenewalReminder;
use App\Models\LicenceOrderItem;
use App\Support\RentalRenewals;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Mail;

/**
 * *Mietlizenzen, die bald auslaufen* under *Bestellungen* ([[RentalRenewals]],
 * #83): the rentals whose year ends soon, and *Erinnerung senden* per line.
 * Sending again is allowed; the row says when the last one went.
 *
 * Each row carries the mail it would send, so the box opens with its text;
 * what the admin leaves there is what goes ([[RentalRenewalReminder]]).
 * Nothing keeps the text: the next reminder starts from the suggestion.
 */
class RentalRenewalController extends Controller
{
	public function index(): JsonResponse
	{
		return response()->json(['data' => RentalRenewals::due()->map(fn (LicenceOrderItem $item) => $this->row($item))->all()]);
	}

	public function remind(SendRentalReminderRequest $request, LicenceOrderItem $item): JsonResponse
	{
		abort_if($item->order->isCancelled(), 422, 'Die Bestellung ist storniert.');

		Mail::to($item->order->user)->send(new RentalRenewalReminder($request->validated('body')));

		$item->forceFill(['reminded_at' => now(), 'reminded_by' => $request->user()->id])->save();

		return response()->json(['data' => $this->row($item->load(['order.user', 'reminder']))]);
	}

	/** @return array<string, mixed> */
	private function row(LicenceOrderItem $item): array
	{
		return [
			'uuid' => $item->uuid,
			'line' => $item->description(),
			'ends' => RentalRenewals::endsOn($item)->toDateString(),
			'order' => ['uuid' => $item->order->uuid, 'number' => $item->order->number],
			'customer' => ['name' => $item->order->user->name, 'email' => $item->order->user->email],
			'mail' => ['subject' => RentalRenewalReminder::SUBJECT, 'body' => RentalRenewalReminder::suggestion($item)],
			'reminded_at' => $item->reminded_at?->toDateString(),
			'reminded_by' => $item->reminder?->name,
		];
	}
}
