# 18 — SEO and GEO (running since the switch)

What search engines and AI assistants see of the site, and how that is
watched. **New, not parity**: legacy and 3d-software.ch sent no `llms.txt` and
no structured data. Until 2026-12-17 these sections closed
`09-public-site.md`; they moved here under their headings when SEO became
work of its own, with a watch that runs for weeks after the cutover
(Christoph).

## Status

| | |
|---|---|
| Built | `/llms.txt`; `/robots.txt` by environment; JSON-LD on every public page ([[StructuredData]]); the shop's URLs by article number and the old WordPress URLs in one 301; `noindex` on the sign-in and checkout screens; alt texts; a title and a description for search on the licence pages, with a fallback that says *kaufen* and a price, and a title for search on the Angebot (2026-12-17, deployed the same day) |
| Waiting | the Angebot pages' text (`Open-Questions.md` #84), titles and descriptions (#85; #87: Oliver's texts), the ads' final URLs (#86) |
| Running | the rankings in Semrush, weekly until the end of January 2027 (*Watching the rankings*); Search Console (`Deploy.md`, *Search Console, around the switch*), its baseline for visualisierungs-akademie.ch exported (*Search Console baseline*); 3d-software.ch's property holds nothing before 2026-12-16, so Semrush is its before |
| Not measured | Core Web Vitals |

## `/llms.txt` — 2026-10-30

New, not parity: legacy has none. What VIAK is, for AI assistants
(llmstxt.org), the way Marcel's other projects do it (gotaticket): a route and
a Blade view, `text/markdown`, not a file in `public/` ([[LlmsController]],
`resources/views/site/llms.blade.php`).

- A summary, then the rules an answer about VIAK gets wrong easily: Angebot =
  a tool with courses, licences or both; the course invoice only once the
  course is confirmed; courses VAT-exempt, licences exkl. `invoice.vat_rate`;
  the laptop at `invoice.rental_fee`; licences sent after payment; Firmenschulung
  on request; the address. Every statement is one the site already makes.
