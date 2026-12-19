@extends('swops::layout')

@section('title', 'Bestellungen')

@php
	use App\Swops\Dashboard\Format;
	use App\Swops\Dashboard\Listing;
	$chip = ['Software Ops' => 'so', 'Claude' => 'claude', 'Team' => 'team'];
	$moment = fn ($t) => $t === null ? 'noch nie' : (Format::day($t) === Format::day($now) ? 'um '.Format::time($t) : 'am '.Format::at($t));
	$counts = $result['counts'];
	$head = $listing->tab === 'offen' ? 'naechster' : 'geliefert';
@endphp

@section('content')
	<section class="intro wrap">
		<h1>Bestellungen</h1>
		<p class="stand">Stand {{ Format::when($now) }}. Mails geholt {{ $moment($fetched) }}, Tagesprüfung {{ $moment($checked) }}.</p>
		@if ($lowStock)
			<p class="stand low">eLIS-Lager knapp: @foreach ($lowStock as $product => $left){{ $product }} {{ $left }}@if (! $loop->last), @endif @endforeach. Bitte bei McNeel Europe nachbestellen.</p>
		@endif
	</section>

	<section class="wrap" aria-label="Bestellungen">
		<div class="bar">
			<nav class="tabs" aria-label="Liste" data-live="tabs">
				<a href="{{ $listing->url(['liste' => 'offen', 'zeigen' => 'alle', 'sort' => 'naechster', 'umgekehrt' => null, 'seite' => 1]) }}" @if ($listing->tab === 'offen') aria-current="page" @endif>Offen<span class="n">{{ $counts['offen'] }}</span></a>
				<a href="{{ $listing->url(['liste' => 'erledigt', 'zeigen' => 'alle', 'sort' => 'geliefert', 'umgekehrt' => null, 'seite' => 1]) }}" @if ($listing->tab === 'erledigt') aria-current="page" @endif>Erledigt<span class="n">{{ $counts['erledigt'] }}</span></a>
			</nav>
			<form class="search" method="get" action="{{ route('swops.dashboard') }}" role="search">
				<label for="suche">Suchen</label>
				<input type="search" id="suche" name="suche" value="{{ $listing->search }}" placeholder="Nummer, Name, Firma, Ort, Produkt" autocomplete="off" maxlength="100">
				@if ($listing->tab !== 'offen')<input type="hidden" name="liste" value="{{ $listing->tab }}">@endif
				@if ($listing->filter !== 'alle')<input type="hidden" name="zeigen" value="{{ $listing->filter }}">@endif
				@if ($listing->sort !== Listing::sortsFor($listing->tab)[0])<input type="hidden" name="sort" value="{{ $listing->sort }}">@endif
				@if ($listing->reverse)<input type="hidden" name="umgekehrt" value="1">@endif
			</form>
		</div>

		<div data-live="filter">
		@if ($listing->tab === 'offen')
			<nav class="chips" aria-label="Filter">
				<span class="lbl">Zeigen:</span>
				@foreach (Listing::FILTERS as $key => $label)
					<a href="{{ $listing->url(['zeigen' => $key, 'seite' => 1]) }}" @if ($listing->filter === $key) aria-current="true" @endif>@if ($key === 'haengt')<span class="stuck-dot" aria-hidden="true"></span>@endif{{ $label }}<span class="n">{{ $counts[$key] }}</span></a>
				@endforeach
			</nav>
		@else
			<p class="found">Alle gelieferten Bestellungen, seit Software Ops läuft.</p>
		@endif
		</div>

		<form class="sortsel" method="get" action="{{ route('swops.dashboard') }}" data-live="sort">
			@if ($listing->tab !== 'offen')<input type="hidden" name="liste" value="{{ $listing->tab }}">@endif
			@if ($listing->filter !== 'alle')<input type="hidden" name="zeigen" value="{{ $listing->filter }}">@endif
			@if ($listing->search !== '')<input type="hidden" name="suche" value="{{ $listing->search }}">@endif
			<label for="sortierung">Sortieren</label>
			<select id="sortierung" name="sort" onchange="this.form.requestSubmit()">
				@foreach ($listing->sorts() as $key)
					@foreach ([false, true] as $rev)
						<option value="{{ $key }}{{ $rev ? '-umgekehrt' : '' }}" @selected($listing->sort === $key && $listing->reverse === $rev)>{{ Listing::SORTS[$key][0] }}, {{ Listing::SORTS[$key][$rev ? 2 : 1] }}</option>
					@endforeach
				@endforeach
			</select>
			<noscript><button type="submit">Sortieren</button></noscript>
		</form>

		<div data-live="results">
		@if ($result['total'] > 0)
			<div role="table" aria-label="Bestellungen">
			<div class="cols" role="row">
				@foreach (['bestellung', 'kunde'] as $key)
					@include('swops::partials.head', ['key' => $key, 'right' => false])
				@endforeach
				<span role="columnheader">Position</span>
				<span class="steps" role="columnheader" aria-label="Schritte">@foreach (Format::STEPS as $label)<span>{{ $label }}</span>@endforeach</span>
				@include('swops::partials.head', ['key' => $head, 'right' => false])
				@include('swops::partials.head', ['key' => 'chf', 'right' => true])
			</div>

			@foreach ($result['rows'] as $row)
				@php $o = $row->order; @endphp
				<div class="row{{ $row->next->stuck ? ' is-stuck' : '' }}" role="row">
					<div class="num" role="cell"><a href="{{ route('swops.dashboard.order', $o->number()) }}">{{ $o->number() }}</a><span class="sub">{{ Format::when($o->date()) }}</span></div>
					<div role="cell"><span>{{ $o->buyerName() }}</span>@if ($o->company())<span class="sub">{{ $o->company() }}</span>@endif</div>
					<div class="lines" role="cell" aria-colspan="2">
						@foreach ($lines[$o->number()] as $l)
							<div><span>{{ $l['line']->quantity() }} × {{ $l['line']->title() }}</span><span class="sub">{{ $l['path'] }}</span></div>
							@include('swops::partials.track', ['steps' => $l['steps'], 'size' => 'sm', 'path' => $l['path']])
						@endforeach
					</div>
					@if ($row->next->done())
						<div class="now done" role="cell"><span class="txt"><span class="nl">Geliefert am </span>{{ Format::when($row->next->deliveredAt) }}</span></div>
					@else
						<div class="now" role="cell">
							@if ($row->next->who)<span class="chip {{ $chip[$row->next->who] ?? '' }}">{{ $row->next->who }}</span>@endif<span class="txt">@if ($row->next->stuck)<b>{{ $row->next->text }}</b>@else{{ $row->next->text }}@endif</span>
							@if ($row->next->more)<span class="sub">und {{ $row->next->more }} {{ $row->next->more === 1 ? 'weitere Position' : 'weitere Positionen' }}</span>@endif
						</div>
					@endif
					<div class="amount" role="cell"><span><span class="nl">CHF </span>{{ Format::chf($o->grandTotal()) }}</span><span class="sub">{{ Format::method($o->order()->invoice) }}</span></div>
				</div>
			@endforeach
			</div>

			@if ($result['pages'] > 1)
				@php
					$from = ($result['page'] - 1) * Listing::PER_PAGE + 1;
					$to = min($result['page'] * Listing::PER_PAGE, $result['total']);
				@endphp
				<nav class="pager" aria-label="Seiten">
					<span>{{ $from }}–{{ $to }} von {{ $result['total'] }}</span>
					<span class="pages">
						@if ($result['page'] > 1)<a href="{{ $listing->url(['seite' => $result['page'] - 1]) }}">Zurück</a>@else<span class="off">Zurück</span>@endif
						@for ($p = 1; $p <= $result['pages']; $p++)
							<a href="{{ $listing->url(['seite' => $p]) }}" aria-label="Seite {{ $p }}" @if ($p === $result['page']) aria-current="page" @endif>{{ $p }}</a>
						@endfor
						@if ($result['page'] < $result['pages'])<a href="{{ $listing->url(['seite' => $result['page'] + 1]) }}">Weiter</a>@else<span class="off">Weiter</span>@endif
					</span>
				</nav>
			@endif
		@elseif (! $managed)
			<p class="empty">Software Ops führt noch keine Bestellungen.</p>
		@elseif ($listing->search !== '')
			<p class="empty">Keine Bestellung passt zur Suche «{{ $listing->search }}».</p>
		@else
			<p class="empty">Keine Bestellungen in dieser Auswahl.</p>
		@endif
		</div>

		<div class="legend" aria-label="Legende">
			<span><span class="seg done"></span>erledigt</span>
			<span><span class="seg so"></span>von Software Ops erledigt</span>
			<span><span class="seg wait"></span>wartet</span>
			<span><span class="seg stuck"></span>hängt</span>
			<span><span class="seg todo"></span>noch nicht</span>
			<span><span class="seg manual"></span>von Hand, nicht automatisiert</span>
		</div>
	</section>

	{{-- Live search: while typing, fetch the same page with the new search and swap in the parts
	     marked data-live, so the field keeps its focus. Without JavaScript, Enter submits the form. --}}
	<script>
		(() => {
			const input = document.getElementById('suche');
			if (!input) return;
			let timer, pending, last = input.value;
			const run = async () => {
				if (input.value === last) return;
				last = input.value;
				const url = new URL(input.form.action, location.href);
				for (const [k, v] of new FormData(input.form)) if (v !== '') url.searchParams.set(k, v);
				pending?.abort();
				pending = new AbortController();
				try {
					const res = await fetch(url, {signal: pending.signal, headers: {Accept: 'text/html'}});
					if (!res.ok) return;
					const fresh = new DOMParser().parseFromString(await res.text(), 'text/html');
					for (const part of fresh.querySelectorAll('[data-live]')) {
						document.querySelector(`[data-live="${part.dataset.live}"]`)?.replaceWith(part);
					}
					history.replaceState(null, '', url);
				} catch (e) {
					if (e.name !== 'AbortError') throw e;
				}
			};
			input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(run, 250); });
			input.form.addEventListener('submit', (e) => { e.preventDefault(); clearTimeout(timer); run(); });
		})();
	</script>
@endsection
