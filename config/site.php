<?php

declare(strict_types=1);

/*
 * The public site ([[00-foundation]]).
 */

return [

	/*
	 * Locales whose URLs exist. **German only** — EN is out of scope for this
	 * rework (Marcel, 2026-09-18) — but the prefix stays, because the legacy
	 * URLs are indexed and prefixed:
	 *
	 *   /de, /de/kurse, /de/kurs/{slug}/{uuid}, /de/kontakt …
	 *
	 * Verified against production: `/kurse` unprefixed returns **404**, so the
	 * prefix is not decorative. Keeping it costs nothing, preserves every
	 * indexed URL, and leaves `/en/` free — which is exactly the property
	 * `04-content.md` wants, where turning EN on is a config change rather than
	 * a rebuild. Add `'en'` here and the routes exist.
	 */
	'locales' => ['de'],

	/*
	 * The host the site is actually indexed under. The repository is named
	 * after `viak.ch`, which **301s to this** — a detail worth not tripping
	 * over when writing canonical tags and the redirect map.
	 */
	'canonical_host' => env('SITE_CANONICAL_HOST', 'visualisierungs-akademie.ch'),

	/*
	 * Where `/.well-known/security.txt` sends a report of a weakness
	 * ([[SecurityTxtController]]). Not the Kontakt page's address: the one
	 * the alarms of the site go to as well (Christoph, 2026-12-19).
	 */
	'security_contact' => 'hallo@viak.ch',

	/*
	 * The old licence shop's hosts ([[ShopRedirects]], 2026-11-12). The
	 * rework replaces 3d-software.ch (`05-licences.md`); at the cutover its
	 * domain points here too, and every request on it is sent to the page
	 * that took its place, on the canonical host.
	 */
	'shop_hosts' => ['3d-software.ch', 'www.3d-software.ch'],

	/*
	 * Path segments per locale, so `/de/kurs/…` can become `/en/course/…`
	 * without either being hardcoded at a call site. The German values are the
	 * legacy ones, unchanged, because they are what is indexed — note `kurse`
	 * plural for the list and `kurs` singular for the detail, which is legacy's
	 * own inconsistency and not ours to tidy.
	 */
	'segments' => [
		'de' => [
			'courses' => 'kurse',
			'course' => 'kurs',
			'experts' => 'experten',
			'expert' => 'experte',
			'contact' => 'kontakt',
			'about' => 'ueber-uns',
			'training' => 'firmenschulung',
			// One Vorhaben, `/de/vorhaben/{slug}` ([[04-content]]). New, so
			// nothing indexed to keep.
			'project' => 'vorhaben',
			// The software list and one software's page, `/de/software/{slug}`
			// ([[05-licences]]). New; 3d-software.ch's URLs are a cutover question.
			'software' => 'software',
			// The catalogue, `/de/angebote` ([[14-angebote]], 2026-10-29): Kurse
			// and Software are pages under it. So far only one licence's page,
			// `/de/angebote/software/{slug}`; the rest moves with the nav.
			'offers' => 'angebote',
			// An Angebot's *Was ist …?* page, `/de/angebote/rhinoceros/was-ist-rhinoceros`
			// (#70, the client's website texts: `Alle Angebote/Rhino/Was-ist-Rhino`).
			'what_is' => 'was-ist',
			// The homepage footer's newsletter form posts here; no page of its own.
			'newsletter' => 'newsletter',
			// The site search's result page ([[15-search]]). New, not indexed.
			'search' => 'suche',
			// Legacy's indexed page, which 301s to `training` (`04-content.md`).
			'training_legacy' => 'individualschulungen',
			'basket' => 'warenkorb',
			'checkout' => 'checkout',
			'account' => 'konto',
			'documents' => 'dokumente',

			// Paying an invoice by card, legacy's `/de/zahlung/rechnung/{uuid}`
			// and `/de/zahlung/erfolgreich`, linked from the course confirmation
			// mail ([[PaymentController]]).
			'payment' => 'zahlung',
			'invoice' => 'rechnung',
			'success' => 'erfolgreich',

			/*
			 * The portals ([[08-accounts]]). Legacy's own two trees —
			 * `/de/student/profil` and `/de/experte/profil` — kept whole,
			 * because a user holding two roles needs two of them and the role
			 * in the path is what separates them. Only the *segments* move in
			 * here, so `/en/student/profile/…` exists the day EN does.
			 */
			'student' => 'student',
			'profile' => 'profil',
			'event' => 'veranstaltung',
			'address' => 'adresse',
			'create' => 'erstellen',
			'edit' => 'bearbeiten',

			/*
			 * The two screens under an expert's course, and **they are English
			 * inside the German path** — `/de/experte/profil/kurs/veranstaltung/
			 * {uuid}/message` and `/file-upload`. Legacy's own spelling, kept
			 * for the same reason `/de/checkout/basket` is: parity, and nothing
			 * behind a login is indexed, so it is a small question rather than
			 * an SEO one ([[SiteUrl::checkout]]).
			 */
			'message' => 'message',
			'upload' => 'file-upload',
			'participants' => 'teilnehmerliste',
		],
		'en' => [
			'courses' => 'courses',
			'course' => 'course',
			'experts' => 'experts',
			'expert' => 'expert',
			'contact' => 'contact',
			'about' => 'about-us',
			'training' => 'corporate-training',
			'project' => 'project',
			'newsletter' => 'newsletter',
			'training_legacy' => 'individual-training',
			'basket' => 'basket',
			'checkout' => 'checkout',
			'account' => 'account',
			'documents' => 'documents',
			'student' => 'student',
			'profile' => 'profile',
			'event' => 'event',
			'address' => 'address',
			'create' => 'create',
			'edit' => 'edit',
			'message' => 'message',
			'upload' => 'file-upload',
			'participants' => 'participants',
		],
	],

	/*
	 * Defaults for the head, from legacy's `config/seo.php` verbatim.
	 *
	 * Note that the site's name for SEO is **not** `APP_NAME`. Legacy keeps the
	 * legal entity — "Visualisierungs-Akademie Schweiz GmbH" — in `APP_NAME` for
	 * mail, and uses the short form in titles. The rework's `APP_NAME` is the
	 * short form, so the two agree; this stays as the single place a page title's
	 * suffix comes from.
	 */
	'seo' => [
		'description' => 'Visualisierungs-Akademie Schweiz GmbH - Seminare, Workshops und Individualschulungen',

		/*
		 * Carried across verbatim. Google has ignored `meta keywords` since 2009
		 * and it does nothing — but removing something the live site sends is a
		 * decision, not a port, so it comes across and can go deliberately later.
		 */
		'keywords' => 'Visualisierungs-Akademie Schweiz: Seminare, Kurse, Schulung, Weiterbildung, Workshops, Graphic Recording und Visualisierungen in Strategie, Change, Innovation, Vision, 3D-Software, Zeichnen',

		'image' => '/assets/img/viak-og.jpg',

		/*
		 * The school in structured data ([[StructuredData::organization]],
		 * 2026-12-15): what the Kontakt page and the homepage's links say,
		 * LinkedIn with them since 2026-12-18 (`site/landing/_footer`).
		 * The address comes from `documents.creditor`.
		 */
		'organization' => [
			'email' => 'hallo@visualisierungs-akademie.ch',
			'telephone' => '+41 43 501 40 40',
			'same_as' => [
				'https://www.facebook.com/ViAkSchweiz',
				'https://www.instagram.com/viak.ch/',
				'https://www.linkedin.com/company/visualization-academy-switzerland-llc/',
			],
		],
	],

];
