@props(['course', 'eager' => false, 'kind' => null, 'plain' => false])

@php
	$locale = app()->getLocale();
	$next = $course->events->first();
	$expert = $next?->experts->first();
	$category = $course->categories->first();
@endphp

{{--
	`components/cards/_teaser.scss`, rebuilt 1:1.

	A 1px teal border, a header of fixed minimum height so the cards line up
	however long the titles are, a category label above a teal heading, and a
	square image with an overlay that fades in on hover carrying the details.
	The overlay is desktop only — legacy hides it below 700px, where there is no
	hover to reveal it with.
--}}
<article {{ $attributes->class(['border border-teal p-8 lg:p-16', 'flex flex-col' => $plain]) }}>
	<a href="{{ \App\Support\SiteUrl::course($course->getTranslation('slug', $locale)) }}" @class(['group text-black', 'flex flex-1 flex-col' => $plain, 'block' => ! $plain])>
		<header class="min-h-70 sm:min-h-90 lg:min-h-130">
			{{-- *Kurs* or *Software* in the top right, where the two share a
			     grid (*Beliebte Angebote*, Marcel 2026-10-09); a list of one
			     kind passes nothing and keeps the category alone. --}}
			@if ($category || $kind)
				<div class="mb-4 flex items-start justify-between gap-8 text-xxs leading-none font-medium sm:text-sm lg:text-lg">
					<span class="text-gray-600">{{ $category?->getTranslation('title', $locale) }}</span>
					@if ($kind)
						<span class="shrink-0 bg-teal px-4 py-2 font-bold text-white">{{ $kind }}</span>
					@endif
				</div>
			@endif

			<h2 class="text-lg leading-[1.2] break-words hyphens-auto text-teal sm:text-2xl lg:text-4xl">
				{{ $course->getTranslation('title', $locale) }}
			</h2>
		</header>

		{{-- **`plain`: no picture** (*Das könnte dich auch interessieren*,
		     Marcel 2026-10-20). The overview the hover shows, as text under the
		     title, and the way on at the foot. --}}
		@if ($plain)
			<div class="flex flex-1 flex-col justify-between gap-16 text-md leading-[1.3] lg:text-lg">
				<ul>
					@if ($expert)
						<li>Experte: {{ $expert->first_name }} {{ $expert->last_name }}</li>
					@endif
					@if ($next)
						<li>ab {{ $next->date->translatedFormat('j. F Y') }}</li>
					@endif
					@unless ($next?->free_of_charge)
						<li>CHF {{ number_format((float) $course->fee, 2, '.', "'") }}</li>
					@endunless
				</ul>
				<div class="flex items-center gap-8 transition-colors group-hover:text-teal">
					Weitere Informationen
					<x-icon.arrow-right class="shrink-0" />
				</div>
			</div>
		@else
			<figure class="relative mt-8 block">
				{{-- The hover overlay, above the image in the source exactly as
				     legacy has it. --}}
				<div class="absolute hidden h-full w-full bg-teal p-8 leading-[1.2] font-bold text-white opacity-0 transition-opacity duration-[120ms] ease-in-out group-hover:opacity-100 sm:block sm:text-md lg:p-16 lg:text-xl">
					<h3 class="mb-8">Übersicht:</h3>
					<ul class="mb-16 sm:mb-24">
						@if ($expert)
							<li class="py-4">Experte: {{ $expert->first_name }} {{ $expert->last_name }}</li>
						@endif
						@if ($next)
							<li class="py-4">ab {{ $next->date->translatedFormat('j. F Y') }}</li>
						@endif
						@unless ($next?->free_of_charge)
							<li class="py-4">CHF {{ number_format((float) $course->fee, 2, '.', "'") }}</li>
						@endunless
					</ul>
					<div class="flex items-center gap-8">
						Weitere Informationen
						<x-icon.arrow-right class="shrink-0" />
					</div>
				</div>

				@if ($image = $course->teaser())
					{{-- Square, as legacy crops it: `/img/crop/…/1x1`. --}}
					<x-media.image
						:media="$image"
						{{-- The image's own alt text, else the title: the cards were most of the
						     661 empty alts of 737 (SEO audit 2026-12-16, [[09-public-site]]). --}}
						:alt="$image->alt ?: $course->getTranslation('title', $locale)"
						ratio="1/1"
						sizes="(min-width: 1132px) 350px, (min-width: 700px) 45vw, 100vw"
						:max-width="1024"
						{{-- The first cards are the largest thing above the fold, so
						     lazy-loading them delays the metric they set. --}}
						:loading="$eager ? 'eager' : 'lazy'"
						class="block w-full"
					/>
				@else
					<div class="aspect-square w-full bg-gray-200"></div>
				@endif
			</figure>
		@endif
	</a>
</article>
