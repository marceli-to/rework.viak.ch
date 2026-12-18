{{--
	A line's track (mockup v5 `track()` and `stepCol()`).
	$steps: list<Step>; $size: 'sm' (the list's bar) or 'lg' (the order page, with names and texts);
	$path: the supply path's label, for the block done by hand;
	$pops: on 'lg', step key → ['id' => popover id, 'count' => n] for a step with decisions;
	$elis: on 'lg', for the order's first eLIS line: what its Freigabe shows (`DashboardController::elis()`),
	       with the button «Über eLIS liefern»; $elisWith: for a further eLIS line, the title of that first line.
--}}
@php
	use App\Swops\Dashboard\Format;
	$pops ??= [];
	$elis ??= null;
	$elisWith ??= null;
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
	$decisions = fn ($n) => $n.' '.($n === 1 ? 'Entscheidung' : 'Entscheidungen');
@endphp
@if ($size === 'sm')
	<div class="track" role="img" aria-label="{{ implode('; ', array_map($title, $steps)) }}">
		@foreach ($steps as $st)
			@if ($st->key === 'manual')
				<span class="seg manual" style="grid-column:span 3" title="{{ $title($st) }}"></span>
			@elseif ($st->key === 'approval')
				<span class="seg {{ $st->state }}" style="grid-column:span 3" title="{{ $title($st) }}"></span>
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
						<span class="declink">{{ $decisions($pop['count']) }}</span>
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
					// a step that holds a form cannot itself be a button: its decisions get a link
					$plain = $st->key === 'approval' || ($st->key === 'delivered' && $elis !== null && $elis['delivered']);
				@endphp
				@if ($pop && ! $plain)
					<button type="button" class="step" popovertarget="{{ $pop['id'] }}">
						<span class="seg {{ $st->state }}"></span><span class="name">{{ $label($st) }}</span><span class="state">{{ $word[$st->state] }}</span>@if ($real)<span class="real">{{ $real }}</span>@endif
						<span class="declink">{{ $decisions($pop['count']) }}</span>
					</button>
				@else
					<div class="step{{ $st->key === 'approval' ? ' approval' : '' }}"><span class="seg {{ $st->state }}"></span><span class="name">{{ $label($st) }}</span><span class="state">{{ $word[$st->state] }}</span>@if ($real)<span class="real">{{ $real }}</span>@endif
						@if ($st->key === 'approval' && $elis !== null && $elis['open'])
							<span class="real">{{ $elis['text'] }}@if ($elis['stock'] !== '') · {{ $elis['stock'] }}@endif</span>
							@foreach ($elis['notes'] as $note)<span class="hint">{{ $note }}. Software Ops liefert das nie allein.</span>@endforeach
							@if ($elis['disabled'])
								<span class="hint warn">{{ $elis['disabled'] }}</span>
								<span><button type="button" class="act" disabled>Über eLIS liefern</button></span>
							@else
								<span><button type="button" class="act" popovertarget="elis-confirm">Über eLIS liefern</button></span>
							@endif
						@elseif ($st->key === 'approval' && $elisWith !== null)
							<span class="hint">Wird zusammen mit «{{ $elisWith }}» geliefert.</span>
						@elseif ($st->key === 'delivered' && $elis !== null && $elis['delivered'])
							<span class="real">eLIS-Lieferung {{ $elis['orderId'] ?? 'unter der Bestellnummer' }}</span>
							@if ($elis['mailed'])
								<span class="hint">Mail an Kunde ✓</span>
							@else
								<span class="hint warn">Mail an Kunde fehlt</span>
								<form method="post" action="{{ route('swops.dashboard.elis', $number) }}">@csrf<button type="submit" class="act">Mail an Kunde senden</button></form>
							@endif
						@endif
						@if ($pop)<span><button type="button" class="evdec in-step" popovertarget="{{ $pop['id'] }}">{{ $decisions($pop['count']) }}</button></span>@endif
					</div>
				@endif
			@endif
		@endforeach
	</div>
@endif
