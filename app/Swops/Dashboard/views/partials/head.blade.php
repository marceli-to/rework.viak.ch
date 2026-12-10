{{--
	A sortable column head: a link, bold with ▼ (natural order) or ▲ (turned round) when active.
	$listing, $key, $right (the amount column is right-aligned).
--}}
@php
	use App\Swops\Dashboard\Listing;
	[$label, $down, $up, $aria] = Listing::SORTS[$key];
	$on = $listing->sort === $key;
	$sort = $on ? ($aria === null ? 'other' : ($listing->reverse ? ($aria === 'ascending' ? 'descending' : 'ascending') : $aria)) : null;
	$next = $on && ! $listing->reverse;
	$title = 'Sortieren nach '.$label.': '.($next ? $up : $down);
@endphp
<span role="columnheader" @if ($sort) aria-sort="{{ $sort }}" @endif @if ($right) class="r" @endif>
	<a class="sort{{ $on ? ' on' : '' }}" href="{{ $listing->url(['sort' => $key, 'umgekehrt' => $next ? '1' : null, 'seite' => 1]) }}" title="{{ $title }}">{{ $label }}<span class="arr" aria-hidden="true">{{ $on ? ($listing->reverse ? '▲' : '▼') : '' }}</span></a>@if ($on)<span class="vh">, {{ $listing->reverse ? $up : $down }}</span>@endif
</span>
