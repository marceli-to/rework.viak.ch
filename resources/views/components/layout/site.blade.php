{{--
	The public site's shell ([[00-foundation]]).

	**The current design, rebuilt on the new stack** — Blade and Alpine instead
	of Blade and Vue, Tailwind instead of 6.5k lines of SCSS, and the same page.
	Where a value looks arbitrary it is legacy's, and the source file it came
	from is named in a comment.

	`body` carries the container, exactly as `layout/_base.scss` does, so the
	whole document is one column and sections do not each re-centre themselves.

	**There is no footer.** The live site has none on any page except the
	homepage, where `web/partials/footer.blade.php` renders a newsletter form
	and an address block — and that is homepage content, not a site chrome
	element. An earlier pass added one to every page; it was invented.

	Three things legacy's `head.blade.php` does not have, all measured against
	production on 2026-09-18: a **canonical** tag (it has none anywhere, and
	serves `/` and `/de` with an identical title), **hreflang**, and only one
	Typekit kit — legacy loads `kcs4ept` (neuzeit-grotesk) alongside `bmx5jih`
	and no stylesheet references it.
--}}
@props([
	'title' => null,
	'description' => null,
	'keywords' => null,
	'image' => null,
	'canonical' => null,
	'auth' => false,
	'heading' => null,
	// Kept out of search engines: an internal page such as *Projektstand*.
	'noindex' => false,
	// What the page is about, as JSON-LD nodes ([[StructuredData]]).
	'schema' => [],
	// dataLayer events the page states as it renders, e.g. `view_item` ([[Tracking]]).
	'tracking' => [],
	/*
	 * **No Tag Manager at all**: a page that shows a secret, the two-factor
	 * key and the recovery codes (TASK-9, [[TwoFactorSetupController]]). What
	 * the container loads runs in the page and can read it; nothing there is
	 * worth counting.
	 */
	'secret' => false,
])

@php
	$locale = app()->getLocale();

	/*
	 * The path without its locale prefix, so an alternate can swap the locale
	 * rather than gain a second one. `getPathInfo()` already starts `/de`, and
	 * prepending the locale again produced `/de/de` on every page.
	 */
	$path = \Illuminate\Support\Str::of(request()->getPathInfo())
		->after('/'.$locale)
		->start('/')
		->rtrim('/')
		->value();

	$seo = [
		'title' => $title ? $title.' • '.config('app.name') : config('app.name'),
		// One line, cut at a word ([[Seo::excerpt]]): editors' descriptions
		// carry line breaks and run long (*SEO audit 2026-12-16*).
		'description' => \App\Support\Seo::excerpt($description ?? config('site.seo.description'), 160),
		'keywords' => $keywords ?? config('site.seo.keywords'),
		'image' => \App\Support\SiteUrl::canonical($image ?? config('site.seo.image')),
		'url' => \App\Support\SiteUrl::canonical($canonical ?? request()->getPathInfo()),
	];
@endphp

<!DOCTYPE html>
{{-- `auth` is legacy's `is-auth` on `<html>` (`layout/_base.scss:10`): the
     teal fills the gutters either side of the white 1200px column on every
     screen that is part of signing in or buying. The body keeps its white and
     its `min-h-screen`, so the teal shows at the sides and never below. --}}
