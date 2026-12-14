<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * *Wie bist du auf uns aufmerksam geworden?*, counted: the small report that
 * took tracking step 5's place ([[11-tracking]], Oliver asked for it
 * 2026-12-14). Every option in VIAK's order with how many customers picked
 * it, and the texts typed behind *Andere*, most frequent first. All time: the
 * question is asked once per customer, so there is no period to choose.
 */
class HeardFromController extends Controller
{
	public function index(): JsonResponse
	{
		$counts = User::query()->whereNotNull('heard_from')
			->selectRaw('heard_from, count(*) as total')->groupBy('heard_from')
			->pluck('total', 'heard_from');

		$options = collect(config('tracking.heard_from'))
			->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label, 'count' => (int) ($counts[$key] ?? 0)])
			->values();

		// Texts are compared as typed, trimmed and case-folded, so «Youtube» and «youtube » are one row.
		$other = User::query()->where('heard_from', 'andere')->whereNotNull('heard_from_other')
			->pluck('heard_from_other')
			->map(fn (string $text) => trim($text))->filter()
			->groupBy(fn (string $text) => mb_strtolower($text))
			->map(fn ($texts) => ['text' => $texts->first(), 'count' => $texts->count()])
			->sortByDesc('count')->values();

		return response()->json(['data' => [
			'total' => (int) $counts->sum(),
			'options' => $options->all(),
			'other' => $other->all(),
		]]);
	}
}
