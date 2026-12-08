{{--
	The top of Firmenschulung, drawn as *Über uns* opens ([[about._intro]]): the
	title teal in the aside, the copy black in the column, its heading the bold
	first line, as an `h2`. Legacy's copy (`web/pages/courses/individual-training`)
	was carried across as it was (Marcel, 2026-10-06), its six-image slider not;
	since 2026-12-08 the heading and text are Oliver's and edited in
	*Seiteninhalte → Firmenschulung* ([[TrainingSchema]]). The phone link is
	legacy's `tel:+41 43 501 40 40` without the spaces.

	The enquiry is not here but in its own collapsible below (`training.index`).
--}}
<article class="mb-48 sm:grid sm:grid-cols-12 sm:gap-16 lg:mb-64 lg:gap-40">
	{{-- `xs:hide`, as on Kontakt: on a phone the header row already says it. --}}
	<aside class="text-teal max-sm:hidden sm:col-span-4">
		<h1 class="font-bold">Firmenschulung</h1>
	</aside>

	<div class="sm:col-span-8">
		<h2 class="mb-12 font-bold lg:mb-16">{{ $training['heading'] }}</h2>
		<x-ui.rich-text :html="$training['text']" />
	</div>
</article>
