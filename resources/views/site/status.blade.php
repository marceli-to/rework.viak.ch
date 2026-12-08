{{--
	*Projektstand*, `/de/projektstand` (2026-10-20): what is still open when
	the client reviews the prototype, in the site's own look. Each part a plain
	heading and lead, full width (Marcel, 2026-10-20: no grid, no number), then
	rows on a black rule, the title in `span-4` and the text in `span-8`.

	The content is `.rework/Open-Questions.md`, the chunk docs' open points
	and `Todo.md`'s cutover list, rewritten for the client. Not linked, not
	in the sitemap, `noindex`. Remove it before the launch.
--}}
@php
	$review = [
		['Kasse: Rechnungsadresse', '/de/checkout/address', 'Neu: «Alternative Rechnungsadresse erfassen», standardmässig aus. Der RAV-Hinweis ist auf deinen kürzeren Text gekürzt. Das Formular für RAV-Adressen (Strasse optional, Zusatzzeile, E-Mail) folgt'],
		['Kasse: Bestellung abgeschlossen', '/de/checkout/confirmation', 'Der Link unten heisst jetzt «Zu allen Angeboten» und führt zur Übersicht'],
		['Firmenschulung', '/de/firmenschulung', 'Dein neuer Text. Titel und Text kann VIAK jetzt selbst ändern: im Dashboard unter Seiteninhalte, Firmenschulung, zusammen mit den Kundenmeinungen'],
		['Profil: Mietlizenzen (Hinweis)', '/de/konto', 'Hinter «Gültig bis» ein Stern, unter der Liste der Hinweis zur effektiven Laufzeit'],
		['Über uns', '/de/ueber-uns', 'Neu: «Seit 20 Jahren dabei und doch brandneu!» steht links unter dem Titel, daneben der Text aus deinem Dokument. Beides kann VIAK jetzt selbst ändern: im Dashboard unter Seiteninhalte, Über uns'],
		['Kontakt', '/de/kontakt', 'Anreise mit den neuen Texten: Tramhaltestelle «Löwenbräu», Parkhaus KVZ'],
		['Profil: Mietlizenzen', '/de/konto', 'Neu: jede laufende Jahresmietlizenz der Kund:in mit «Gültig bis» (Bestelldatum plus ein Jahr) und «Verlängern», das zum Produkt im Shop führt. Eine abgelaufene bleibt noch 30 Tage mit «Abgelaufen» stehen. Die Liste erscheint nur bei Kund:innen mit einer Mietlizenz. Gekaufte Lizenzen laufen nicht ab und stehen wie bisher unter Bestellungen'],
		['Vorhaben: Firmenschulung', '/dashboard/vorhaben', 'Neu im Vorhaben-Formular: «Firmenschulung-Teaser». Angekreuzt endet die Seite mit dem Firmenschulung-Block der Startseite und seinem Button «Firmenschulung anfragen». Bei Teams & Unternehmen ankreuzen, der Link im Text kann dann weg'],
		['Startseite: Aktuell', '/de', 'Zeigt jetzt drei News statt zwei'],
		['Das könnte dich auch interessieren', '/de/angebote/adobe-after-effects', 'Auf Angebots- und Kursseiten ein Slider mit Punkten darunter, wenn mehr Empfehlungen gewählt sind als in eine Zeile passen. Ein Kurs, der auf der Angebotsseite schon unter Kurse steht, wird dort nicht noch einmal empfohlen'],
	];

	$questions = [
		[
			'title' => 'KI-Zugang zu den Daten',
			'text' => 'Die Website hat einen Zugang für KI-Assistenten (MCP-Server), heute nur lesend: Kurstermine, Buchungen, offene Rechnungen, offene Lizenzbestellungen. Die Anmeldung für Claude ist gebaut: Christoph kann den Zugang in Claude für die ganze Firma hinzufügen und auf Staging schon ausprobieren. Jede Person meldet sich dann einmal mit ihrem eigenen VIAK-Konto an, Claude arbeitet in ihrem Namen, und jeder Aufruf wird protokolliert. Zugang haben, wie vorgeschlagen, nur Admins. Was soll der Zugang können? Welche Fragen soll er beantworten, und darf er auch etwas ändern (z.B. eine Lizenz als versendet markieren, eine Buchung erfassen)? Am einfachsten eine Liste mit Beispielen aus dem Alltag im Büro. Die Antwort folgt von Günes.',
			'decides' => 'Welche Werkzeuge der Zugang bekommt, und wer ihn nutzen darf.',
		],
	];

	$content = [
		['Angebotsseiten', 'Alle Texte sind erfasst. Die Bilder ergänzt VIAK laufend, vor oder nach dem Go-live.'],
		['Neue Kurse', 'ComfyUI, SketchUp & D5 Render, Figma Weave, Rendering-Finish mit Photoshop & KI und Enscape & Veras bleiben nicht publiziert, sie sind auf der Website also nicht sichtbar. Gebühr, Kursleitung, Bilder und Daten ergänzt VIAK nach dem Go-live und publiziert sie dann selbst.'],
		['Tests', 'VIAK testet den Prototyp vor dem Go-live.'],
	];

	$unbuilt = [
		['Tracking: Buchungen als Conversion', 'Damit Google Ads nur echte Käufe mit ihrem Betrag zählt statt jedes Formular pauschal mit CHF 100, meldet die Bestätigungsseite den Kauf an den Tag Manager. Kommt nach dem Go-live.', 'Zurückgestellt', false],
		['Tracking: Herkunft der Kund:innen', 'Für VIAK gibt es hier nichts zu tun. Wir halten bei jeder Buchung fest, über welchen Werbelink sie kam, damit Google Analytics zeigt, welche Werbung zu Käufen führt. Dazu im Dashboard eine Übersicht der Antworten auf «Wie bist Du auf uns aufmerksam geworden?».', 'Offen', false],
		['Gutscheincodes für Software', 'Je Code wählt VIAK, ob er für Kurse, für Software oder für beides gilt. Neu (VIAK, 3. Dezember): ein Code kann auf bestimmte Produkte oder auf die Produkte eines Herstellers beschränkt werden. Der Rabatt wird vom Preis exkl. MWST abgezogen und steht auf der Rechnung, die Kreditkarte wird um denselben Betrag weniger belastet. Ein Code zählt pro Bestellung einmal. Die bestehenden Codes gelten weiter nur für Kurse.', 'Offen', false],
	];

	$launch = [
		['Kreditkarte und TWINT', 'Die neue Website zahlt über das bestehende Stripe-Konto von VIAK, mit demselben Schlüssel wie heute. Neu im Live-Modus des Kontos: TWINT einschalten und einen Webhook einrichten (die heutige Website hat keinen), das machen wir. Auf der Testumgebung läuft beides schon im Testmodus desselben Kontos, es wird nichts belastet.', false],
		['Buchhaltung', 'Run My Accounts: Kartenzahlungen werden dort verbucht. Bis zum Go-live wird nichts an die Buchhaltung geschickt.', false],
		['Mails', 'Im Prototyp gehen alle Mails an eine Testadresse, nie an Kund:innen.', false],
		['Newsletter', 'Die Anmeldungen gehen wie heute an Mailchimp. Im Prototyp werden sie nur aufgezeichnet.', false],
		['Daten', 'Ein frischer Export der heutigen Datenbank für den Umzug (der Prototyp arbeitet mit dem Stand vom 11. September 2026), danach Kontrolle der übernommenen Kurse, Buchungen und Rechnungen. Am selben Tag ein Export des Shops 3d-software.ch: seine Bestellungen und Kundinnen und Kunden kommen mit (bestehende Konten werden über die E-Mail-Adresse zusammengeführt), dazu eine Liste der Bestellungen, deren Status wir angenommen haben.', false],
		['Mietcomputer', 'Beim Umzug prüfen, ob gebuchte Mietcomputer die verfügbare Anzahl eines Termins übersteigen. Ab 2027 bietet VIAK bewusst keine Mietcomputer mehr an, es betrifft also nur die Termine bis Ende 2026.', false],
		['Weiterleitungen', 'Alle heutigen Adressen, auch die von 3d-software.ch, leiten auf die neuen um, damit Suchmaschinen und Lesezeichen weiter funktionieren.', false],
		['Server', 'PHP-Version, Hintergrundprozesse für Mails und PDFs, Upload-Grösse, Spamschutz des Kontaktformulars für die echte Domain.', false],
		['Kursunterlagen', 'Die hochgeladenen Kursunterlagen in einen geschützten Speicher verschieben.', false],
	];