- Then the fixed pages, and **every Angebot under its category exactly as
  *Alle Angebote* has it**: the sections moved out of [[OfferController]] into
  [[Angebote]], which both read. So the file follows the catalogue and needs
  no editing when VIAK adds an Angebot or sorts one into a category (#66).
- Links on the canonical host, as the sitemap's.
- Titles go out with `{!! !!}`: escaped, `&` reads `&amp;` in Markdown.

Marcel shows the wording to the client. `LlmsTest` pins the rules and the
sections.

## `/robots.txt` by environment — 2026-10-30

`public/robots.txt` is gone; `/robots.txt` is a route ([[RobotsController]]).
**Production** answers as before: everything allowed, the sitemap named on the
canonical host. **Everywhere else** (staging, a laptop) `Disallow: /`, so a
copy of the site shown to the client stays out of search results. Under Herd
it answers 404 with the right body (the quirk in `Todo.md`); the real server
gives 200.

## SEO and GEO — 2026-12-15

A check before go-live (Christoph, 2026-12-11), against production, staging
and Semrush's Swiss data. **The technical base held**: canonical, `hreflang`,
the sitemap, `robots.txt` by environment, `llms.txt`, every legacy URL in one
301, server-rendered pages. What it found, and what was done on the branch
`seo-geo`:

- **3d-software.ch carries the organic traffic**, about five times this
  site's. Four of its URLs that rank were missing from the redirect map:
  Shopware serves a product under every name it ever had, and the map knew
  one. [[ShopRedirects]] now takes an unknown path that ends in an article
  number by that number, through a mapped path with the same number when
  there is one. `/public/Rhinoceros-8/RHN-1002`, the shop URL with the most
  traffic (already 404 in the shop), goes to Rhino 9.
- **An expert who is unlisted lost an indexed page.** Expert pages bring
  visitors from Google (Oliver Schmid's, Semrush). Staging 404'd his, but only
  because its scrubbed copy has him unlisted; production lists him (checked
  2026-12-15). Unlisting anyone in the dashboard would do the same, so an
  expert who is not listed now 301s to *Über uns*
  ([[ExpertController::show]]); `port:check-urls` asks for every legacy
  expert, listed or not.

**Staging's data is scrubbed** (`db:scrub`): the experts' names on staging are
not production's (the uuid of Remo Kast is *Sandro Peter* there), so a check
of names, images or who is listed belongs on production. The checks above were
repeated on production on 2026-12-15, after the switch: the shop URLs by
article number, the sitemap, the `&amp;amp;`, the missing JSON-LD and the thin
Angebot pages hold there as on staging.
- **The *Was ist …?* pages were not in the sitemap**, though they were made as
  a way in from Google (#70). They are now. Their description showed
  *McNeel &amp;amp; Associates*: the text was stripped of tags but not of
  entities. [[Seo::excerpt]] does both; the expert page uses it for its
  description too, which until now was the site default.
- **Structured data**, new ([[StructuredData]]): one JSON-LD `@graph` per
  public page with the school (`EducationalOrganization`, the Kontakt page's
  address and numbers) and the website; a course adds `Course` with a
  `CourseInstance` per upcoming date (times, place or online, fee, sold out),
  a licence page a `Product` per licence block with an `Offer` per listed
  variant, priced **excluding VAT** as the page shows it; an expert a
  `Person`; the catalogue pages a `BreadcrumbList`. Only what the page shows.
  `SitemapTest` parses it on every page in the sitemap.

**Not changed, on purpose:**

- **Two `h1` on most pages**: the phone's header row is one, legacy's, and
  `CoursePageTest` pins it. Google does not mind two.
- **`meta keywords`**: still legacy's. Ignored by search engines; removing it is
  a decision for another day (`config/site.php`).
- **Copy**: the Angebot pages that inherit the shop's rankings are a fraction of
  its text, and the fixed pages' titles and descriptions are legacy's
  (`Open-Questions.md` #84, #85, Oliver's).
- **Core Web Vitals** were not measured: PageSpeed's quota was spent. Measure on
  production after the switch (`Deploy.md`).

### The audit after the switch — 2026-12-16

A crawl of production (165 pages from the sitemap and every internal link),
the 37 URLs Semrush has ranking for either old domain, and Semrush's Swiss
keywords and competitors. Fixed on `seo-geo`:

- **`/de/de/…` 404'd.** Legacy's course texts link `../../de/kurs/…` and
  `../../de/kontakt`, which from a course page resolve to `/de/de/…`
  (Blender Modeling, Premiere Pro). The locale twice now 301s to the path
  with it once (`routes/web.php`, last in the locale group), and a legacy
  course URL straight to the course, in one hop.
- **The sign-in screens, the basket and the checkout were indexable**, each
  with the site's default description. Every page on the layout's `auth`
  flag, legacy's `is-auth`, now says `noindex` (and `follow`): 24 views, none
  meant for search.
- **`/de/angebote` was not in the sitemap**, reachable only through links.
- **Descriptions carried line breaks and ran to 315 characters**: editors'
  `seo_description` as typed. The layout sends every description through
  [[Seo::excerpt]], one line, cut at a word at 160 with `…`.

- **Nine course texts link legacy's `/de/kurs/{slug}/{uuid}`**: each works,
  through a 301. `php artisan content:relink` ([[RelinkContent]]) points
  every link in the copy that reaches its page through a redirect at the
  page itself, and lists those that end in a 404. **It asks the app**, through
  its own HTTP kernel, rather than carrying a map of its own: the routes and
  the shop's map already know where everything went. A one-off on
  production's data, so it reports by default and saves with `--write`
  (`Deploy.md`, step 6).
- **661 of 737 images had an empty `alt`**, the course, software, licence
  and Angebot cards most. A card's picture now falls back to the card's
  title, as the *Was ist …?* page's did already; an alt the editor gave the
  image still wins. So do the homepage's news and *Über uns* pictures. **Not**
  the logos, decorative on purpose beside the name (Oliver, 2026-11-17), nor
  the homepage hero, a background behind its own headline.

### Alt texts per image — 2026-12-16

The card's title is a stand-in; what the picture shows is better, for image
search and for anyone who cannot see it. The dashboard has had an alt field
per image all along (`ImageSection.vue`); nobody filled it.

`database/data/media-alts.json` holds a text for each of the **73 pictures**
the public pages showed on 2026-12-16 (from the production crawl), keyed by
file name, which the media row and the image URL share. Each was written
looking at the image, with **one** keyword of its page where it fits: the
software (*Rhinoceros*, *Twinmotion*, *V-Ray für SketchUp* …), *Kurs*, and
*Innenvisualisierung* / *Architekturvisualisierung*, the latter two from
Semrush (*innenvisualisierung*: 1000 searches a month, difficulty 5). One
phrase, not a list: a list in an alt is keyword stuffing. The 24 portraits
are left out; their cards and pages name the person already.

`php artisan media:import-alts` ([[ImportMediaAlts]]) fills a picture's alt
only where it is empty, so an editor's text wins; it reports by default and
saves with `--write` (`Deploy.md`, step 6). **The main picture of a course,
an Angebot, a licence page and a *Was ist …?* page now reads its own alt
first**: until now the page title overrode it, so an alt set in the
dashboard never reached those pages.

Found and **not** fixed here:

- **viak.ch takes two or three hops** (`www.viak.ch` → `viak.ch` → here → the
  new URL): Plesk's, not the app's. **No HSTS header.**
- **Search shows two old addresses**, *Ausstellungsstrasse 15* and
  *Limmatstrasse 40*, for the Kontakt page and the homepage: the business
  profile and directories should say Limmatstrasse 291, as the site does.
- **Core Web Vitals** still unmeasured: PageSpeed's quota was spent again.
  Measured instead: HTML in 111 ms (median), AVIF and WebP with `srcset`,
  CSS brotli'd and cached for a year, Turnstile on Kontakt only.

### Old WordPress URLs — 2026-12-16

**Google Ads disapproved about 1000 ads** (*Destination not working*): their
final URL is `https://visualisierungs-akademie.ch/category/bildung/`, which
answered 301 to the same path without its slash (Laravel's rule in
`public/.htaccess`) and then 404. The path is not 3d-software.ch's, as first
thought: that host 301s every path already ([[ShopRedirects]]). It is the
**WordPress site this domain ran before legacy**, whose URLs nobody mapped.

What there was, from two sources: the Wayback Machine's index of the host
(48 paths besides assets, among them `/category/{bildung,experts,team,fullservice}`,
`/bildung/{course}`, `/experts/{name}`, `/news/…`, `/team`, `/kontakt`,
`/impressum`), and the final URLs of every ad in the three Google Ads
accounts (Windsor.ai): besides `/category/bildung/`, **nine enabled ads point
at `/bildung/{course}/`**, all 404, two of them already disapproved
(`/bildung/sketchup/`, `/bildung/vr_architektur/`), the rest not yet
re-checked by Google.

[[OldSiteRedirects]] sends each in **one 301**: `/category/bildung` and
`/bildung` to the course list, each `/bildung/{course}` the ads hold to the
course that replaced it, else its Angebot, else the list (the chains of
[[ShopRedirects]], which gained `course:`), the expert and team pages to
*Über uns*, `/kontakt` and `/impressum` to Kontakt. Anything else under
these first segments, and WooCommerce's `/product`, `/product-category` and
`/shop`, goes by its words: a course word to Kurse, a shop word to Software,
the rest to *Alle Angebote*. **Only these first segments** reach it; any
other unknown path is still a 404, not a soft redirect to the homepage.

- **The query string is kept** (unlike the old shop's): `gclid` and `utm_*`
  have to reach the page, or the click is not counted.
- **`public/.htaccess` skips the trailing-slash rule for the same segments**,
  so `/category/bildung/` is one hop. A test holds the two lists equal.
- **AdsBot is not blocked**, checked against production the same day:
  AdsBot-Google, AdsBot-Google-Mobile, Googlebot and iOS Safari each get the
  same 200 on the course list and a course; `robots.txt` disallows nothing
  (and AdsBot ignores a `*` group anyway); no `X-Robots-Tag`, no robots
  meta, no bot challenge (Turnstile is on Kontakt's form only). For iOS:
  TLS 1.2 and 1.3, the chain verifies to ISRG Root X1, no AAAA record that
  could point an IPv6-first iPhone elsewhere.
- **The ads should still get their new URLs**, so they skip the hop:
  `/category/bildung/` → `/de/angebote/kurse`, each `/bildung/…` → its
  course (Open-Questions.md). Disapproved ads are re-checked when edited or
  appealed; a redirect alone waits for Google's next crawl.

### Titles and descriptions of the licence pages — 2026-12-17

Christoph's question: does it cost anything that 3d-software.ch's pages now
sit on a domain without *software* in its name? **The name costs nothing**;
what the result in Google says does, because *Visualisierungs-Akademie* reads
as a school. Checked on production: the 23 licence pages in the sitemap and
their Angebot pages. **Built the same day**: the demo out of the offers and
a title and description for search (*As built*, below). The texts are still
Oliver's (`Open-Questions.md` #87).

**The licence pages** (`/de/angebote/software/{slug}`):

- **Title**: `{licences_title} • Visualisierungs-Akademie`, and all 23 still
  have the default, *{Angebot} Lizenzen* (41 to 52 characters). The same
  string is the page's `h1`: there is no title for search alone, so a better
  one cannot be set today without changing the heading.
- **Description**: `licences_lead`, the visible *Einleitung*. 33 to 161
  characters; **13 of 23 are under 70**, five under 50 (ZBrush 33, Rhino.io
  35, Veras 44, Enscape 46, Lands Design 49). V-Ray's is cut mid-sentence at
  160 (*… Auf Anfrage als…*).
- **None says that this is where to buy.** *kaufen* stands on none of the 23
  pages, in no title and no description; no description names a price or
  Switzerland; only Rhinoceros says *Offizieller Schweizer Reseller*.
- **The suffix takes 27 of about 60 characters** Google shows. A longer title
  loses the brand at the end, which is the right end to lose.
- *CINEMA 4D* in capitals in title and `h1`, *Cinema 4D* in its own
  description. Cosmetic.

**How much the buying words are worth** (Semrush CH, searches a month):
*rhino kaufen* 30, *zbrush preis* 30, *cinema 4d kaufen* / *preis* / *lizenz*
20 each, *enscape preis* 20, *lumion preis* 20, *sketchup kaufen* 20. Against
*rhino* 1600, *rhinoceros* 880, *cinema 4d* 720, *rhino 3d* 720, *enscape*
480, *lumion* 390, *zbrush* 390, *keyshot* 320. So *kaufen* and a price in the
result are for the click and for the buyer, not for volume.

**The volume is the bare product name, and that lands on the Angebot page**,
not on the licence page: the shop ranked with its category pages
(`/public/Produkte/Rhinoceros/` alone about 44% of its Semrush traffic), and
those 301 to `/de/angebote/{slug}`. Its product pages sat at 20 to 70. So the
Angebot pages' result matters more than the licence pages':

- **Title**: `{Angebot} • Visualisierungs-Akademie`, the name alone (32 to 43
  characters). An Angebot has no SEO title, only `seo_description` and
  `seo_tags`.
- **Description**: 34 to 85 characters on 21 of the 23, and most describe the
  software (*Sculpting und Objektmodellierung in ZBrush*), not what VIAK
  offers for it. **Rhinoceros's is the model** (123): *Rhinoceros 9 kaufen
  und lernen: Lizenzen für Windows und macOS und Rhino-Kurse in Zürich, bei
  der Visualisierungs-Akademie.* Karamba3D has none and sends the site
  default; Corona's is a keyword list (*Chaos Corona Renderer, Corona
  Rendering*).

**Structured data on the licence pages** ([[StructuredData]]):

- **The free *Demoversion* was an `Offer` at `0.00`** on ten pages
  (Twinmotion, Enscape, Drakon, Lumion, Unreal Engine, Veras, formZ, Anima,
  MyArchitectAI, Karamba3D). Google shows the lowest offer as the price, so
  the result could read *CHF 0.00*. **Fixed 2026-12-17**: a variant that
  costs nothing is no offer, as *ab CHF …* already leaves it out
  ([[LicenceProduct::fromPrice]]); a product with only a demo is no
  `Product`. `SitemapTest` holds it.
- **`Product` has no `image`** on 22 of 23 (Rhinoceros has one) **and no
  `description`** on 22 (Bongo has one). Google's product snippet wants
  both; the page's hero picture and the licence block's text would do.

**What to do, in the order of what it brings:**

1. **A description per Angebot page** on Rhinoceros's model, 120 to 155
   characters: what it is for, licences and courses, Zürich. First the ones
   that hold the shop's rankings: Rhinoceros (done), Cinema 4D, ZBrush,
   Enscape, Twinmotion, Lumion, V-Ray, Corona, KeyShot; Karamba3D because it
   has none. The field exists (*Metatags + SEO* in the dashboard): Oliver's.
2. **A title for search on both pages**, apart from the heading. **Built
   2026-12-17** (Christoph's call, without waiting for #87's answer), below.
3. **`image` and `description` on the product.** To build; small. (The demo
   is out of the offers, above.)
4. Lengthen the five shortest licence leads and shorten V-Ray's under 155.

**As built, 2026-12-17, and deployed the same day.** Checked on production
after the pull, all 145 pages of the sitemap: every graph has its
`@context`, no offer at `0.00`, and the 23 licence pages carry the new title
and a price in the description, the `h1` unchanged. Three columns on `software`,
each under *Metatags + SEO* of its page's form:

- ***SEO - Titel* on the Angebot** (`seo_title`): the `<title>` alone. Empty,
  the Angebot's name, as before. No fallback: the name is what ranks.
- ***SEO - Titel* and *SEO - Beschreibung* on the licence page**
  (`licences_seo_title`, `licences_seo_description`). Neither touches the
  page: the `h1` stays *Titel*, the *Einleitung* stays the *Einleitung*, the
  breadcrumb keeps the heading.
- **Empty, the page writes them** ([[Seo::licencesTitle]],
  [[Seo::licencesDescription]]):
  - Title: the heading if VIAK wrote one (*Titel*), else ***{Angebot}
    kaufen: Lizenzen & Preise***. VIAK's own words come before generated
    ones; today no page has a *Titel*, so all 23 get the new one.
  - Description: **the *Einleitung*, then *Ab CHF {price} exkl. MWST.***
    The price is the tiles' *ab CHF …* ([[Software::licenceFrom]]: no demo,
    an Ausbildungslizenz only where there is nothing else), written as the
    page writes it (`1'195.00`). The lead is cut at a word so that the price
    still fits in the layout's 160 (V-Ray's lead alone is 161); a lead
    without a full stop gets one. Without a lead the heading stands in
    (*Rhinoceros Lizenzen. Ab CHF …*), where the site default went out
    before.
  - **No price, no promise**: an Angebot whose licences are all *Preis auf
    Anfrage*, or a demo alone, keeps *{Angebot} Lizenzen* and its lead.
- The SEO texts are not in the site search's index: nobody reads them on
  the page.

`AngebotLevelsTest` and `SoftwareFormTest` hold it. Still Oliver's: the
descriptions per Angebot (1), and whatever he wants to say better than the
fallback does.

**Found on the way: the JSON-LD went out without its `@context`.** Blade has
a `@context` directive and compiled the key of that name in the layout into
PHP source, so on production every page's graph began `{"<?php
$__contextArgs …":"https://schema.org","@graph":…` since the structured data
was built on 2026-12-15. Without `@context` a reader cannot tell the types
are schema.org's, so most likely none of it counted (not checked in Google's
own tools). **Fixed 2026-12-17** with `@@context`
(`layout/site.blade.php`); `LayoutTest` holds it. After the deploy, check a
course and a licence page in Google's Rich Results Test (`Deploy.md`).

**Google's Rich Results Test, 2026-12-17 after the deploy** (Christoph), no
error on either page:

| Page | Valid items |
|---|---|
| `/de/angebote/software/rhinoceros` | 5: *Product snippets*, *Merchant listings*, *Breadcrumbs*, *Local businesses*, *Organization* |
| `/de/angebote/kurse/rhino-einstiegskurs-basics-fur-praktikerinnen` | 4: *Course list item*, *Breadcrumbs*, *Local businesses*, *Organization* |

*Non-critical issues* (optional fields, not read out one by one) on the two
product items and on *Local businesses*. For the product they will be what
is noted above, `image` and `description`, and what a merchant listing likes
to have besides (shipping, returns); for the school, opening hours and the
like. Nothing to do before those are wanted in the result.

### Watching the rankings — 2026-12-17

**Semrush already tracks both domains** (Christoph's account, *Position
Tracking*; Google Switzerland, German, desktop; weekly since 2024-05-29,
**daily since 2026-10-17**), so the before is recorded:

| Project | Domain | Keywords |
|---|---|---|
| *3D Software* | 3d-software.ch | 54 |
| *VisAk - Software* | visualisierungs-akademie.ch | the same 54, and 13 more since 2026-12-17 |
| *VisAk - Kurse* | visualisierungs-akademie.ch | 42 |

**The baseline**, the shop on 2026-12-13, the day before the switch: *rhino*
1, *rhinoceros* 6, *twinmotion* 2, *zbrush* 3, *rendering software* 15,
*vray cloud* 20 (17 of the 54 in the top 100). All 54 with position, kind
of result (four of the top places are AI overviews) and ranking URL, as
Semrush exports *Rankings Overview* for that day (Christoph, 2026-12-19):
`history/semrush-2026-12-13/3d-software.ch.csv`. **On 2026-12-16 the new domain
has none of the four product names yet**: two days in, Google still shows the
shop's URLs. Already there: *sketchup* 10 and *adobe after effects* 7 (both
on their *Was ist …?* page), *after effects* 5, *visualisierung software* 13
(`/de/angebote/software`, from 39 on the shop).

**What the set missed:**

- **Half of what the shop ranked for was not in it**: *cinema 4d* (720),
  *rhino 3d* (720), *rhinoceros 3d* (720), *enscape* (480), *lumion* (390),
  *keyshot* (320), *vray* (210), *corona render* (140), and none of the buying
  words. **Added to *VisAk - Software* on 2026-12-17**, with *rhino kaufen*,
  *cinema 4d kaufen*, *zbrush preis*, *enscape preis* and *lumion preis*: 67
  keywords. Their curve starts that day; the shop's positions before the
  switch are only in Semrush's organic database, 2026-12-17: *cinema 4d* 5,
  *rhino 3d* 5, *rhinoceros 3d* 7, *enscape* 11, *lumion* 5 (a blog post),
  *vray* 15, *corona render* 9, *keyshot* 35.
- **17 of the 54 are misspelt**, *{name} visualierungen*, volume 0. They can
  go, or be corrected.
- Desktop only. Good enough to see a move; the phone is in Search Console.

**How we watch** (Christoph): *VisAk - Software* weekly until the end of
January 2027, then monthly, beside Search Console's *Leistung* (`Deploy.md`,
*Search Console, around the switch*). *3D Software* stays as it is: it shows
when the shop's URLs leave the results, the other when ours arrive. A few
weeks of movement is the 301s settling. **A product name that has not arrived
near the shop's position six weeks after the switch** (2027-01-25) is a
content question, not a domain one: `Open-Questions.md` #84, then #87.

