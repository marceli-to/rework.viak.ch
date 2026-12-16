@props(['product', 'eager' => false])

@php
	$locale = app()->getLocale();
	$software = $product->software;
	$category = $product->categories->sortBy('order')->first();
	$from = $product->fromPrice();
@endphp

{{--
	A licence product on the Software list ([[14-angebote]]): the software
	card (`card/software.blade.php`) one level down, the same border, header,
	square image and hover, leading to the product's page. A product has no
	picture of its own; it shows its software's. The overlay names the maker,
	the Angebot it belongs to and the cheapest licence, net.

	Over the title, **Software** or **Plugin** (the client, 2026-11-03, #67;
	since #72 the Angebot's),
	so the list says at a glance which it is, then its first category.
--}}
<article {{ $attributes->class(['border border-teal p-8 lg:p-16']) }}>
	<a href="{{ \App\Support\SiteUrl::licence($product) }}" class="group block text-black">
		{{-- **Title first, then what it is** (Marcel, 2026-11-17): the title, and
		     under it kind and category in a lighter grey; the Angebot's logo on
		     the right of both (Oliver's logos, same day). None where it has none. --}}
		<header class="flex min-h-70 items-start justify-between gap-8 sm:min-h-90 lg:min-h-130">
			<div class="min-w-0">
				<h2 class="text-lg leading-[1.2] break-words hyphens-auto text-teal sm:text-2xl lg:text-4xl">
					{{ $product->getTranslation('title', $locale) }}
				</h2>

				<div class="mt-4 text-xxs leading-[1.2] font-medium text-gray-400 sm:mt-8 sm:text-sm lg:text-lg">
					{{ $product->kind() }}@if ($category) · {{ $category->getTranslation('title', $locale) }}@endif
				</div>
			</div>
			<x-ui.logo :src="$software?->logoUrl()" class="size-32 sm:size-40 lg:size-56" />
		</header>

		<figure class="relative mt-8 block">
			<div class="absolute hidden h-full w-full bg-teal p-8 leading-[1.2] font-bold text-white opacity-0 transition-opacity duration-[120ms] ease-in-out group-hover:opacity-100 sm:block sm:text-md lg:p-16 lg:text-xl">
				<h3 class="mb-8">Übersicht:</h3>
				<ul class="mb-16 sm:mb-24">
					@if ($product->manufacturer)
						<li class="py-4">{{ $product->manufacturer->getTranslation('title', $locale) }}</li>
					@endif
					{{-- A plugin names where it runs, from its Angebot (#72); one that
					     runs in many, nothing. Anything else its Angebot. --}}
					@if ($software?->plugin)
						@if ($software->hosts->isNotEmpty())
							<li class="py-4">Plugin für {{ $software->hosts->map(fn ($host) => $host->getTranslation('title', $locale))->join(', ') }}</li>
						@endif
					@elseif ($software)
						<li class="py-4">für {{ $software->getTranslation('title', $locale) }}</li>
					@endif
					@if ($from)
						<li class="py-4">ab CHF {{ number_format((float) $from, 2, '.', "'") }} exkl. {{ config('invoice.vat_label') }}</li>
					@endif
				</ul>
				<div class="flex items-center gap-8">
					Lizenz kaufen
					<x-icon.arrow-right class="shrink-0" />
				</div>
			</div>

			@if ($image = $software?->teaser())
				<x-media.image
					:media="$image"
					{{-- The image's own alt text, else the title: the cards were most of the
					     661 empty alts of 737 (SEO audit 2026-12-16, [[09-public-site]]). --}}
					:alt="$image->alt ?: $product->getTranslation('title', $locale)"
					ratio="1/1"
					sizes="(min-width: 1132px) 350px, (min-width: 700px) 45vw, 100vw"
					:max-width="1024"
					:loading="$eager ? 'eager' : 'lazy'"
					class="block w-full"
				/>
			@else
				<div class="aspect-square w-full bg-gray-200"></div>
			@endif
		</figure>
	</a>
</article>