@endphp

<x-layout.site title="Projektstand" heading="Projektstand" noindex>
	<x-layout.article>
		<x-slot:aside>
			<h1 class="hidden font-bold text-teal sm:block">Projektstand</h1>
			<div class="mt-8 text-gray-600">Stand 8. Dezember 2026</div>
		</x-slot:aside>

		<p>Die neue Website ist fast fertig. Hier steht, was noch offen ist: was wir anschauen möchten, auf welche Antworten wir warten, was noch nicht gebaut ist und was vor dem Go-live zu tun bleibt.</p>

		<div class="mt-16 flex flex-wrap gap-8">
			<x-ui.badge>{{ count($questions) }} {{ count($questions) === 1 ? 'Frage' : 'Fragen' }} an VIAK</x-ui.badge>
			@if (collect($questions)->where('go_live', true)->isNotEmpty())
				<x-ui.badge variant="danger">{{ collect($questions)->where('go_live', true)->count() }} davon vor dem Go-live</x-ui.badge>
			@endif
			<x-ui.badge>{{ count($unbuilt) }} noch nicht gebaut</x-ui.badge>
		</div>
	</x-layout.article>

	{{-- 1. What to look at --}}
	<section class="mt-48 lg:mt-64">
		<header class="mb-8 sm:text-lg lg:text-xl">
			<h2 class="font-bold">Bitte anschauen</h2>
			<p class="mt-8">Die Seiten des Prototyps. Zahlungen laufen über eine Testseite, Mails gehen an eine Testadresse: es kann gefahrlos bestellt und gebucht werden. Die Zugangsdaten folgen separat.</p>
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
			<p class="mt-8">Das meiste davon wartet auf eine der Fragen oben.</p>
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

	{{-- 5. Before the launch --}}
	<section class="mt-48 lg:mt-64">
		<header class="mb-8 sm:text-lg lg:text-xl">
			<h2 class="font-bold">Vor dem Go-live</h2>
			<p class="mt-8">Was wir beim Umschalten erledigen. Wo wir etwas von VIAK brauchen, ist es markiert.</p>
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
