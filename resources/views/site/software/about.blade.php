@php
	$locale = app()->getLocale();
	$title = $software->getTranslation('title', $locale);
	// Editable since Oliver, 2026-12-14; empty, «Was ist {Angebot}?» as before.
	$heading = trim((string) $software->getTranslation('about_title', $locale, false)) ?: "Was ist {$title}?";
	$subtitle = trim((string) $software->getTranslation('about_subtitle', $locale, false));
	$html = $software->getTranslation('full_description', $locale);
	$visuals = $software->visuals();
	// Its own picture, else its first course's ([[Software::heroImage]]).
	$hero = $software->heroImage();
	$og = $software->openGraph();
@endphp

{{--
	An Angebot's *Was ist …?* page (#70, the client 2026-11-06, [[14-angebote]]
	*The website texts*): its *Detailbeschrieb* as a page of its own, meant as
	a way in from Google (`Alle Angebote/Rhino/Was-ist-Rhino` in the client's
	texts). Until then the text was the Angebot page's *Mehr über …*.

	The Angebot's image on top, as on its page, then the site's text page
	(`layout/article`): the heading in the aside, the text in the column with
	the way on to the Angebot after it, the further images under it with their
	captions (*Mehr über …* had them beside the text).

	The description for search engines is the text's opening, cut: the
	Angebot's own SEO description is about the Angebot, not this page.
--}}
<x-layout.site
	:title="$heading"
	heading="Angebote"
	:description="\App\Support\Seo::excerpt($html)"
	:image="$og ? '/storage/uploads/'.$og->file : null"
	:schema="[\App\Support\StructuredData::breadcrumbs([
		['Angebote', \App\Support\SiteUrl::offers()],
		[$title, \App\Support\SiteUrl::software($software->getTranslation('slug', $locale))],
		[$heading, \App\Support\SiteUrl::softwareAbout($software->getTranslation('slug', $locale))],
	])]"
>
	@if ($hero)
		<figure class="mb-24 sm:mb-32">
			<x-media.image
				:media="$hero"
				ratio="16/9"
				sizes="(min-width: 1132px) 1068px, 100vw"
				:max-width="1600"
				:alt="$hero->alt ?: $title"
				loading="eager"
				fetchpriority="high"
				class="block w-full"
			/>
		</figure>
	@endif

	<x-layout.article class="mb-64">
		<x-slot:aside>
			<h1 class="font-bold text-teal">{{ $heading }}</h1>
			@if ($subtitle)
				<h2 class="text-teal">{{ $subtitle }}</h2>
			@endif
		</x-slot:aside>

		<x-ui.rich-text :html="$html" />

		{{-- After the text, onward to the Angebot (Marcel, 2026-11-10: not in
		     the aside under the heading, and worded generically), pointing on as
		     on the licence page. The wrapper tops up the link's own sm:mt-20
		     lg:mt-40 to 32px from a phone up. --}}
		<div class="mt-32 sm:mt-12 lg:mt-0">
			<x-ui.back-link :href="\App\Support\SiteUrl::software($software->getTranslation('slug', $locale))" label="Zum Angebot" direction="right" />
		</div>

		@foreach ($visuals->slice(1) as $visual)
			<figure class="mt-32 sm:mt-48">
				<x-media.image
					:media="$visual"
					ratio="16/9"
					sizes="(min-width: 1132px) 700px, (min-width: 700px) 66vw, 100vw"
					:max-width="1600"
					:alt="$visual->alt ?: $title"
					class="block w-full"
				/>
				@if ($visual->caption)
					<figcaption class="mt-8 text-gray-600">{{ $visual->caption }}</figcaption>
				@endif
			</figure>
		@endforeach
	</x-layout.article>
</x-layout.site>
