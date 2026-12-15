{{--
	A line's track (mockup v5 `track()` and `stepCol()`).
	$steps: list<Step>; $size: 'sm' (the list's bar) or 'lg' (the order page, with names and texts);
	$path: the supply path's label, for the block done by hand;
	$pops: on 'lg', step key → ['id' => popover id, 'count' => n] for a step with decisions.
--}}
@php
	use App\Swops\Dashboard\Format;
	$pops ??= [];
	$word = ['done' => 'erledigt', 'so' => 'erledigt', 'wait' => 'wartet', 'stuck' => 'hängt', 'todo' => 'noch nicht', 'manual' => 'von Hand'];
	$label = fn ($st) => $st->key === 'manual' ? 'Bestellt bis Lizenz' : Format::STEPS[$st->key];
	$title = function ($st) use ($word, $label, $path) {
		if ($st->key === 'manual') {
			return "Von Hand über {$path}";
		}
		$t = $label($st).': '.($st->state === 'so' ? 'von Software Ops erledigt' : $word[$st->state]);
		if ($st->done() && $st->actor !== null) {
			$t .= ', '.$st->actor.($st->at ? ', '.Format::when($st->at) : '');
		} elseif (in_array($st->state, ['wait', 'stuck'], true) && $st->actor !== null) {
			$t .= ', dran: '.$st->actor;
		}

		return $t;
	};
@endphp
@if ($size === 'sm')
	<div class="track" role="img" aria-label="{{ implode('; ', array_map($title, $steps)) }}">
		@foreach ($steps as $st)
			@if ($st->key === 'manual')
				<span class="seg manual" style="grid-column:span 3" title="{{ $title($st) }}"></span>
			@else
				<span class="seg {{ $st->state }}" title="{{ $title($st) }}"></span>
			@endif
		@endforeach
	</div>
@else
	<div class="track-lg">
		@foreach ($steps as $st)
			@if ($st->key === 'manual')
				@php $pop = $pops['manual'] ?? null; @endphp
				@if ($pop)
					<button type="button" class="step manual" popovertarget="{{ $pop['id'] }}"><span class="seg manual"></span><span class="name">Bestellt bis Lizenz</span><span class="real">Von Hand über {{ $path }}. Software Ops verfolgt diesen Bezugsweg noch nicht.</span>
						<span class="declink">{{ $pop['count'] }} {{ $pop['count'] === 1 ? 'Entscheidung' : 'Entscheidungen' }}</span>
					</button>
				@else
					<div class="step manual"><span class="seg manual"></span><span class="name">Bestellt bis Lizenz</span><span class="real">Von Hand über {{ $path }}. Software Ops verfolgt diesen Bezugsweg noch nicht.</span></div>
				@endif
			@else
				@php
					$real = null;
					if ($st->done() && $st->actor !== null) {
						$real = $st->actor.($st->at ? ', '.Format::when($st->at) : '');
					} elseif (in_array($st->state, ['wait', 'stuck'], true) && $st->actor !== null) {
						$real = 'Dran: '.$st->actor;
					}
					$pop = $pops[$st->key] ?? null;
				@endphp
				@if ($pop)
					<button type="button" class="step" popovertarget="{{ $pop['id'] }}">
						<span class="seg {{ $st->state }}"></span><span class="name">{{ $label($st) }}</span><span class="state">{{ $word[$st->state] }}</span>@if ($real)<span class="real">{{ $real }}</span>@endif
						<span class="declink">{{ $pop['count'] }} {{ $pop['count'] === 1 ? 'Entscheidung' : 'Entscheidungen' }}</span>
					</button>
				@else
					<div class="step"><span class="seg {{ $st->state }}"></span><span class="name">{{ $label($st) }}</span><span class="state">{{ $word[$st->state] }}</span>@if ($real)<span class="real">{{ $real }}</span>@endif</div>
				@endif
			@endif
		@endforeach
	</div>
@endif
