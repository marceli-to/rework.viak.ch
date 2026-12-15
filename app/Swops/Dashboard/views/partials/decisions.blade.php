{{--
	One overlay of Software Ops' decisions (mockup v5 `decPop` and `decItem`), opened by a popover button.
	$id, $title, $sub, $entries (list<Review\Entry>). Decisions to act or hand on come first, those that
	needed nothing are folded away. Every value is escaped: mail text is untrusted.
--}}
@php
	use App\Swops\Dashboard\EntryText;
	use App\Swops\Dashboard\Format;
	$words = new EntryText;
	$sorted = collect($entries)->sortBy(fn ($e) => $e->moment->getTimestamp())->values();
	$main = $sorted->reject(fn ($e) => $e->kind === 'done')->values();
	$folded = $sorted->filter(fn ($e) => $e->kind === 'done')->values();
	$shadow = $sorted->contains(fn ($e) => $words->shadow($e));
	$n = $folded->count();
	$foldedSummary = ($main->isEmpty() ? ($n === 1 ? '1 Entscheidung' : "{$n} Entscheidungen") : ($n === 1 ? 'Eine weitere Entscheidung' : "{$n} weitere Entscheidungen")).': schon erledigt, nichts zu tun';
@endphp
<div class="dec-pop" id="{{ $id }}" popover role="dialog" aria-labelledby="{{ $id }}-h">
	<div class="pop-h">
		<div><h3 id="{{ $id }}-h">{{ $title }}</h3><p class="pop-sub">{{ $sub }}</p></div>
		<button type="button" class="pop-x" popovertarget="{{ $id }}" popovertargetaction="hide">Schliessen</button>
	</div>
	@if ($shadow)
		<p class="pop-note">Schattenbetrieb: was mit «Schatten» markiert ist, hat Software Ops nur aufgezeichnet und nicht getan.</p>
	@endif
	@foreach ([[$main, false], [$folded, true]] as [$group, $isFolded])
		@continue($group->isEmpty())
		@if ($isFolded)<details class="folded"><summary>{{ $foldedSummary }}</summary>@endif
		<ol class="decs">
			@foreach ($group as $e)
				@php
					$action = $e->action ?? [];
					$data = $action['data'] ?? [];
					$isShadow = $words->shadow($e);
				@endphp
				<li class="dec{{ $isShadow ? ' would' : '' }}">
					<div class="dec-h"><span class="chip so">Software Ops</span><span class="rule">{{ $words->label($e) }}</span><span>{{ Format::when($e->moment) }}</span>@if ($isShadow)<span class="tag">Schatten</span>@endif</div>
					<p class="dec-t">{{ $words->text($e) }}</p>
					@if ($cmp = $words->comparison($e, $stepDone ?? false))<p class="dec-c">{{ $cmp }}</p>@endif
					@if ($why = $words->reason($e))<p class="dec-r">{{ $why }}</p>@endif
					@if (filled($e->detail))<p class="dec-r">{{ $e->detail }}</p>@endif
					@if (filled($data['summary'] ?? null))<p class="dec-r"><b>Zusammenfassung:</b> {{ $data['summary'] }}</p>@endif
					@if (filled($data['suggested_next_step'] ?? null))<p class="dec-r"><b>Vorschlag:</b> {{ $data['suggested_next_step'] }}</p>@endif
					@if (filled($action['subject'] ?? null) || filled($action['body'] ?? null))
						<details class="mail"><summary>Mail ansehen</summary><div class="mailbox"><span class="mh">An: {{ implode(', ', (array) ($action['to'] ?? [])) }}</span><span class="mh">Betreff: {{ $action['subject'] ?? '' }}</span><span class="mb">{{ $action['body'] ?? '' }}</span></div></details>
					@endif
				</li>
			@endforeach
		</ol>
		@if ($isFolded)</details>@endif
	@endforeach
</div>