### Search Console baseline — 2026-12-17

**The export before the switch, visualisierungs-akademie.ch** (Christoph,
*Leistung*, web search, *Letzte 3 Monate*): 2026-09-16 to 2026-12-15, so
the last two of the 91 days are after the switch, too few to move the sums.
The CSVs as Google wrote them are in
`history/search-console-2026-12-17/visualisierungs-akademie.ch/` (*Chart*
per day, *Queries*, *Pages*, countries, devices, search appearance).
**3d-software.ch has no Search Console baseline.** Its domain property,
`sc-domain:3d-software.ch`, was created for the switch; on 2026-12-17 it gave
Windsor no rows. On 2026-12-19, through Windsor, 2026-09-16 to 2026-12-15
(web; per day, per page, per query) are all empty, and the last 14 days hold
only 2026-12-16 (1 click, 155 impressions) and 2026-12-17 (2, 318): the
property has data from when it was set up, not before. **The before for
3d-software.ch is Semrush's** (*Watching the rankings*, the shop on
2026-12-13, `history/semrush-2026-12-13/`).

**Before the address change, 2026-12-19**: `port:check-shop-urls` on
production against `https://visualisierungs-akademie.ch`: 204 paths, 55
pages, none on a fallback, every old URL on a page in one hop; the old home
page and `/public/Produkte/Rhinoceros/` answer 301 to the new domain. The
sitemap of visualisierungs-akademie.ch was submitted by Oliver.