<html lang="{{ str_replace('_', '-', $locale) }}" @class(['overflow-y-scroll', 'bg-teal' => $auth])>
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="csrf-token" content="{{ csrf_token() }}">

	{{-- `page • Visualisierungs-Akademie`, as legacy composes it from
	     `config('seo.title')` — which is the short name, not the legal entity in
	     `APP_NAME`. Here they are the same string. --}}
	<title>{{ $seo['title'] }}</title>
	<meta name="description" content="{{ $seo['description'] }}">
	<meta name="keywords" content="{{ $seo['keywords'] }}">
	@if ($noindex)
		<meta name="robots" content="noindex, nofollow">
	@elseif ($auth)
		{{-- Signing in, the basket, the checkout and the portals: legacy's
		     `is-auth` screens, none of them a page anyone searches for. The
		     basket and the sign-up form were indexable on the live site, under
		     the default description ([[18-seo]], *SEO audit
		     2026-12-16*). `follow`: their links lead back into the site. --}}
		<meta name="robots" content="noindex">
	@endif

	{{-- Neither of these exists on the live site. Legacy has no canonical
	     anywhere and serves `/` and `/de` with an identical title, which is
	     duplicate content ([[00-foundation]]). --}}
	<link rel="canonical" href="{{ $seo['url'] }}">
	@foreach (config('site.locales') as $alternate)
		<link rel="alternate" hreflang="{{ $alternate }}" href="{{ \App\Support\SiteUrl::canonical('/'.$alternate.$path) }}">
	@endforeach

	{{-- The full title, as legacy composes it — `og:title` and `<title>` carry
	     the same string there. --}}
	<meta property="og:title" content="{{ $seo['title'] }}">
	<meta property="og:description" content="{{ $seo['description'] }}">
	<meta property="og:url" content="{{ $seo['url'] }}">
	<meta property="og:image" content="{{ $seo['image'] }}">
	<meta property="og:site_name" content="{{ config('app.name') }}">

	{{-- Structured data, new and not parity ([[StructuredData]], 2026-12-15):
	     the school and the website on every page a search engine may see,
	     and what the page adds. One `@graph`, so the nodes refer to each
	     other by `@id`. `JSON_HEX_TAG` keeps a `</script>` in a course text
	     from ending the tag.

	     **`@@context`, the `@` doubled**: Blade has a directive of that name
	     and compiled the key into PHP source, so until 2026-12-17 every page
	     sent its graph without a `@context`, which is what tells a reader the
	     types are schema.org's. --}}
	@unless ($noindex || $auth)
		<script type="application/ld+json">{!! json_encode([
			'@@context' => 'https://schema.org',
			'@graph' => [\App\Support\StructuredData::organization(), \App\Support\StructuredData::website(), ...$schema],
		], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
	@endunless

	<link rel="icon" type="image/png" href="/favicon-96x96.png" sizes="96x96">
	<link rel="icon" type="image/svg+xml" href="/favicon.svg">
	<link rel="shortcut icon" href="/favicon.ico">
	<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
	<meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">
	<link rel="manifest" href="/site.webmanifest">

	<meta name="theme-color" content="#ffffff">
	<meta name="msapplication-TileColor" content="#ffffff">

	{{-- Stops iOS turning course numbers like `07-120326` into phone links. --}}
	<meta name="format-detection" content="telephone=no">

	@unless ($secret)
		<x-tracking.head />
		<x-tracking.events :events="$tracking" />
	@endunless

	<x-layout.fonts />
	@vite(['resources/css/app.css', 'resources/js/site/site.js'])
	<x-layout.feedback />
</head>
{{-- The container and the body type, from `components/_blocks.scss` and
     `layout/_base.scss`.

     The gutter is **16px on phones and 32px from 700px up**, then a centred
     1200px column — and legacy splits each one **half into a max-width and half
     into padding**: `calc(100% - 16px)` with 8px of padding, then
     `calc(100% - 32px)` with 16.

     That split looked like a longer route to the same inset, and an earlier
     pass wrote it as a full-width body with the whole gutter as padding. It
     is not the same. The body is painted, so where its **box** ends is
     visible: legacy's stops 8px short of the window and lets `is-auth` teal
     through on both sides, while a `w-full` body covered them. Only the phone
     and tablet steps were wrong — `max-w-[1200px]` was already doing this at
     desktop, which is why the gutters showed there and nowhere else.

     At desktop the body is 1200 **including** its padding, so the content
     measures 1168. **Legacy's is 1100** (content 1068); widened on Marcel's
     call (2026-10-06) to give the nav's five links room. The dashboard,
     both toasts and the dashboard's side panel follow the same number.

     **`bg-white` is load-bearing** for the same reason. Legacy paints the body
     white (`layout/_base.scss:26`); a transparent one would let `is-auth`
     through the whole page rather than only past the column's edges. --}}
<body class="mx-auto min-h-screen w-full max-w-[calc(100%-16px)] bg-white px-8 pb-16 text-lg leading-[1.3] tracking-[0.01em] antialiased sm:max-w-[calc(100%-32px)] sm:px-16 sm:text-xl lg:max-w-[1200px] lg:text-3xl">
	@unless ($secret)
		<x-tracking.body />
	@endunless

	{{-- Legacy keeps these apart — `seo_title` and `page_title` are two
	     sections — and the course page is where they differ: the tab says the
	     course, the phone's header row says **Kurse**. Everywhere else they are
	     the same string, so `heading` falls back to the title. --}}
	<x-layout.header :heading="$heading ?? $title" />

	{{-- `layout/_main.scss` --}}
	<main role="main" class="pb-24 sm:pb-32">
		{{ $slot }}
	</main>

	{{-- Only the homepage has one (`web/partials/footer.blade.php` renders on
	     `*.page.home` alone), so it is the page's to pass, not chrome. --}}
	{{ $footer ?? '' }}

	{{-- The live toast, for anything the browser decides rather than the
	     server — a course removed from the basket, today. One per document,
	     hidden until the store has something to say. --}}
	<x-ui.toast live />
</body>
</html>
