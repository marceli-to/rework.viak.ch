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
		['Rhino-Lizenzen aus dem eLIS-Lager', '/dashboard/bestellungen', 'Seit dem 18. Dezember kommen Rhino-Lizenzen direkt aus dem eLIS-Lager von McNeel. Bei der offenen Lizenzbestellung liefert ein Klick die Lizenz aus, die Mail an die Kund:in geht von hallo@viak.ch. Noch geht nichts automatisch: Jede Lieferung braucht den Klick'],
		['Erinnerung für Mietlizenzen', '/dashboard/bestellungen', '«Erinnerung senden» bei den Mietlizenzen, die bald auslaufen, zeigt die Mail jetzt vorher und lässt sie anpassen'],
		['Datenschutzerklärung und Cookie-Banner', '/de/kontakt#datenschutz', 'Angepasst an das neue Tracking: neu Ziffer 8.4 (Herkunft von Besuchen) und in 11.11 die erweiterten Conversions von Google Ads, ein Eintrag «Meta-Werbung», LinkedIn Ads gestrichen. In der Fusszeile der Startseite stehen jetzt «Impressum» und «Datenschutz», die Google-Karte auf Kontakt lädt erst auf Klick'],
		['Angebote ohne eigenes Bild', '/de/angebote', 'Statt einer grauen Fläche zeigt ein Angebot ohne eigenes Bild jetzt das Bild seines ersten Kurses. 17 Angebote haben gar kein Bild, siehe «Inhalte»'],
	];

	$questions = [
		[
			'title' => 'Rhino-Lizenzen: Artikel und Bestand',
			'text' => 'Für die Lieferung aus dem eLIS-Lager ordnet eine Tabelle jedem Rhino-Artikel sein eLIS-Produkt zu. Acht Zeilen sind aus den Namen gelesen, die zwei «Lab license 30 seats» sind geraten. Ausserdem: Ab welchem Bestand pro Produkt sollen wir warnen, und wer bekommt die Warnung? Und darf eine EDU-Lizenz später ohne Kontrolle ausgeliefert werden? Geplant ist: automatisch nach der Zahlung bis 10 Lizenzen, für mehr, Lab, EDU und Unbezahltes weiter der Klick. Die Antwort folgt von Günes.',
			'decides' => 'Ob die Lieferung stimmt, wann gewarnt wird, und was automatisch geht.',
		],
		[
			'title' => 'KI-Zugang zu den Daten',
			'text' => 'Die Website hat einen Zugang für KI-Assistenten (MCP-Server), heute nur lesend: Kurstermine, Buchungen, offene Rechnungen, offene Lizenzbestellungen. Die Anmeldung für Claude ist gebaut. Jede Person meldet sich einmal mit ihrem eigenen VIAK-Konto an, Claude arbeitet in ihrem Namen, und jeder Aufruf wird protokolliert. Zugang haben, wie vorgeschlagen, nur Admins. Was soll der Zugang können? Welche Fragen soll er beantworten, und darf er auch etwas ändern (z.B. eine Lizenz als versendet markieren, eine Buchung erfassen)? Am einfachsten eine Liste mit Beispielen aus dem Alltag im Büro. Die Antwort folgt von Günes.',
			'decides' => 'Welche Werkzeuge der Zugang bekommt, und wer ihn nutzen darf.',
		],
		[
			'title' => 'Lizenzkatalog',
			'text' => 'Aus der Lizenzliste vom Oktober sind zwei Punkte offen: Gilt «Update Maxwell V5, node-locked / floating» (MXS-1501/1502) für das Plugin oder für Studio? Und stimmt die Gruppierung der Lizenzen in Produkte? Beides lässt sich auch selbst im Dashboard umstellen.',
			'decides' => 'Unter welchem Produkt die Lizenzen stehen.',
		],
	];

	$content = [
		['Shop-Texte auf die Angebotsseiten', 'Der alte Shop 3d-software.ch bringt etwa fünfmal so viele Besuche über Google wie visualisierungs-akademie.ch, vor allem mit Rhinoceros, ZBrush, Cinema 4D und Enscape. Seine Adressen leiten jetzt auf die Angebotsseiten, die aber nur einen Bruchteil seines Textes haben (Rhinoceros 650 statt 4600 Wörter). Damit die Rankings bleiben, gehören die Abschnitte des Shops (Einleitung, Funktionen, Plugins, Lizenzierung) auf die Angebots- oder «Was ist …?»-Seite, zuerst bei diesen vier.'],
		['Bilder für die Angebote', 'Nur Rhinoceros hat ein eigenes Bild. Gar keines haben Cinema 4D, Corona Renderer, Drakon, Unreal Engine, Veras, FormZ, KeyShot, Anima, RealFlow, HDR Light Studio, myArchitectAI, Bongo, VisualARQ, Lands Design, Karamba3D, RhinoIO und Maxon One. Hochladen im Dashboard beim Angebot, im Format 16:9, 1600 Pixel breit oder mehr, mit Alt-Text.'],
		['Titel und Beschreibungen für Google', 'Die Startseite heisst bei Google «Home • Visualisierungs-Akademie», und Kurse, Alle Angebote, Software, Firmenschulung, Über uns und Kontakt haben alle denselben alten Satz. VIAK schreibt für jede dieser Seiten eine Beschreibung (bis 155 Zeichen) und für die Startseite einen Titel, wir setzen sie ein. Die Beschreibungen der Angebote trägt VIAK selbst im Dashboard unter «Metatags + SEO» ein, zuerst bei Cinema 4D, ZBrush, Enscape, Twinmotion, Lumion, V-Ray, Corona, KeyShot und Karamba3D.'],
		['Neue Kurse', 'ComfyUI, SketchUp & D5 Render, Figma Weave, Rendering-Finish mit Photoshop & KI und Enscape & Veras bleiben nicht publiziert, sie sind auf der Website also nicht sichtbar. Gebühr, Kursleitung, Bilder und Daten ergänzt VIAK und publiziert sie dann selbst.'],
	];

	$unbuilt = [
		['Zweiter Faktor für Admins', 'Anmeldung mit Authenticator-App und Notfallcodes, auch für den KI-Zugang. Ein Browser bleibt nach einem Code 30 Tage vertraut. Pflicht wird sie ab einem Tag, den VIAK nennt; bis dahin erinnern ein Hinweis im Dashboard und drei Mails.', 'Offen', false],
		['Rhino-Lizenzen automatisch', 'Eine Warnung, bevor das eLIS-Lager leer ist, und danach die automatische Lieferung nach der Zahlung. Wartet auf die Antworten unter «Fragen an VIAK».', 'Offen', false],
	];

	// [title, text, needs VIAK, done]
	$launch = [
		['Google Search Console', 'Damit Google die Rankings von 3d-software.ch schneller auf die neue Adresse überträgt, meldet VIAK dort den Umzug: Property 3d-software.ch → Einstellungen → Adressänderung → visualisierungs-akademie.ch. Das braucht Inhaberrechte auf beiden Properties. Die Weiterleitungen dafür sind geprüft (204 alte Adressen, je eine Weiterleitung).', true, false],
		['Google Ads: Anzeigen und zweites Konto', 'Tomi zieht die Kampagnen von «3D Software» ins Hauptkonto um und schliesst das alte Konto. Zehn Anzeigen zeigen noch auf alte WordPress-Adressen, sie bekommen ihre neue Zieladresse.', true, false],
		['Produkt-Domains', 'v-ray.ch, rhino-3d.ch, cinema-4d.ch und die übrigen leiten direkt auf ihre Angebotsseite. vray.ch und hdrlightstudio.ch liegen bei Hoststar, wo wir keinen Zugang haben: Anleitung an VIAK geschickt.', true, false],
		['Rankings', 'Wir beobachten jede Woche bis Ende Januar, ob die Seiten ihre Plätze bei Google halten. Ein paar Wochen Bewegung sind normal, solange Google die Weiterleitungen verarbeitet.', false, false],
		['Kreditkarte und TWINT', 'Bei der ersten echten Zahlung prüfen wir, dass Stripe sie meldet und die Rechnung im Backoffice als bezahlt erscheint.', false, false],
		['Alte Website', 'Bleibt noch einige Wochen auf dem Server, damit wir notfalls zurückschalten können. Danach sichern wir sie verschlüsselt und entfernen sie, mit den alten Kopien des Shops.', false, false],
		['Meta-Pixel', 'Lädt seit dem 19. Dezember nur noch mit Zustimmung im Cookie-Banner, und Meta bekommt die Käufe und Anfragen.', false, true],
		['Google Ads: Käufe als Conversion', 'Seit dem 19. Dezember zählt Google Ads jeden Kauf mit seinem Betrag (netto, «Kauf») statt jedes Formular pauschal mit CHF 100, mit erweiterten Conversions. Anfragen, Konten, Warenkorb und Newsletter zählen als sekundäre Conversions.', false, true],
		['Herkunft der Kund:innen', 'Bei jeder Buchung, Lizenzbestellung und jedem neuen Konto halten wir fest, über welchen Werbelink sie kam.', false, true],
		['Rechnungen in Run My Accounts', 'Gebucht wird netto, die MWST auf 22011, Lizenzen auf 3200. Die QR-Referenz geht mit, damit Bankzahlungen der Rechnung zugeordnet werden. Auf der Rechnung stehen MWST-Nummer, Menge und Einzelpreis.', false, true],
		['Sicherheit und Backups', 'Die Website ist gehärtet und auf dem neusten Stand, die Datenbank ist aus dem Internet nicht mehr erreichbar. Jede Nacht geht ein verschlüsseltes Backup in den Drive «VIAK Data».', false, true],
		['Admin-Konten', 'Statt neun haben nur noch vier Konten die Admin-Rolle. Die übrigen Konten bleiben bestehen, ohne Zugriff aufs Backoffice.', false, true],
	];