| | |
|---|---|
| Clicks / impressions | 304 / 16,310: 3.3 clicks and 180 impressions a day |
| By month | clicks a day 3.5, 3.4, 3.4, 2.9 (Sept.–Dec.); impressions a day 150, 174, 192, 195 |
| Devices | desktop 215 clicks, mobile 88, tablet 1 |
| Countries | Switzerland 271 clicks (89 %), Germany 15 |
| Pages | 74; the home page 122 clicks, `/de/kurse` 22 (3,769 impressions, position 39); 41 are legacy course URLs `/de/kurs/{slug}/{uuid}` |
| Queries | 919, but only 35 clicks belong to a query Google names; the rest it keeps back. *visualisierungs akademie* 7 of 7, people's names (*remo kast*, *seraina wirz*), *twinmotion kurse* |
| Search appearance | *Review snippet* 2,711 impressions, 38 clicks |

The most-shown queries without a click are about visualisation as a service,
not courses: *visualisierung* (471, position 30), *architekturvisualisierung
zürich* (223, 22), *visualisierung(en) zürich*, *3d visualisierungen
schweiz*. Then courses on page 3–4: *innenarchitektur kurs* (145, 37),
*kurs innenarchitektur*, *raumgestaltung kurs*, *rendering kurse*.

**What the 74 pages answer on production, 2026-12-17** (curl, following
redirects): 24 at once, 45 after one 301, `www.` after two (the host, then
`/de`). **Four answered 404**, all legacy course URLs of courses production
holds unpublished:

| Course | Impressions | Position |
|---|---|---|
| *Facebook & Instagram Ads* | 931 | 15.6 |
| *Storytelling mit KI* | 206 | 24.5 |
| *Rhino Vertiefungskurs* | 11 | 24.6 |
| *Präsentation VisualARQ und Lands Design* | 4 | 13 |

`redirectLegacy()` looked only among published courses. **Since 2026-12-17
a course we hold but do not publish 301s to the course list**, as an
unlisted expert 301s to Über uns; a uuid we never had and a deleted course
still 404 ([[CourseController]], `RoutingTest`). Deployed the same day: the
four 301, all 74 pages end in 200, so do the sitemap's 145 URLs. *Facebook & Instagram Ads* and *Storytelling mit KI*
are not offered at the moment (Christoph, 2026-12-19, `Open-Questions.md`
#88), so they stay unpublished and the course list keeps their visitors.
Once one is published again, its old URL leads to the course by itself.

**How to compare**: the same report, the same filters, for the weeks after
the switch, against the daily rate above rather than the sums. The legacy
course URLs give way to `/de/angebote/kurse/{slug}` in *Pages*; their sum is
what to hold against these 41.
