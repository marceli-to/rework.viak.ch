{{--
	*Projektstand*, `/de/projektstand` (2026-10-20): what is still open when
	the client reviews the prototype, in the site's own look. Each part a plain
	heading and lead, full width (Marcel, 2026-10-20: no grid, no number), then
	rows on a black rule, the title in `span-4` and the text in `span-8`.

	The content is `.rework/Open-Questions.md`, the chunk docs' open points
	and `Todo.md`'s cutover list, rewritten for the client. Not linked, not
	in the sitemap, `noindex`. Kept past the launch of 2026-12-14 for what is
	still open (Marcel); it goes once that list is empty.
--}}
@php
	// The section hides while there is nothing in it.
	$review = [
		['Rechnungsadresse für das RAV', '/de/konto', 'Unter «Rechnungsadressen» (und in der Kasse unter «Adresse erfassen») ist die Strasse jetzt optional, neu sind «Zusatz» (Postfach, Scancenter) und «E-Mail». Auf der Rechnung steht die E-Mail mit einer Leerzeile unter der Adresse, der Block «Kursteilnehmer:in» bleibt. Im Einzahlungsschein steht das RAV als «Zahlbar durch», ohne Strasse mit der Zusatzzeile an ihrer Stelle. Die Rechnung geht weiterhin nur an die Kund:in'],
		['Gutscheincodes für Software', '/dashboard/rabatt-codes', 'Neu im Rabatt-Code-Formular: «Gilt für» Kurse, Software oder beides. Ein Software-Code kann auf bestimmte Produkte und/oder auf die Produkte bestimmter Hersteller beschränkt werden, ohne Auswahl gilt er für alle Software. Der Rabatt wird vom Preis exkl. MWST abgezogen und steht auf der Rechnung. Ein Fixbetrag geht zuerst auf die Software, der Rest auf die Kurse. Die Kasse fragt jetzt bei jedem Warenkorb nach dem Code. Die bestehenden Codes gelten weiter nur für Kurse'],
		['Kunden: Aufmerksam geworden durch', '/dashboard/kunden', 'Neu unter den Kundenlisten: wie viele Kund:innen welche Antwort auf «Wie bist Du auf uns aufmerksam geworden?» gewählt haben, unter «Andere» die eingetippten Texte'],
	];

	$questions = [
		[
			'title' => 'KI-Zugang zu den Daten',
			'text' => 'Die Website hat einen Zugang für KI-Assistenten (MCP-Server), heute nur lesend: Kurstermine, Buchungen, offene Rechnungen, offene Lizenzbestellungen. Die Anmeldung für Claude ist gebaut: Christoph kann den Zugang in Claude für die ganze Firma hinzufügen und auf Staging schon ausprobieren. Jede Person meldet sich dann einmal mit ihrem eigenen VIAK-Konto an, Claude arbeitet in ihrem Namen, und jeder Aufruf wird protokolliert. Zugang haben, wie vorgeschlagen, nur Admins. Was soll der Zugang können? Welche Fragen soll er beantworten, und darf er auch etwas ändern (z.B. eine Lizenz als versendet markieren, eine Buchung erfassen)? Am einfachsten eine Liste mit Beispielen aus dem Alltag im Büro. Die Antwort folgt von Günes.',
			'decides' => 'Welche Werkzeuge der Zugang bekommt, und wer ihn nutzen darf.',
		],
	];

	$content = [
		['Angebotsseiten', 'Alle Texte sind erfasst. Die Bilder ergänzt VIAK laufend.'],
		['Neue Kurse', 'ComfyUI, SketchUp & D5 Render, Figma Weave, Rendering-Finish mit Photoshop & KI und Enscape & Veras bleiben nicht publiziert, sie sind auf der Website also nicht sichtbar. Gebühr, Kursleitung, Bilder und Daten ergänzt VIAK und publiziert sie dann selbst.'],
	];

	$unbuilt = [
		['Tracking: Herkunft der Kund:innen', 'Für VIAK gibt es hier nichts zu tun. Wir halten bei jeder Buchung fest, über welchen Werbelink sie kam, damit Google Analytics zeigt, welche Werbung zu Käufen führt.', 'Offen', false],
	];

	$launch = [
		['Meta-Pixel', 'Das Meta-Pixel im Tag Manager lädt bei jedem Besuch, auch ohne Zustimmung im Cookie-Banner. Es braucht im Tag Manager eine Einwilligungsbedingung («ad_storage»). Anleitung per Mail.', true],
		['Google Ads: Buchungen als Conversion', 'Gebaut: Die Bestätigungsseite meldet jeden Kauf mit seinem Betrag (netto, ohne MWST) an den Tag Manager, einmal pro Bestellung. Damit Google Ads echte Buchungen zählt statt jedes Formular pauschal mit CHF 100, richtet VIAK im Tag Manager und in Google Ads die neue Conversion ein. Anleitung per Mail.', true],
		['Kreditkarte und TWINT', 'Bei der ersten echten Zahlung prüfen wir, dass Stripe sie meldet und die Rechnung im Backoffice als bezahlt erscheint.', false],
		['Produkt-Domains', 'v-ray.ch, rhino-3d.ch, cinema-4d.ch und die übrigen leiten direkt auf ihre Angebotsseite. vray.ch und hdrlightstudio.ch liegen bei Hoststar, wo wir keinen Zugang haben: Anleitung an VIAK geschickt.', true],
		['Alte Website', 'Bleibt einige Wochen auf dem Server, damit wir notfalls zurückschalten können. Danach sichern wir sie und entfernen sie.', false],
	];