@endphp

<x-layout.site title="Projektstand" heading="Projektstand" noindex>
	<x-layout.article>
		<x-slot:aside>
			<h1 class="hidden font-bold text-teal sm:block">Projektstand</h1>
			<div class="mt-8 text-gray-600">Stand 19. Dezember 2026</div>
		</x-slot:aside>

		<p>Die neue Website ist seit dem 14. Dezember 2026 live. Hier steht, was noch offen ist: was wir anschauen möchten, auf welche Antworten wir warten, was noch nicht gebaut ist und was nach dem Go-live zu tun bleibt, und was davon schon erledigt ist.</p>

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
			<p class="mt-8">Was wir als Nächstes bauen.</p>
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
			<p class="mt-8">Was nach dem Umschalten noch zu tun ist, und was seither erledigt ist. Wo wir etwas von VIAK brauchen, ist es markiert.</p>
		</header>

		@foreach ($launch as [$title, $text, $needsViak, $done])
			<div class="mt-16 border-t border-black pt-8 leading-[1.5] sm:mt-32 sm:pt-16 sm:text-lg sm:leading-[1.4] lg:text-xl">
				<div class="sm:grid sm:grid-cols-12 sm:gap-16 lg:gap-40">
					<div class="sm:col-span-4">
						<strong class="font-bold">{{ $title }}</strong>
						@if ($done)
							<div class="mt-4"><x-ui.badge variant="success">Erledigt</x-ui.badge></div>
						@elseif ($needsViak)
							<div class="mt-4"><x-ui.badge variant="warning">Braucht VIAK</x-ui.badge></div>
						@endif
					</div>
					<div class="max-sm:mt-8 sm:col-span-8">{{ $text }}</div>
				</div>
			</div>
		@endforeach
	</section>
</x-layout.site>
