@extends('swops::layout')

@section('title', 'Bestellung '.$view->number())

@php
	use App\Swops\Dashboard\Format;
	$chip = ['Software Ops' => 'so', 'Claude' => 'claude', 'Team' => 'team'];
	$order = $view->order();
	$invoice = $order->invoice;
	$pay = $lines[0]['steps'][0] ?? null;
	$payment = Format::method($invoice).', '.match (true) {
		$pay !== null && $pay->done() => 'bezahlt'.($pay->at ? ' am '.Format::day($pay->at) : ''),
		$overdue => 'überfällig',
		default => 'offen',
	};
	$city = $order->invoice_address['city'] ?? $order->user?->city;
	$cancelled = $order->cancelled_at !== null;
	$elisFirst = $elis === null ? null : collect($lines)->first(fn ($l) => $l['line']->uuid() === $elis['line'])['line']->title();
@endphp

@section('content')
	<section class="wrap">
		<a class="back" href="{{ $back }}">Alle Bestellungen</a>
		@if (session('swops_ok'))<p class="flash ok" role="status">{{ session('swops_ok') }}</p>@endif
		@if (session('swops_error'))<p class="flash error" role="alert">{{ session('swops_error') }}</p>@endif
		<div class="dhead">
			<h1>Bestellung {{ $view->number() }}</h1>
			<p class="who">{{ implode(', ', array_filter([$view->buyerName(), $view->company(), $city], 'filled')) }}</p>
			@if ($cancelled)
				<p class="now-big done"><span class="k">Nächster Schritt</span>Keiner, die Bestellung ist storniert.</p>
			@elseif ($next->done())
				<p class="now-big done"><span class="k">Nächster Schritt</span>Keiner, geliefert am {{ Format::day($next->deliveredAt) }} um {{ Format::time($next->deliveredAt) }}.</p>
			@else
				<p class="now-big{{ $next->stuck ? ' stuck' : '' }}"><span class="k">Nächster Schritt</span>@if ($next->who)<span class="chip {{ $chip[$next->who] ?? '' }}">{{ $next->who }}</span>@endif @php $sentence = rtrim($next->text, '.').'.'; @endphp @if ($next->stuck)<b>{{ $sentence }}</b>@else{{ $sentence }}@endif @if ($next->context){{ $next->context }}@endif @if ($next->more)Dazu {{ $next->more === 1 ? 'eine weitere Position' : $next->more.' weitere Positionen' }}, siehe unten.@endif</p>
			@endif
		</div>

		<div class="facts">
			<div><span class="k">Datum</span>{{ Format::when($view->date()) }}</div>
			<div><span class="k">Kunde</span>{{ $view->customerName() }}</div>
			<div><span class="k">Lizenzen an</span>{{ $view->deliveryEmail() ?? '–' }}</div>
			<div><span class="k">Rechnung</span>@if ($invoice){{ $invoice->number }}, CHF {{ Format::chf($view->grandTotal()) }}@else – @endif</div>
			<div><span class="k">Zahlung</span>{{ $payment }}</div>
		</div>

		<h2 class="sec">Positionen</h2>
		@foreach ($lines as $i => $l)
			@php
				$line = $l['line'];
				$state = $line->state();
				$comline = $line->supplierPath() === 'comline';
				$badges = array_filter([
					$line->sku() ? 'Shop-Art.-Nr. '.$line->sku() : null,
					$comline && $line->articleNo() ? 'ComLine-Art.-Nr. '.$line->articleNo() : null,
					filled($state->supplier_order_no) ? 'ComLine-Auftrag '.$state->supplier_order_no : null,
					$state->issued_at && $state->licence_end ? 'Lizenz bis '.$state->licence_end->format('d.m.Y') : null,
				]);
			@endphp
			<article class="line">
				<p class="line-title">{{ $line->quantity() }} × {{ $line->title() }}</p>
				<p class="line-sub">Bezugsweg {{ $l['path'] }}</p>
				@if ($badges)
					<div class="badges">@foreach ($badges as $b)<span class="badge">{{ $b }}</span>@endforeach</div>
				@endif
				@include('swops::partials.track', ['steps' => $l['steps'], 'size' => 'lg', 'path' => $l['path'], 'pops' => $pops['lines'][$i] ?? [],
					'number' => $view->number(),
					'elis' => $elis !== null && $line->uuid() === $elis['line'] ? $elis : null,
					'elisWith' => $elis !== null && $elis['open'] && $line->uuid() !== $elis['line'] && $line->supplierPath() === 'elis' && ! $line->freeLine() ? $elisFirst : null])
			</article>
		@endforeach

		<div class="cols2">
			<div>
				@php $more = count($pops['overlays']['d-weitere']['entries'] ?? []); @endphp
				<h2 class="sec">Verlauf @if ($more)<button type="button" class="evdec" popovertarget="d-weitere">{{ $more }} {{ $more === 1 ? 'weitere Entscheidung' : 'weitere Entscheidungen' }}</button>@endif</h2>
				<ol class="hist">
					@php $lastDay = null; @endphp
					@foreach ($timeline as $row)
						@php $d = Format::day($row['at']); @endphp
						<li>
							<div class="when">@if ($d !== $lastDay)<b>{{ $d }}</b>@endif{{ Format::time($row['at']) }}</div>
							<div><span class="chip {{ $chip[$row['actor']] ?? '' }}">{{ $row['actor'] }}</span></div>
							<div>{{ $row['text'] }}</div>
						</li>
						@php $lastDay = $d; @endphp
					@endforeach
				</ol>
			</div>
			<aside class="aside">
				<h3>Links</h3>
				<ul>
					<li><a href="{{ url('/dashboard/bestellung/'.$order->uuid) }}">Bestellung im VIAK-Dashboard</a></li>
					@if ($invoice?->pdfUrl())
						<li><a href="{{ $invoice->pdfUrl() }}">Rechnung {{ $invoice->number }} als PDF</a></li>
					@endif
				</ul>
			</aside>
		</div>
		<div style="height:64px"></div>
	</section>
	@if ($elis !== null && $elis['open'] && ! $elis['disabled'])
		{{-- The one question before the dashboard's only write: a delivery out of the eLIS warehouse is not taken back. --}}
		<div class="dec-pop" id="elis-confirm" popover role="dialog" aria-labelledby="elis-confirm-h">
			<div class="pop-h">
				<div><h3 id="elis-confirm-h">Über eLIS liefern</h3><p class="pop-sub">Bestellung {{ $view->number() }}, {{ $view->customerName() }}</p></div>
				<button type="button" class="pop-x" popovertarget="elis-confirm" popovertargetaction="hide">Abbrechen</button>
			</div>
			<form class="confirm" method="post" action="{{ route('swops.dashboard.elis', $view->number()) }}">
				@csrf
				<p>{{ $elis['text'] }} an {{ $elis['to'] }} liefern?</p>
				<p class="pop-sub">In eLIS unter der Nummer {{ $elis['number'] }}. McNeel schickt die Lizenz sofort an diese Adresse, danach geht unsere Hinweis-Mail hinaus. Das lässt sich nicht zurücknehmen.</p>
				@foreach ($elis['notes'] as $note)<p class="pop-sub">Achtung: {{ $note }}.</p>@endforeach
				<button type="submit" class="act">Jetzt liefern</button>
			</form>
		</div>
	@endif
	@foreach ($pops['overlays'] as $id => $pop)
		@include('swops::partials.decisions', ['id' => $id, 'title' => $pop['title'], 'sub' => $pop['sub'], 'entries' => $pop['entries'], 'stepDone' => $pop['stepDone']])
	@endforeach
@endsection