@endphp

<x-layout.site title="Projektstand" heading="Projektstand" noindex>
	<x-layout.article>
		<x-slot:aside>
			<h1 class="hidden font-bold text-teal sm:block">Projektstand</h1>
			<div class="mt-8 text-gray-600">Stand 14. Dezember 2026, abends</div>
		</x-slot:aside>

		<p>Die neue Website ist seit dem 14. Dezember 2026 live. Hier steht, was noch offen ist: was wir anschauen möchten, auf welche Antworten wir warten, was noch nicht gebaut ist und was nach dem Go-live zu tun bleibt.</p>

		<div class="mt-16 flex flex-wrap gap-8">
			<x-ui.badge>{{ count($questions) }} {{ count($questions) === 1 ? 'Frage' : 'Fragen' }} an VIAK</x-ui.badge>
			@if (collect($questions)->where('go_live', true)->isNotEmpty())
				<x-ui.badge variant="danger">{{ collect($questions)->where('go_live', true)->count() }} davon vor dem Go-live</x-ui.badge>
			@endif
			<x-ui.badge>{{ count($unbuilt) }} noch nicht gebaut</x-ui.badge>
		</div>
	</x-layout.article>

	{{-- 1. What to look at, while there is any --}}
	@if ($review)
	<section class="mt-48 lg:mt-64">
		<header class="mb-8 sm:text-lg lg:text-xl">
			<h2 class="font-bold">Bitte anschauen</h2>
			<p class="mt-8">Neu seit der letzten Besprechung. Achtung: Das ist jetzt die echte Website. Bestellungen, Buchungen, Zahlungen und Mails sind echt, bitte nichts zum Testen bestellen.</p>
		</header>

		@foreach ($review as [$title, $url, $text])
			<div class="mt-16 border-t border-black pt-8 leading-[1.5] sm:mt-32 sm:pt-16 sm:text-lg sm:leading-[1.4] lg:text-xl">
				<div class="sm:grid sm:grid-cols-12 sm:gap-16 lg:gap-40">
					<div class="sm:col-span-4">
						<a href="{{ $url }}" target="_blank" class="font-bold underline decoration-1 underline-offset-[3px] hover:text-teal">{{ $title }}</a>
					</div>
					<div class="sm:col-span-8">{{ $text }}</div>
				</div>
			</div>
		@endforeach
	</section>
	@endif

	{{-- 2. Questions for the client --}}
	<section class="mt-48 lg:mt-64">
		<header class="mb-8 sm:text-lg lg:text-xl">
			<h2 class="font-bold">Fragen an VIAK</h2>
			<p class="mt-8">Was wir von VIAK brauchen. Die markierten braucht es vor dem Go-live, die übrigen halten nichts auf.</p>
		</header>

		@foreach ($questions as $i => $question)
			<div class="mt-16 border-t border-black pt-8 leading-[1.5] sm:mt-32 sm:pt-16 sm:text-lg sm:leading-[1.4] lg:text-xl">
				<div class="sm:grid sm:grid-cols-12 sm:gap-16 lg:gap-40">
					<div class="sm:col-span-4">
						<strong class="font-bold">{{ $i + 1 }}. {{ $question['title'] }}</strong>
						@if ($question['go_live'] ?? false)
							<div class="mt-4"><x-ui.badge variant="danger">Vor dem Go-live</x-ui.badge></div>
						@endif
					</div>
					<div class="max-sm:mt-8 sm:col-span-8">
						<p>{{ $question['text'] }}</p>
						<p class="mt-8 text-gray-600">Entscheidet: {{ $question['decides'] }}</p>
					</div>
				</div>
			</div>
		@endforeach
	</section>

	{{-- 3. Content VIAK enters --}}
	<section class="mt-48 lg:mt-64">
		<header class="mb-8 sm:text-lg lg:text-xl">
			<h2 class="font-bold">Inhalte</h2>
			<p class="mt-8">Was VIAK selbst pflegt oder uns liefert. Die Funktionen sind fertig, es fehlen die Texte, Bilder und Antworten.</p>
		</header>

		@foreach ($content as [$title, $text])
			<div class="mt-16 border-t border-black pt-8 leading-[1.5] sm:mt-32 sm:pt-16 sm:text-lg sm:leading-[1.4] lg:text-xl">
				<div class="sm:grid sm:grid-cols-12 sm:gap-16 lg:gap-40">
					<div class="sm:col-span-4"><strong class="font-bold">{{ $title }}</strong></div>
					<div class="max-sm:mt-8 sm:col-span-8">{{ $text }}</div>
				</div>
			</div>
		@endforeach
	</section>

	{{-- 4. Not built yet --}}
	<section class="mt-48 lg:mt-64">
		<header class="mb-8 sm:text-lg lg:text-xl">
			<h2 class="font-bold">Noch nicht gebaut</h2>
			<p class="mt-8">Für VIAK gibt es hier nichts zu tun.</p>
		</header>

		@foreach ($unbuilt as [$title, $text, $state, $goLive])
			<div class="mt-16 border-t border-black pt-8 leading-[1.5] sm:mt-32 sm:pt-16 sm:text-lg sm:leading-[1.4] lg:text-xl">
				<div class="sm:grid sm:grid-cols-12 sm:gap-16 lg:gap-40">
					<div class="sm:col-span-4">
						<strong class="font-bold">{{ $title }}</strong>
						<div class="mt-4 flex flex-wrap gap-8">
							<x-ui.badge :variant="$state === 'Offen' ? 'neutral' : 'warning'">{{ $state }}</x-ui.badge>
							@if ($goLive)
								<x-ui.badge variant="danger">Vor dem Go-live</x-ui.badge>
							@endif
						</div>
					</div>
					<div class="max-sm:mt-8 sm:col-span-8">{{ $text }}</div>
				</div>
			</div>
		@endforeach
	</section>

	{{-- 5. After the launch (2026-12-14) --}}
	<section class="mt-48 lg:mt-64">
		<header class="mb-8 sm:text-lg lg:text-xl">
			<h2 class="font-bold">Nach dem Go-live</h2>
			<p class="mt-8">Was nach dem Umschalten noch zu tun ist. Wo wir etwas von VIAK brauchen, ist es markiert.</p>
		</header>

		@foreach ($launch as [$title, $text, $needsViak])
			<div class="mt-16 border-t border-black pt-8 leading-[1.5] sm:mt-32 sm:pt-16 sm:text-lg sm:leading-[1.4] lg:text-xl">
				<div class="sm:grid sm:grid-cols-12 sm:gap-16 lg:gap-40">
					<div class="sm:col-span-4">
						<strong class="font-bold">{{ $title }}</strong>
						@if ($needsViak)
							<div class="mt-4"><x-ui.badge variant="warning">Braucht VIAK</x-ui.badge></div>
						@endif
					</div>
					<div class="max-sm:mt-8 sm:col-span-8">{{ $text }}</div>
				</div>
			</div>
		@endforeach
	</section>
</x-layout.site>
