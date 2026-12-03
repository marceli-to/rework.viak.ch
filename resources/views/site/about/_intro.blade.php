{{--
	The top of *Über uns*, drawn as Kontakt's opens (Marcel, 2026-10-06): the
	title in the aside, bold teal like *Get in touch*, and the copy in the
	column. **The copy is black and regular weight**, not Kontakt's bold teal
	(Marcel, 2026-10-06).

	**The heading sits under the title as a sublead** (Oliver, 2026-12-03, so
	the aside is not empty), teal like the title and regular weight. Sublead
	and text are edited in *Seiteninhalte → Über uns* ([[AboutSchema]]); until
	then they are Oliver's document of 2026-12-03. On a phone the title goes,
	as on Kontakt (the header row says Über uns), and the sublead stays above
	the text.
--}}
{{-- `section.container-contact`'s spacing: 48px under it, 64 from lg. --}}
<article class="mb-48 sm:grid sm:grid-cols-12 sm:gap-16 lg:mb-64 lg:gap-40">
	<aside class="text-teal sm:col-span-4">
		<h1 class="font-bold max-sm:hidden">Über uns</h1>
		<p class="text-balance sm:mt-8">{{ $about['lead'] }}</p>
	</aside>

	<div class="max-sm:mt-12 sm:col-span-8">
		<x-ui.rich-text :html="$about['text']" />
	</div>
</article>
