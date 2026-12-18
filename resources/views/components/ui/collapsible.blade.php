@props(['title', 'expanded' => true, 'count' => null, 'last' => false, 'dashboard' => false, 'opensOn' => []])

{{--
	`components/_collapsible.scss` and `components/lists/_global.scss:53`
	(`%content-list-collapsible`), rebuilt 1:1 — the rule-and-heading blocks the
	course page is made of: Aktuelle Kurse, Videos, Facts, Detailbeschrieb,
	Weitere Informationen.

	The measurements, against production on 2026-09-21: a `#505050` rule 1px on
	a phone and 2px from `sm`, a 14/16/18px bold label in the same grey with
	16px above it and 24px below, 4px between the heading and the body, and
	**64px to the next block**.

	**The block sets its own type size, and that is not decoration.**
	`%content-list-collapsible` is `sm:fs-16x md:fs-18x`, so everything inside —
	the facts columns, the video caption, the further information — is 18px
	where the page around it is 24. Left to inherit, Facts alone rendered 450px
	taller than production.

	It used to carry a `leading-[1.3]` beside that size, because Tailwind's own
	`--text-xl--line-height` of 1.4 landed **on this element** where the body's
	inherited 1.3 could not reach — every list item under Facts 1.8px taller,
	54px over the section. The scale stopped pairing line heights with sizes on
	2026-09-22, so the size is all this says now
	(`resources/css/README.md`, *The scale said no line heights*).

	The 4px looks like it does nothing and does not always: the event list's
	first card has a 32px top margin, which is adjacent to it and collapses it
	away. Under Facts, whose grid has no margin, it is the whole gap.

	**A `<button>` where legacy has `<a href="javascript:;">`.** A disclosure is
	a button — it takes focus, it answers the space bar, and `aria-expanded`
	means something on it. Nothing visual changes.
--}}
{{-- `last` is legacy's `.container:last-of-type { margin-bottom: 0 }` — the
     final block on the page takes no 64px under it. A prop rather than a
     `last-of-type:` variant, because on the course page the last collapsible
     is followed by the browse pair, and there it keeps its margin. --}}
{{-- `dashboard` is the heading of `ui/Collapsible.vue`, for the portals behind
     the login, which draw what the dashboard draws (Marcel, 2026-09-30): 16px
     above and 6px below at a line height of 1, nothing under the `<h2>`, and
     the triangle 20px down rather than centred. The public site keeps legacy's taller heading. --}}
{{-- `opensOn` is a list of fragments that open a shut block: its own id, or
     one inside it (Kontakt's *Impressum und Datenschutz*, 2026-12-18,
     `19-conversion-tracking.md`). A browser cannot scroll to what is not
     shown, so the block opens first and scrolls then; `hashchange` is a link
     to it clicked on the page itself, the cookie banner's on Kontakt.
     **The scroll waits two frames, not `$nextTick`**: Alpine's `x-show`
     shows in a `requestAnimationFrame` of its own, so a tick or a timeout
     later the block is still hidden, and scrolling to it does nothing (seen
     in a browser, 2026-12-18: the block opened and the page stayed where it
     was). The first frame is the one Alpine shows in, the second comes
     after it. --}}
<section {{ $attributes->class(['border-t border-gray-600 sm:border-t-2 sm:text-lg lg:text-xl', $last ? 'mb-0' : 'mb-64']) }}
	@if ($opensOn)
		x-data="{ open: @js($expanded), reveal() { const id = location.hash.slice(1); if (@js($opensOn).includes(id)) { this.open = true; requestAnimationFrame(() => requestAnimationFrame(() => document.getElementById(id)?.scrollIntoView())); } } }"
		x-init="reveal()"
		@hashchange.window="reveal()"
	@else
		x-data="{ open: @js($expanded) }"
	@endif
>
	<h2 @class([
		'text-md leading-none font-bold text-gray-600 sm:text-lg lg:text-xl',
		'mb-4' => ! $dashboard,
	])>
		<button type="button"
			@class([
				'relative block w-full text-left transition-colors hover:text-gray-400',
				'py-8 pb-12 sm:py-16 sm:pb-24' => ! $dashboard,
				'pt-16 pb-6 leading-none' => $dashboard,
			])
			@click="open = ! open"
			:aria-expanded="open">
			{{ $title }}

			{{-- How many are inside, as the dashboard's collapsibles say it: a
			     solid badge, open or shut (Marcel, 2026-09-29). Legacy's
			     `Count.vue` printed a bold *(3)* only while shut. The portal's
			     lists are the only callers; the course page passes nothing. --}}
			{{-- `-my-4` keeps the heading at its 40px: the badge is taller than
			     the line it sits on. --}}
			@if ($count)
				<x-ui.badge variant="solid" class="-my-4 ml-12">{{ $count }}</x-ui.badge>
			@endif

			{{-- Legacy's chevron is a CSS triangle rather than an icon
			     (`%icon-chevron-up` / `-down`): 12×9, borders only. --}}
			<span aria-hidden="true"
				@class([
					'absolute right-0 block size-0 border-x-[6px] border-x-transparent',
					'top-1/2 -translate-y-1/2' => ! $dashboard,
					'top-20' => $dashboard,
				])
				:class="open ? 'border-b-[9px] border-b-current' : 'border-t-[9px] border-t-current'"></span>
		</button>
	</h2>

	{{-- An open block has no `x-cloak`: there is nothing to hide before Alpine
	     starts, and without JavaScript it stays open, which is the readable
	     outcome. **A shut one does**, or it paints open and then snaps closed —
	     which on Kontakt is the whole Datenschutzerklärung, 14,000px of it,
	     for a frame. --}}
	<div x-show="open" @unless ($expanded) x-cloak @endunless>{{ $slot }}</div>
</section>
