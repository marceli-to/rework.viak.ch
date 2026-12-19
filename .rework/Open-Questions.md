# Open questions

Everything still waiting on an answer, in one place, with who owes it and what it
holds up. Answered questions are **not** kept here — they move into the chunk doc
they belong to, and `Todo.md` keeps the struck-through record of how each was
settled.

**Nothing on this list blocks anything that is being built.** Chunk 03 is built
and none of these held it up. Updated 2026-09-24, with the 2026-09-23 mockup
review (22–24 are from it), and 2026-09-29 with the licence catalogue (33–39), all answered 2026-10-08
(47–49 are what those answers left), and 2026-10-26 with the client meeting
(50–65). **That last batch is the exception**: 50, 51 and 53 shape chunk 14
(`14-angebote.md`) and are best answered before it is built.

**The live site is not fixed** (Marcel, 2026-09-29). What the rework finds in
legacy, including the `/expert/finish` account-takeover path found 2026-09-18
(`Todo.md`), is recorded as something the rework must not repeat, and goes away
at cutover. None of it is a question here.

`06-bookings.md` was scoped on 2026-09-17, after the legacy facade map showed
five facades with nowhere to land. It raised four client questions and **all four
were answered the same day**, so none of them appear below; they are in the chunk
doc with the reasoning. Nothing in chunk 06 waits on the client.

| # | Question | Owner | Blocks |
|---|---|---|---|
| ~~1~~ | ~~Is the Bildung licence tier real?~~ — **answered 2026-10-08 with 36: no tier.** EDU licences are hidden variants VIAK enters by hand. See `05-licences.md` | — | — |
| ~~2~~ | ~~Licence dispatch before or after payment?~~ **Answered 2026-11-25 (VIAK, via Marcel): both, VIAK decides per order.** Nothing is held back; *Offene Bestellungen* shows each order's payment badge; checkout, confirmation, order mail and `llms.txt` no longer promise a time (*nach Zahlungseingang* gone). See `13-checkout.md` | — | — |
| ~~3~~ | ~~Discount codes and student pricing on licences?~~ **Answered 2026-11-25 (VIAK): a code's amount comes off the price before VAT; no student prices.** A fixed amount in a mixed basket goes to the software first by the draw-down already decided (`06-bookings.md`, *One code discounts the order*): the licence invoice is raised at checkout, a course's only at confirmation. VIAK's net is the same either way (the customer saves the 8.1% VAT on top); a code's scope (*Kurse*, *Software*, both) is VIAK's lever | — | — |
| ~~4~~ | ~~Which of the six Vorhaben are real? — **narrowed 2026-09-23**: the template is settled on Räume (title, text, offer list); the other five were not discussed. **Built 2026-10-07** as a dashboard module, so the count no longer costs work: VIAK creates the ones that are real, with its own copy~~ **Answered 2026-11-20 (Oliver): the six stay, remapped onto the five categories plus Teams & Unternehmen**; he renames them and rewrites their texts in the dashboard (on the Projektstand under *Inhalte*) | — | — |
| ~~5~~ | ~~What does "image handling (frontend output)" mean?~~ — **answered 2026-09-18**, see 15 | — | — |
| ~~6~~ | ~~Will EN ever be implemented?~~ **Answered 2026-11-25 (client meeting): not in the foreseeable future; leave the code and URL structure intact.** Nothing to simplify away | — | — |
| ~~7~~ | ~~Do the historical invoice due dates matter?~~ **Settled 2026-11-17 (Marcel): ignore it.** No reconstruction; the 541 paid invoices come across with the `due_at` they hold | — | — |
| ~~8~~ | ~~Event 213 — what was it meant to be?~~ **Settled 2026-11-17 (Marcel): ignore it.** The port skips it, as it skips all 14 two-digit-year events; never booked, never on the site | — | — |
| ~~9~~ | ~~The other 13 two-digit-year events: drop or restore?~~ **Decided 2026-11-25: dropped**, all 14 with 213. `PortCourses::DROPPED_TWO_DIGIT_YEAR` lists them by id; a new one in a fresher dump is still a finding | — | — |
| ~~10~~ | ~~`due_at` in the port: the 541 lost, and the open/overdue~~ **Decided 2026-11-25: reconstructed** for the open/overdue ones with legacy's own rules, which match *Zahlbar bis* on every PDF; the 541 paid stay as they are (#7). `PortInvoices::reconstructedDueDates()` | — | — |
| ~~11~~ | ~~What PHP does production run?~~ **Decided 2026-11-25: 8.3 for the moment** (Marcel, after staging failed on an 8.4 pin: the host's Plesk has 7.3 to 8.3). 8.5 is the aim once the host has it, nobody asked for it yet; the Composer pin stays at 8.3 (`00-foundation.md`, `Deploy.md`) | — | — |
| ~~12~~ | ~~What is actually in `courses.reviews`?~~ — **answered 2026-09-21: an Elfsight widget embed**, on all 32 non-empty rows, 23 distinct widget ids. Not testimonial data at all. Replaced by 18 | — | — |
| ~~13~~ | ~~Is the Mailchimp newsletter sync still in scope?~~ **Answered 2026-10-30: yes, as before.** Built the same day; see `08-accounts.md`, *The newsletter sync* | — | — |
| ~~14~~ | ~~Should an admin cancelling for a student charge the penalty?~~ — **answered 2026-09-24: the admin decides, per cancellation.** See `07-dashboard.md` | — | — |
| ~~15~~ | ~~Medialibrary, or `marceli-to/image-cache`?~~ — **answered 2026-09-18: neither.** Port the media subsystem from `forrerzimmermann.ch` — Glide, one `media` table, crop JSON, `<picture>` with AVIF/WebP. Answers 5 too. See `08-accounts.md` | — | — |
| ~~16~~ | ~~Is a user with financial history ever deleted, or only deactivated?~~ — **answered 2026-09-24: deactivated.** See `07-dashboard.md` | — | — |
| ~~17~~ | ~~Are the historical PDFs carried across?~~ — **settled 2026-09-18: yes, and they are.** `port:documents` carries all 1,005 distinct files, repairing the 271 broken paths on the way. The legacy tree is not repaired (2026-09-29) | — | — |
| ~~18~~ | ~~Do the Elfsight review widgets come across, get replaced, or go?~~ **Answered**: replaced by `Testimonial` (2026-09-23); the course page shows the published testimonials **about** the course, automatically, in their own *Kundenmeinungen* collapsible (Marcel, 2026-10-06) | Marcel | Built |
| 19 | The 67 past courses listed as *Gebuchte Kurse* on the live site | Marcel | **Nothing here** — the rework splits on the date. A live-site tidy-up, or nothing |
| ~~20~~ | ~~Which chunk installs dompdf?~~ — **answered 2026-09-22 by building it**: `dompdf/dompdf` and `sprain/swiss-qr-bill`, both checked against Laravel 13 / PHP 8.4. All three documents exist. See `03-invoices.md` | — | — |
| ~~22~~ | ~~Deleting an event with active bookings tells nobody?~~ — **withdrawn 2026-09-24: the premise was wrong.** Legacy's dashboard refuses the delete while active bookings exist; only the server-side check is missing, in both. Now a rule in `10-mail.md`, *Oddities* | — | — |
| ~~23~~ | ~~A late booker gets every earlier course message, one mail each — keep, digest, or drop?~~ — **answered 2026-09-24 by Marcel: keep it as legacy does.** See `10-mail.md`, *Oddities* | — | — |
| 24 | ~~Where do the new Kontakt and Firmenschulung forms send, and what do they keep?~~ **Answered 2026-10-06**: to `config('mail.admin')` with the sender as Reply-To, no copy to the sender, nothing stored; Cloudflare Turnstile, a honeypot and 5 an hour per IP ([[ContactController]]). Firmenschulung follows the same answer | Marcel | Built for Kontakt |
| ~~26~~ | ~~Admin-created students: a set-password invite?~~ — **answered 2026-09-24: yes.** See `07-dashboard.md` | — | — |
| ~~27~~ | ~~What belongs on the dashboard's landing page?~~ — **answered 2026-09-24: nothing yet; it stays empty.** | — | — |
| 28 | ~~**Card payment for an invoice**: legacy's `/de/zahlung/rechnung/{uuid}` (Stripe). Still wanted?~~ **Answered and built 2026-10-20** (Marcel): yes, as legacy, courses paid after confirmation; licence invoices on the same page (`13-checkout.md`) | Marcel | Built. Production needs `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `RMA_API_PAYMENT` and the webhook set up in VIAK's Stripe account |
| 25 | ~~Firmenschulung's URL, and does it launch before cutover?~~ **Answered 2026-10-06**: `/de/firmenschulung`, `/de/individualschulungen` 301s to it; built | Marcel | Built |
| ~~29~~ | ~~Who manages the GTM container and the ad accounts?~~ **Answered 2026-11-25: VIAK**, container, ad accounts and UTM templates | — | — |
| ~~30~~ | ~~Which ad networks?~~ **Answered 2026-11-25: VIAK decides** and adds the tags in its own container; nothing in code | — | — |
| ~~31~~ | ~~The answer options for *Wie wurdest du auf uns aufmerksam?*~~ **Answered 2026-11-25: VIAK supplies the list**; swap it into `config/tracking.php` when it arrives (on the Projektstand under *Inhalte*). **Arrived 2026-11-30, built**: Instagram and Facebook apart, *KI-Suche*, *Empfehlung von KollegIn*, the *Andere* field visible from the start | — | — |
| ~~32~~ | ~~That question as a popup (as asked) or a field on the summary step (recommended)?~~ **Answered 2026-11-25: neither, the confirmation page after the purchase.** Built the same day, stored on the customer. See `11-tracking.md` step 4 | — | — |
| ~~33~~ | ~~Prices and article numbers~~ — **answered 2026-10-08: delivered, net** (*Preis ex. MWST*), all 107 unique. The import is unblocked | — | — |
| ~~34~~ | ~~A 3-year licence: fixed price, or 3× annual?~~ — **answered 2026-10-08: neither.** "3-Jahreslizenz auf Anfrage erhältlich" is a note on the product; one select | — | — |
| ~~35~~ | ~~What does "buying" a demo mean?~~ — **answered 2026-10-08: a free order.** No payment, no invoice is the proposal, see `05-licences.md`, *A free order* | — | — |
| ~~36~~ | ~~Can a customer order a hidden product on the site?~~ — **answered 2026-10-08: no.** VIAK enters the order taken by mail or phone, and wants the blank line (free title and price) back | — | — |
| ~~37~~ | ~~Updates and upgrades: edition or own product?~~ — **answered 2026-10-08: variants in the dropdown, consistently** | — | — |
| ~~50~~ | ~~Courses with no software: a tile linking to the course page, or an Angebot of their own?~~ **Answered 2026-10-29: a tile to the course page**; a series may get an Angebot without licences. See `14-angebote.md` | — | — |
| ~~51~~ | ~~Does the course page stay, and one row per date or the next date?~~ **Answered 2026-10-29: it stays, and booking happens only there**; the row links to it, one row per course with its next date. See `14-angebote.md` | — | — |
| ~~52~~ | ~~*Kurs ab CHF*: **Marcel chose 2026-10-29** the bookable date, falling back to the course fee as *Daten auf Anfrage*. The client to confirm~~ **Confirmed 2026-11-17 (Oliver): yes, ok.** Stays as built | — | — |
| ~~53~~ | ~~The nav, and does `/de/kurse` stay?~~ **Answered 2026-10-29 (Marcel): *Angebote · Über uns · Kontakt***, Kurse and Software under it at `/de/angebote/kurse` and `/de/angebote/software`, 301s from legacy's. See `14-angebote.md`, *The nav, the URLs* | — | — |
| 54 | Who writes *Mehr über …*, the licence features and the one-line leads? **Settled 2026-10-30: Oliver (VIAK) supplies the Angebot pages' text and images**; asked by mail when, and whether the licence pages take 3d-software.ch's texts or stay lean | Client | Content only; the pages draw without them. Raised 2026-10-26 |
| ~~55~~ | ~~*Beliebte Angebote*: **built 2026-10-29 as** an Angebot flagged *Beliebt* or holding a flagged course, then a flagged course no Angebot holds. The client to confirm~~ **Confirmed 2026-11-17 (Oliver): yes, ok.** Stays as built | — | — |
| ~~56~~ | ~~Search: the catalogue only, or experts and pages too?~~ **Answered 2026-11-17 (Oliver): as much as possible.** Built the same day: experts, the fixed pages and every Angebot text are found; a hit shows its dates and prices. See `15-search.md`, *As much as possible* | — | — |
| ~~57~~ | ~~Search results: with prices and dates, or titles and leads?~~ **Answered 2026-11-17 (Oliver): as much as possible.** Built the same day: experts, the fixed pages and every Angebot text are found; a hit shows its dates and prices. See `15-search.md`, *As much as possible* | — | — |
| ~~58~~ | ~~*Invoice only* for licences: chosen by the customer at checkout, by VIAK per customer, or site-wide?~~ **Answered 2026-10-26: the customer, at checkout.** Built, see `13-checkout.md` | — | — |
| ~~59~~ | ~~A licence invoice's due date?~~ **Answered 2026-11-25: 10 days**, as built | — | — |
| ~~60~~ | ~~Firmenkurse: do participants exist in the app?~~ **Answered 2026-10-26: no, a number.** See `16-firmenkurse.md` | — | — |
| ~~61~~ | ~~Firmenkurse: priced per day, per participant or flat?~~ **Answered 2026-10-26: free lines per invoice** | — | — |
| ~~62~~ | ~~Firmenkurse: one invoice, or partial invoices?~~ **Answered 2026-10-26: one** | — | — |
| ~~63~~ | ~~Should a Firmenschulung enquiry be stored and become a Firmenkurs?~~ **Answered 2026-10-26: no, it stays a mail** | — | — |
| 64 | The MCP server: which questions should it answer, and may anything be changed through it? **Still open after the meeting of 2026-11-25**: to be defined with VIAK; asked on *Projektstand* for everyday examples from the office. **2026-12-03: VIAK says the answer comes from Günes** | Client | `17-mcp.md`, every tool. Raised 2026-10-26 |
| 65 | The MCP server: which AI client connects, and who at VIAK uses it? **Half answered 2026-11-25 (meeting)**: claude.ai, set up company wide by Christoph as an organisation connector, as Project Room's. Who may sign in is open; **proposed: admins only**, no 2FA (Marcel). **Built that way 2026-11-26** (OAuth, admins only); VIAK to confirm the circle | Client | `17-mcp.md`, OAuth; production data leaves the app through it. Raised 2026-10-26 |
| ~~66~~ | ~~Visual Facilitator, LEGO Serious Play and Urban Sketching fit none of the 5 new categories: a 6th, or which of the 5?~~ **Answered 2026-11-03: neither. The 8 courses do not continue**; VIAK sets them unpublished itself, and *Weitere* empties and goes. See `14-angebote.md`, *The categories* | — | — |
| ~~67~~ | ~~The Rhino plugins (Bongo, VisualARQ, Karamba3D, Lands Design, MatrixGold, Drakon): Angebote of their own, as the mockup has them, or licences under Rhinoceros, as imported?~~ **Answered 2026-11-03 (client): under Rhinoceros, marked *Plugin*.** The Angebot lists them under *Plugins*, the Software list tags the tile. Built the same day; see `14-angebote.md`, *Plugins* | — | — |
| ~~68~~ | ~~Which licence products besides the six under Rhinoceros are plugins? Maxwell V5 and the RealFlow Plugin run in other programs (they have host software); Chaos Phoenix, Vantage and Scans sit under V-Ray. VIAK can tick *Plugin* in the product form itself~~ **Answered 2026-11-12 (Oliver), with the software list: every plugin is tagged in its Produktart column** (V-Ray, Corona, Enscape, Veras and their add-ons, Lumion View, the RealFlow Plugin, Rhino.io, the Rhino plugins). Built with #72. See `14-angebote.md`, *The answers of 2026-11-12* | — | — |
| ~~69~~ | ~~Should a licence product get an image of its own (a plugin's logo)? Today it shows its Angebot's, so the six Rhino plugins show Rhino's. If yes: an image field on the product, falling back to the Angebot's~~ **Settled by #72 (2026-11-12): a plugin is an Angebot of its own and shows its own image** | — | — |
| ~~70~~ | ~~The Rhino website texts: public EDU, own pages for *Rhino Lizenzen* / *Was ist Rhino?*, new optional Angebot fields, *Gruppengrösse*~~ **Answered 2026-11-06 (Oliver): EDU public; a licence page per Angebot with Systemvoraussetzungen; *Was ist …?* its own page, linked from the Angebot; the new fields wanted; Gruppengrösse a fourth fact.** What that leaves is #71–73. See `14-angebote.md`, *The website texts* | — | — |
| ~~71~~ | ~~The licence page per Angebot (`Software/X` in the docs): each licence its own block (text, price, CTA), Systemvoraussetzungen at the foot. It replaces the page per product with the variant dropdown (V-Ray: 13 rows on one page). Confirm? Who writes the per-licence texts (all placeholders)? Systemvoraussetzungen per Angebot or per licence?~~ **Answered 2026-11-12 (Oliver): yes.** Each licence a block: title, an optional note under it, price, button. Systemvoraussetzungen one block per Angebot, not per licence. See `14-angebote.md`, *The answers of 2026-11-12* | — | — |
| ~~72~~ | ~~The docs give Bongo, Drakon, Karamba3D and VisualARQ Angebote of their own, against #67 (plugins under Rhinoceros). Which model? Own Angebote would also settle #69~~ **Answered 2026-11-12 (Oliver): every plugin its own Angebot**, tied to one or more host programs where it needs them (the Rhino plugins to Rhino; V-Ray and Corona to several). Replaces #67's build. See `14-angebote.md`, *The answers of 2026-11-12* | — | — |
| ~~73~~ | ~~Angebote without software: Architekturvisualisierung, Architekturfotografie, KI-Video (today their courses hang off Photoshop / AE / Premiere); Maxon One its own Angebot (today a product under Cinema 4D). Does Photoshop go? Maxwell, DaVinci Resolve, 3ds Max, Substance 3D, ChatGPT, Perplexity, Midjourney have no doc. Also: rename *Enscape für Archicad* to *Enscape & Veras mit Archicad*? *Geheimnisse der Architekturfotografie II* new?~~ **Answered 2026-11-12 (Oliver): topic Angebote yes, marked *Kurs*; Maxon One its own Angebot; Photoshop stays** (and gets a Photoshop-KI doc); Maxwell goes; DaVinci goes with its course; 3ds Max, Substance 3D, ChatGPT, Perplexity, Midjourney never were Angebote (legacy program tags on offline courses); Architekturfotografie under *Gestaltung & Bearbeitung*; *Geheimnisse der Architekturfotografie II* ignored for now. See `14-angebote.md`, *The answers of 2026-11-12* | — | — |
| ~~74~~ | ~~The old shop's redirects (2026-11-12): **24 article numbers** in 3d-software.ch are not in our product list. New products, or gone?~~ **Answered 2026-11-17 (Oliver), in `3d-software_alle_URLs_neu.xlsx`: none become products** ("Ich möchte nicht mehr so viele Produkte führen"). Most go to their Angebot; Anima's 3-year floating (ALL-1011) to Chaos Anima, which already reads *3-Jahreslizenz auf Anfrage erhältlich*; LUM-10260 to LUM-1005 (settles #48); the old `/public/Test/SW10228` to HDR-1101; Mesh2Surface and Penguin to the software list. Rhino 9 and its upgrade *Erfasst*, MatrixGold RHN-2043 confirmed. Those that go to their Angebot no longer look up their article number. See `05-licences.md`, *This replaces 3d-software.ch* | — | — |
| ~~75~~ | ~~**EDU hidden again?** The software list of 2026-11-12 marks Rhino 9 EDU, Rhino 9 EDU Upgrade and VisualARQ Educational *N* (not on the site), against #70 (EDU public, 2026-11-06).~~ **Answered 2026-11-17 (Oliver): public.** Migration `2026_11_17_000001_edu_licences_public` and `licences.json` list the three again | — | — |
| ~~76~~ | ~~**Enscape: one course or two?** Under *Kleinigkeiten* the course is to be named as the updated doc has it (*Enscape & Veras: Vom Modell zu hochwertigen Visuals in Echtzeit*); under *Angebote* the new *Enscape & Veras mit Archicad* replaces *Enscape für Archicad* and is hidden for now. Is the renamed course the hidden new one, with *Enscape für Archicad* online as it is until then?~~ **Answered 2026-11-20 (Oliver): one course.** *Enscape & Veras* replaces *Enscape für Archicad*; the renamed course is the hidden new one, *Enscape für Archicad* stays online until then. As built | — | — |
| ~~77~~ | ~~**Lumion is half plugin**: Lumion View is tagged *Plugin*, Lumion Pro *Software*. With plugins as Angebote of their own (#72), does Lumion View become its own Angebot, tied to its host programs? Same for **Chaos Vantage** the other way round: the list says *Software*, but it sits under V-Ray, now a plugin, so it reads *Plugin*. Its own Angebot?~~ **Answered 2026-11-20 (Oliver): neither becomes an Angebot.** Chaos Vantage stays under V-Ray, Lumion View under Lumion. As built | — | — |
| ~~78~~ | ~~**RealFlow Plugin's host** (Cinema 4D, 3ds Max, Maya): one licence with a host chosen in the basket, as today, or three licences?~~ **Answered 2026-11-20 (Oliver): one licence**, the host software chosen in the basket. As built | — | — |
| ~~79~~ | ~~**Who writes the per-licence notes** of #71? The list's *Bemerkung* column gives some (*3-Jahreslizenz verfügbar*, *Aktivierung auf max. 2 Computern*, *Inkl. 5 Simnodes*); every other licence has none until VIAK adds one in the dashboard~~ **Answered 2026-11-17: Oliver writes them**, in the dashboard (the licence form's *Hinweis*). Nothing to build: the note is optional and shows under the block's title once filled | — | — |
| ~~80~~ | ~~**The new courses' fees and the rest of their settings**: *KI-Workflows mit ComfyUI*, *SketchUp & D5 Render*, *KI-Workflows mit Figma Weave*, *Rendering-Finish mit Photoshop & KI*, *Enscape & Veras* are in the dashboard, unpublished, with the docs' texts and **fee 0** (the docs give none). Fee, Kursleitung, level, language, images and dates are VIAK's to set before publishing~~ **Answered 2026-11-17 (Oliver): understood.** VIAK sets fee and the rest in the dashboard before publishing each course; nothing to build | — | — |
| ~~81~~ | ~~EDU after #75~~ **Answered 2026-11-25 (VIAK): Rhino 9 EDU and EDU Upgrade public, the rest hidden.** Migration `2026_11_25_000004_hide_visualarq_educational` and `licences.json` take VisualARQ 3 Educational (RHN-2008) off the site | — | — |
| ~~82~~ | ~~Kundenmeinungen from Google?~~ **Answered 2026-11-25: VIAK enters them by hand** in the dashboard. No import, no Google connection. **Changed 2026-11-30: VIAK sent an Excel of the Google reviews** and asked for them on their Angebote: imported once (`catalogue:testimonials`, `04-content.md` *Google reviews*); still no live connection | — | — |
| 84 | **The Angebot pages that inherit 3d-software.ch's rankings are a fraction of its text** (2026-12-15, `18-seo.md` *SEO and GEO*). The shop is where the organic traffic is: about five times visualisierungs-akademie.ch's (Semrush CH, 2026-12-11), from *Rhinoceros* (pos. 6 for «rhino», «rhinoceros»), *ZBrush* (3), *Cinema 4D* (6) and *Enscape* (11). Their 301s land on `/de/angebote/{rhinoceros,zbrush,cinema-4d,enscape}`, measured at roughly 650, 170, 170 and 200 words of content against the shop's 4600, 950, 2900 and 2000 (product lists included). The shop's sections (*Einleitung*, *Die wichtigsten Funktionen*, *Plugins*, *Systemvoraussetzungen*, *Lizenzierung*) belong on the Angebot or its *Was ist …?* page before the cutover, or the rankings go with them | Oliver | Ranking after cutover |
| 85 | **Titles and descriptions of the fixed pages** (2026-12-15). The homepage's title is *Home • Visualisierungs-Akademie*; Kurse, Alle Angebote, Software, Firmenschulung, Über uns and Kontakt all send the site default, *Seminare, Workshops und Individualschulungen*, which no longer says what VIAK sells. Both are legacy's, carried across 1:1. Oliver writes a title for the homepage and a description (≤ 155 characters) for each; they live in the views, so we put them in | Oliver | Nothing |
| 86 | **The ads on old WordPress URLs need their new final URL** (2026-12-16, `18-seo.md` *Old WordPress URLs*). Ten enabled ads in *Visualisierungs-Akademie Schweiz* point at the WordPress site of before legacy; they 301 now, but an ad whose final URL redirects gets re-checked only when Google crawls again, and every click takes a hop. Set: `/category/bildung/` → `/de/angebote/kurse`; `/bildung/aftereffects/` → `…/kurse/after-effects-ae-einstiegskurs`; `/bildung/blender-einfuehrungskurs/` → `…/kurse/blender-einfuhrungskurs`; `/bildung/blender-animation/` → `…/kurse/blender-animationskurs`; `/bildung/blender-vertiefung/` → `/de/angebote/blender`; `/bildung/sketchup/` → `…/kurse/sketchup-kurs-einstieg-in-3d`; `/bildung/rhino-win-einsteiger/` → `…/kurse/rhino-einstiegskurs-basics-fur-praktikerinnen`; `/bildung/architekturvisualisierung/` → `…/kurse/geheimnisse-der-architekturvisualisierung`; `/bildung/vr_architektur/` → `/de/angebote/architekturvisualisierung`; `/bildung/vray-for-sketchup/` → `/de/angebote/v-ray`; in *3D Software*, paused: `/bildung/rhino-grasshopper-einsteiger` → `…/kurse/rhino-grasshopper-einstiegskurs`. Then ask for a review of the disapproved ones | Whoever runs the ads | Ads served |
| 87 | **Titles and descriptions of the Angebot and licence pages** (2026-12-17, `18-seo.md` *Titles and descriptions of the licence pages*). The shop's rankings land on the Angebot pages, whose title is the name alone and whose description is 34 to 85 characters on 21 of 23 (Karamba3D: none; Corona: a keyword list). Rhinoceros's is the model: *Rhinoceros 9 kaufen und lernen: Lizenzen für Windows und macOS und Rhino-Kurse in Zürich, bei der Visualisierungs-Akademie.* **Oliver writes one like it per Angebot** (120 to 155 characters, *Metatags + SEO* in the dashboard), first Cinema 4D, ZBrush, Enscape, Twinmotion, Lumion, V-Ray, Corona, KeyShot, Karamba3D. The licence pages all said *{Angebot} Lizenzen*, never *kaufen*, a price or Switzerland, and 13 of 23 descriptions are under 70 characters: **built 2026-12-17** (Christoph's call), an *SEO - Titel* and *SEO - Beschreibung* apart from heading and Einleitung, and an *SEO - Titel* on the Angebot; empty, the licence page says *{Angebot} kaufen: Lizenzen & Preise* and adds *Ab CHF … exkl. MWST* to its Einleitung. Oliver overwrites what he can say better. (The free demo, which could show as *CHF 0.00*, is out of the structured data's offers since 2026-12-17) | Oliver (texts) | How the result reads in Google; the click, not the position |
| 88 | **Are *Facebook & Instagram Ads* and *Storytelling mit KI* still offered?** (2026-12-17, `18-seo.md` *Search Console baseline*). Both are held unpublished on production, yet Google showed their legacy URLs in the three months before the switch: 931 and 206 impressions, positions 16 and 24. They answered 404 after the switch and now 301 to the course list, which keeps the visitor but not the ranking for the course's own words. If they are still offered, publishing them gives the old URL its course back with nothing else to do | VIAK | Whether those two rankings survive the switch |
| ~~89~~ | ~~Is Rhino's delivery through eLIS to be automated?~~ **Answered 2026-12-17 (Günes): yes, inside Software Ops; shadow first with every delivery by a button, then automatic on payment up to 10 licences, the button for more, Lab, EDU and unpaid (`20-elis.md`, *The design*)**. Was: (2026-12-17, `20-elis.md`). McNeel's warehouse has an API that hands a licence from VIAK's stock to a customer; today a person does it in the eLIS app, 86 deliveries with 191 licences in the six weeks to 2026-12-17. On payment, or on a person's go per order as #2 was answered? And above which quantity does a person look first (one delivery was 27 licences)? | VIAK | Whether the eLIS path of Software Ops is built at all |
| ~~90~~ | ~~Who writes to the Rhino customer?~~ **Answered 2026-12-17 (Günes): eLIS sends the licence, VIAK a short mail without the key**. Was: (2026-12-17, `20-elis.md`). eLIS mails the licence itself, in the customer's language, and can carry our invoice as an attachment; or it stays silent and our mail carries the key, which the site then handles for the first time. Somebody at VIAK forwards one of eLIS's mails as a customer gets it | VIAK | The shape of that build |
| 91 | **Which of our Rhino articles is which eLIS product?** (2026-12-17, `20-elis.md`, *Our articles and theirs*). Read off the names for eight articles; the two *Lab license 30 seats* rows are a guess (`R90-LAB` and `R90U-LAB`, or `R90x30`?) | VIAK | Anything that delivers by the table |
| 92 | **The rest of the security hardening** (2026-12-18, Christoph: only the urgent part now). A spot check of the code and the live site that day found the locked PHP packages 17 framework releases behind their fixes (`composer audit`: 130 advisories in 20 production packages) and `POST /api/events/{event}/messages` storing its body unsanitised; both are fixed, merged (`323ddcf9`) and **on production the same day** (`Deploy.md`, *The pull with the package update*). **Built the same evening on branch `hardening`, merged 2026-12-19 (`ccf7be87`), not deployed** (`21-security.md`, *What stage 2 builds*): `RichText` filters attributes on the way out, the security headers with a CSP as report-only, the limits on registration and the basket's two endpoints, one password rule of ten characters with a breach check, `security.txt` (its contact address to confirm). **The server was checked read-only that evening** (`21-security.md`, *The server*), and it found what is most urgent now: **a dump of the old shop's database was public at `update.3d-software.ch`** (moved out of the web folder 2026-12-19; whether its customers of January 2024 are to be told is open), six old copies of the shop are still served from production's system user, and backups, the crontab and the old academy app could not be seen from the shell. **Plesk read on 2026-12-19** (`21-security.md`, *Plesk*): **no backup of files or databases exists** (the schedule is switched off), **the database port is open to the internet** with most users allowed from any host (not production's), and removing a domain in Plesk deletes its databases, so the old copies are to be deactivated, never removed. Still open after that: **2FA for admins, decided to be built** (authenticator app, enforced by a switch once the admins have set it up; replaces the *no 2FA* of 2026-11-25 in `17-mcp.md`); **backups and one test restore**; a pass over every route's authorisation; DMARC is `p=none` on both domains; the list *To decide* in `21-security.md`. **Staging is in maintenance mode since 2026-12-18** (Christoph, the same evening, after first leaving it open; `Deploy.md`, *Staging*): its subdomain and crontab line in Plesk are still to be switched off, and the claude.ai connector that was signed in to its `/mcp` moves to production | Christoph, Marcel | Nothing; each part is a deploy of its own |
| 93 | **How do the packages stay current from here on?** (Christoph, 2026-12-18.) Nothing checks them today: the lock file of 2026-11-26 was 130 advisories behind three weeks later. To discuss: Dependabot on the GitHub repository (a pull request per security update; the repository is Marcel's), a weekly workflow running `composer audit` and `npm audit` that fails loudly, a scheduled `composer audit --locked` on the server that mails the office, or a fixed monthly update with a full test run. And for each: who merges, who runs the tests, who deploys | Christoph, Marcel | Nothing |
| 94 | **Through which address does Oliver work in the old shop's backend, does it still work, and until when does he need it?** (2026-12-19, `Deploy.md` *Tidying the old domains*, 3.) `3d-software.ch` serves the new site since the cutover, so the shop's backend is not on that domain any more; the old copies `before.`, `update.`, `latest.` and `live.3d-software.ch` are to be deactivated. If his way in hangs on one of them, it needs a way of its own first. Whether the old shop's customers are to be told about the dump that was public is #92 | Oliver | Which old domains can be deactivated, and when anything of the shop can be removed |
| ~~83~~ | ~~Rental licences due for renewal?~~ **Answered 2026-11-25: build the list**, "maybe even with the reminder process". **Built the same day** with a reminder button per line, no automatic mail (Marcel): `05-licences.md`, *Rentals due for renewal* | — | — |
| ~~38~~ | ~~"Nur zusammen mit Neulizenz": enforced or a note?~~ — **answered 2026-10-08: a note** | — | — |
| ~~39~~ | ~~Minimum and maximum quantities beyond the Teams licences' 3?~~ — **answered 2026-10-08: none** | — | — |
| ~~40~~ | ~~The homepage's Firmenschulung teaser: the price, and which clients *Zuletzt geschult* may name~~ **Price answered by Oliver (Roxy, 2026-11-12, built 2026-11-17); the client line dropped for good (Marcel, 2026-11-17)**: the mockup's placeholder, never asked for | — | — |
| 47 | "Update Maxwell V5, node-locked / floating" (MXS-1501/1502): an update of the plugin or of Studio? | Client | Where two variants sit in the import. Raised 2026-10-08 |
| ~~48~~ | ~~Lumion Pro Floating: article number LUM-1005, but the shop URL ends LUM-10260. Which?~~ **Answered 2026-11-17 (Oliver, with #74): LUM-1005**; the old URL redirects to it | — | — |
| 49 | The grouping of the 107 rows into 38 products (`05-licences.md`, *Grouping proposal*): OK? | Client | The import's shape; VIAK can regroup in the admin either way. Raised 2026-10-08 |
| ~~40~~ | ~~Time zone: switch to `Europe/Zurich`?~~ — **answered 2026-09-30: yes, and built.** The app runs in Zurich, both connections read and write at `+00:00`, and the port shifts legacy's UTC moments (`LegacyTime`). See `07-dashboard.md`, *Zurich time* | — | — |
| ~~41~~ | ~~A confirmation missed at closing: a per-seat send, or never?~~ — **answered 2026-09-30: per seat, and built.** *Bestätigen* under a *Nicht teilgenommen* badge on a closed date. See `07-dashboard.md`, *Attendance is asked when closing* | — | — |
| ~~42~~ | ~~Kunden instead of Studenten?~~ — **answered 2026-09-30: yes, *Kunde / Kunden*.** See `12-customers.md` | — | — |
| ~~43~~ | ~~The customer portal's URL?~~ — **answered 2026-09-30: `/de/konto`**, with a 301 from `/de/student/profil`. See `12-customers.md` | — | — |
| ~~44~~ | ~~Stripe: Checkout or Payment Element?~~ — **answered 2026-09-30: Stripe Checkout**, Stripe's own page. See `13-checkout.md` | — | — |
| ~~45~~ | ~~A failed card payment in a mixed basket?~~ — **answered 2026-09-30: the course is booked anyway**; the licence order waits unpaid. See `13-checkout.md` | — | — |
| ~~46~~ | ~~The licence delivery e-mail: account or per order?~~ — **answered 2026-09-30: on the account.** See `13-checkout.md` | — | — |
| ~~21~~ | ~~Who signs a participation confirmation?~~ — **withdrawn 2026-09-23: the question rested on a misreading.** Legacy's signature partial is not empty, and every prod confirmation is signed. Restored | — | — |

### ~~21. Who signs a participation confirmation?~~

**Withdrawn 2026-09-23 — the premise was wrong.** `pdf/partials/signature.blade.php`
is 61 bytes: `Oliver Schmid, Kurs Organisator<br>{{env('APP_NAME')}}`, which is
the company on production. All 447 participation confirmations in the prod
storage copy end with it. The rework's certificate now does too
(`config('documents.signature')`), with a test. What follows is the original
entry, kept so the mistake stays visible.

Found 2026-09-22 while building the certificate. Legacy's template ends with
`@include('pdf.partials.signature')` and **that file is zero bytes** — it has
been empty since 2022, so all 594 participation confirmations ever issued end in
mid-air with nothing signing them.

Not reproduced and not invented. A name, a title and a signature image are the
client's to choose, and the alternative — making one up — puts a person's
signature on a certificate without asking them.

**Blocks nothing.** The document is built and correct otherwise; adding a
signature block later is a template change.

### ~~20. Which chunk installs dompdf, and what is the letterhead?~~

Raised 2026-09-22, building the expert portal. **Three deferred documents are now
waiting on one decision**, and they were deferred separately:

| | where it was deferred |
|---|---|
| The QR-bill invoice | `03-invoices.md` |
| The participation confirmation | `03-invoices.md` |
| The *Teilnehmerliste* | the expert portal, 2026-09-22 |

**Answered the same day, by building it.** `dompdf/dompdf ^3.1` and
`sprain/swiss-qr-bill ^5.3`, both verified against Laravel 13 and PHP 8.4 before
a line was written. The letterhead is legacy's own `pdf-header.svg` and the
typeface is legacy's own Effra, both carried across as files rather than fetched
over HTTP. All three documents are built and tested; the write-up is in
`03-invoices.md` under *The invoice PDF and its QR bill*.

### 19. The 67 past courses sitting in *Gebuchte Kurse* on the live site

Found 2026-09-22 while building the student portal. Legacy moves a booking from
*Gebuchte Kurse* to *Absolvierte Kurse* on the `isConcluded` flag, which
`EventClosedHandler` sets **only for a booking already flagged
`hasParticipated`** — so a seat nobody ticked off never leaves the first list.

Measured on the 2026-09-11 snapshot: **67 active bookings on courses that have
already run**, across **63 students**, the oldest from **16 March 2023**. Each
carries a live *Annullieren* button, and cancelling one would fire the 100 %
penalty rule against a course that ran two years ago.

The rework does not inherit it — it splits on the event's date, and neither flag
was ported. **The question is only about the live site**: is this worth a tidy-up
there before cutover, or does it simply go away at cutover? It goes away either
way; the risk in the meantime is a student pressing a button that bills them.

Ours to raise, then Marcel's to decide. Same conversation as the `/expert/finish`
hole and the 2023 participation confirmations.

Question 18 arrived with the course-page rebuild on 2026-09-21 and answers 12.
Questions 14–17 arrived with `08-accounts.md` on 2026-09-18. **5 and 15 were
answered the same day** — the media pipeline is a port of Marcel's
`forrerzimmermann.ch` subsystem, which is also the client's "image handling
(frontend output)" requirement met. 14, 16 and 17 remain.
| 14 | ~~How does the queue worker run in production?~~ **Answered**: cron, decided 2026-09-29, confirmed 2026-10-21; Marcel sets up the crontab line (`Deploy.md`) | Marcel | Deploy |

---

## For the client

### 2. Does VIAK order from the reseller before or after the money arrives?

Fulfilment is manual — the customer orders, VIAK gets an email, a human orders
from the reseller and forwards the licence on — and payment by invoice is offered
alongside TWINT and card.

**Decides:** whether fulfilment hangs off *paid* or off *ordered*. Dispatching
first means handing over a licence that may never be paid for. Dispatching second
means the customer waits an invoice cycle for something the site implies is
quick. It changes the admin worklist and what the customer is told after checkout.

### 3. Do discount codes apply to licences, and do students pay a different price?

No pricing rules yet as of 2026-09-17. 102 discount codes exist today and all 79
uses resolve to course bookings.

**Decides:** nothing immediately — it can be answered once the catalogue exists.
Worth asking in the same conversation as 1 and 2. Chunk 03 settled where the
answer would land: `invoice_items.discount` is per line, so a licence discount
needs no schema change whichever way this goes.

### 47–49. What the licence answers left — raised 2026-10-08

The client answered 33–39 with an updated list (`05-licences.md`, *The client's
answers*). Three small things are left, none of them blocking a start on the build:

- **47. Maxwell's two updates.** "Update Maxwell V5, node-locked / floating"
  could update the plugin (MXS-1011/1012) or Studio (MXS-1101/1102), both 470 /
  660. **Decides:** which product's dropdown they appear in.
- **48. Lumion Pro Floating's article number.** LUM-1005 in the column,
  LUM-10260 in the old shop's URL. **Decides:** one SKU.
- **49. The grouping.** 107 rows into 38 products, drawn by us from "variants
  as a dropdown, consistently". **Decides:** the import; VIAK can regroup later.

### 50–65. From the meeting of 2026-10-26

The client raised five changes: Kurs and Software merged into one Angebot
(`14-angebote.md`, 50–55), full-text search (`15-search.md`, 56–57), invoice
only as a payment option (`13-checkout.md`, 58–59), Firmenkurse in the
dashboard (`16-firmenkurse.md`, 60–63), and an MCP server (`17-mcp.md`,
64–65). Each chunk doc has the reasoning; the table above has the questions.
The biggest is 53: it decides the nav on every page and which URLs redirect.

### 4. Which of the six Vorhaben are real, and are there more coming?

Räume, Bilder, Objekte, Bewegtbild, KI, Teams — six is assumed from the mockups,
not confirmed. The template is cheap; the count is what drives the work.

### 22. Is there a blog, and is Aktuelles its front page?

**Set aside 2026-11-17 (Marcel):** off the Projektstand. The homepage has its
news box now (*Aktuell*, [[News]]), which is what Aktuelles was for there; a
blog is not pursued unless VIAK asks for one.

Raised in the 2026-09-23 mockup review, which marked Aktuelles *build in part*
with the note "Blog-Einstieg, noch offen", and put "Blog?" against the
homepage's Aktuelles strip. Nothing in the rework has a news or article model
yet; legacy has a `news` table (`08-accounts.md`).

**Decides:** whether `Article` is built at all, and whether it is a news strip
or a blog with its own pages, categories and URLs.

### 23. The homepage: what is on it?

Marked open in the review, but with eleven markers — the most decided of the
open screens. They are listed in `04-content.md` under *The mockup review*. The
nav change in marker 8 (*Angebot* replacing *Kurse* and *Software*,
Firmenschulung out of the menu) is site-wide, not a homepage detail.
Firmenschulung stays out of the menu (briefly in it on 2026-10-06, then taken
out again by Marcel).

**Decides:** the phase-two homepage, and the nav on every page.

### 5. What does "image handling (frontend output)" mean?

It is listed as a special task in the original brief. `spatie/laravel-medialibrary`
is assumed but not confirmed.

**Decides:** the media field in chunk 04's field kit is the thin part; the
pipeline behind it is the thick one. Worth pinning down before building either.

### ~~6. Will EN ever be implemented?~~

**Answered 2026-11-25 (client meeting): no EN in the foreseeable future, but
the code and URL structure stay intact.** Not a *never*, so the translatable
columns, the `{de, en}` Resource maps and the `/de/` prefix stay as they are;
nothing is simplified away. Taken off *Projektstand*.

Answered for *this* rework — the admin edits DE only and the public site is DE —
but the data model stays translatable so the decision can be reversed cheaply.

**Decides:** nothing now. But a firm *never* would let a later chunk simplify the
translatable columns and the `{de, en}` Resource maps away, so it is worth asking
rather than carrying the option forever.

**Marcel, 2026-09-18: ignore EN for now, but keep the URL structure.** Which makes
this cheaper to leave open than it was. The `/de/` prefix is retained for SEO
(see `00-foundation.md`, *Public URLs and locale*), so `/en/` stays free and
turning EN on remains a config change plus content entry. The question is now
worth asking only for the simplification it would unlock, never for the option it
preserves — the option is preserved either way.

### ~~7. Do the historical invoice due dates matter?~~

**Settled 2026-11-17 (Marcel): ignore it.** The port does not reconstruct
them; the 541 paid invoices carry what `due_at` holds. #10's other half (the
open and overdue invoices) is still open.

`invoices.due_at` has been overwriting itself on every UPDATE since 2023, so the
original payment deadline is gone on all 541 paid invoices. They are not
recoverable from the invoices table, but Run My Accounts received `duedate` at
creation time and the invoice PDFs may carry it.

**Decides:** whether the port attempts a reconstruction, which is real work and
has to run against the dump we actually cut over. If dunning, the accounting
export and reprinted PDFs do not need them, we drop it. Full write-up in
`Todo.md`.

### ~~8. Event 213 — what was it meant to be?~~

**Settled 2026-11-17 (Marcel): ignore it.** It stays skipped by the port
(`PortCourses`, *NEEDS A DECISION — skipped*); nobody is asked.

One of the 14 events lost to two-digit years. The other 13 reconstruct from a
rule; 213 lands on a **Saturday**, and Blender Modeling has only ever run
Thursday + Friday. The day itself looks mistyped, not just the year, so it cannot
be recovered from the data.

**Decides:** restore it with a corrected date, or drop it. None of the 14 ever
took a booking or appeared on the site.

### 13. Is the Mailchimp newsletter sync still in scope?

Legacy syncs to Mailchimp on every profile save — `Facades/NewsletterSubscriber`
subscribes or unsubscribes `users.subscribe_newsletter` and tags the member
`Deutsch` plus whatever `env('MAILCHIMP_TAGS')` holds. Nothing in the rework
brief mentions it; chunk 04 treats "Newsletter" only as footer *copy*. So it is
either a live integration nobody has listed, or a feature that quietly lapsed.

**Decides:** whether the rework carries a Mailchimp dependency, an API key and a
sync at all, or whether `subscribe_newsletter` is just a flag the admin can read.

**Answered 2026-10-30 (Marcel): it works as before.** Built the same day,
`08-accounts.md`, *The newsletter sync*.

---

## For Marcel

### ~~9. The other 13 two-digit-year events: drop or restore?~~

**Decided 2026-11-25: dropped.** All 14, with 213 (#8): in the past, never on
the site, never booked, and four of them repeat attempts at one course, so
restoring would put duplicates into the history. `port:courses` drops them by
id (`DROPPED_TWO_DIGIT_YEAR`) and says so; any other two-digit-year event in a
fresher dump is still skipped as *NEEDS A DECISION*.

They reconstruct reliably — `events.date + 2000 years` is the mistyped day, and
the Thu+Fri course pattern fills in the rest; the table is in `Todo.md`. Roughly
10 real lost dates and 4 duplicate entry attempts (210/211/212 are one Godot
course entered three times, 294/295 one SketchUp course entered twice).

**Decides:** whether the cutover history is complete for reporting. Either way
`port:courses` has to stop skipping silently — an explicit drop list or an
explicit reconstruction map, not a warning on stderr.

### ~~10. `due_at` in the port~~

**Decided 2026-11-25: reconstructed.** Legacy set `due_at` right at creation,
printed it as *Zahlbar bis* and sent it to Run My Accounts; only the row lost
it. So `port:invoices` recomputes each open/overdue invoice's deadline with
legacy's rules: `date + 10` for rentals, cancellation fees and course invoices
before 2026-05-03; since then (legacy 33bb76b) the later of `date + 10` and
`event - 10`. On the 2026-09-11 dump that matches the PDF on all 11 of the 12
that have one (000419 has none). The paid ones stay as they are (#7).

Two decisions beyond the column fix itself: what to do about the **541 lost**
deadlines (see 7; **ignored, 2026-11-17**), and what the **open and overdue** invoices carry across.
Whatever `due_at` they hold at cutover is today's date, which is wrong for all of
them — either recompute from the booking's event start, or carry them over
knowingly wrong. Pick one, in the port.

### ~~11. What PHP does production run?~~

**Decided 2026-11-25: 8.5.** The Metanet host offers 8.4 and 8.5; 8.5 has
security support a year longer, the locked packages allow it and the suite
passes on it. The site, staging and production run it; the Composer floor is
8.4 so the local 8.4 CLI keeps working (`00-foundation.md`, `Deploy.md`).

### ~~18. Do the Elfsight review widgets come across, get replaced, or go?~~

**Answered and built 2026-10-06 (Marcel):** the course page's *Kundenmeinungen*
column shows the published testimonials whose subject is the course, in the
testimonials' order, as the Firmenschulung cards. Nothing picks them
(`Course::testimonialsAbout`); the dashboard's *Verwendet auf* counts that
course while it is published. Course placements stay unused for now.

**Mostly answered 2026-09-23, in the mockup review**: "Testimonials als Backend
Modul ersetzt bestehende Google Rez." — the widgets are replaced by quotes VIAK
enters, and `Testimonial` stays in `04-content.md`. What is left is whether the
course page's *Kundenmeinungen* column draws from the same module, or goes.
The original entry follows.

**Answers and replaces 12**, which asked what `courses.reviews` holds. Checked
on 2026-09-21 while rebuilding the course page: all 32 non-empty rows are

```html
<script src="https://apps.elfsight.com/p/platform.js" defer></script>
<div class="elfsight-app-{uuid}"></div>
```

across **23 distinct widget ids**. So the *Kundenmeinungen* cards on the live
course page are Google reviews fetched and drawn by a third party in the
visitor's browser. VIAK owns none of that text, and there is nothing to port
into the `Testimonial` model `04-content.md` proposes — that plan rested on the
column holding structured data, and it does not.

`PortCourses` never carried the column: `maybeJson()` returns null for anything
that is not JSON, so all 32 were dropped without a word. It now reports one
finding per row, and the page has the column ready but empty.

**Decides** three things at once: whether every course page loads a third-party
script (a consent banner question as much as a performance one), whether the
reviews appear at all in the rework, and whether `04-content.md` keeps a
`Testimonial` model or drops it. The cheapest honest option is probably to keep
the widget and declare it; the most work is to ask the client for real quotes.

### ~~12. What is actually in `courses.reviews`?~~

Answered 2026-09-21 — see 18.
Ours to answer by looking, not a client question.

### ~~34. Should the office hear *Min. Teilnehmerzahl unterschritten* for a date it cancelled itself?~~

Found 2026-09-29 by `scenario:play cancel` (`10-mail.md`, layer 3). Cancelling
a date gives up its seats through the same path a student's cancellation
takes, so the threshold listener sees the count fall and mails the office.
Legacy did not: its handler flagged the rows directly. The office has just
done it, so the mail says nothing new.

**Decided 2026-09-29 (Marcel): no.** `NotifyParticipantThreshold` records the
band but announces nothing for a seat whose reason is `EventCancelled`.

### ~~25. Firmenschulung's URL, and does it launch before cutover?~~

**Answered and built 2026-10-06 (Marcel):** `/de/firmenschulung`, with a 301
from legacy's `/de/individualschulungen`. It ships with the rest at cutover.


Decided 2026-09-24 that Firmenschulung is built from the mockup and legacy's
`/de/individualschulungen` is not rebuilt (`04-content.md`). That leaves the
indexed legacy URL needing a target. If the new page is not ready at cutover,
the choice is a 301 to Kontakt, or a temporary parity page.

**Decides:** the redirect map at cutover, and whether Firmenschulung is on the
cutover's critical path.

### ~~24. Where do the new Kontakt and Firmenschulung forms send, and what do they keep?~~

**Answered 2026-10-06 (Marcel), and built for Kontakt.** The office address
(`config('mail.admin')`), Reply-To the sender; **no mail to the sender**
(dropped the same day); **nothing stored**. Spam: a honeypot field and five messages an hour
per IP, and **Cloudflare Turnstile** (added the same day, Marcel). Firmenschulung's enquiry takes the same answer.


**Firmenschulung has one too** (added 2026-09-24): an *Anfrage senden* box with
Firma, Ansprechperson, E-Mail and a message. Same recipient question, same
spam question — worth answering once for both.


The review approved the Kontakt mockup with a form on it (marker 2,
"Hinzufügen"). Legacy's Kontakt page has none. It is the first public form that
mails VIAK rather than the customer, so it needs a recipient, spam protection
(honeypot or a rate limit — no third-party captcha without a consent question),
and a decision about whether submissions are also stored.

**Decides:** nothing until mail exists. Phase two.

### ~~14. How does the queue worker run in production?~~

**Answered: cron** (decided 2026-09-29, confirmed 2026-10-21). Marcel sets up
the one crontab line on the server; `Deploy.md`, *Every deploy*, has it.

The rework puts mail, PDFs and accounting posts on the database queue, replacing
legacy's two-emails-a-minute scheduler task. That leaves the worker's lifecycle
open: `queue:work` under a supervisor, or — if the host gives only a crontab —
`schedule:run` each minute driving `queue:work --stop-when-empty --max-time=55`.
The second is fine and still far better than what legacy does.

**Decides:** deployment, not code. Same conversation as 11, and worth settling in
the same breath.

---

## Not questions — pending actions

- **Turnstile at cutover: the production hostname.** The Kontakt form checks
  Cloudflare Turnstile ([[Turnstile]], 2026-10-06), widget
  `0x4AAAAAAFPGhsBYEI29m__y`, **invisible**. Its keys are in the local `.env`;
  production needs the same pair and `TURNSTILE_HOSTNAMES` set to the live
  hostname only (no `.test`, no localhost), and that hostname registered on
  the widget. The Datenschutzerklärung names Cloudflare Turnstile and its
  Privacy Addendum under 11.1, which invisible mode requires. **Confirmed
  2026-10-06** (Marcel): the widget is saved as invisible, and the entry is
  accepted.
- **`ALTER TABLE invoices MODIFY due_at TIMESTAMP NULL DEFAULT NULL;` on the live
  site.** Stops open invoices having their deadline bumped daily. Recovers
  nothing already lost, removes none of the decisions above, and is worth doing
  whether or not the migration is close.
- **Delete Typekit kit `kcs4ept` from the legacy `head.blade.php`.** It serves
  neuzeit-grotesk, no stylesheet references it, and it is a dead render-blocking
  request on every page of the live site.
- **Invoice 000419 is open at CHF −149.00.** Booking 000512 took a fixed CHF 648
  discount code against a CHF 499 course and nothing clamped it; the same booking
  carries a CHF 80 laptop rental that was never invoiced. One booking of 710, but
  it is a negative open invoice in the live books, and per chunk 03's doctrine the
  port copies rather than recomputes — so it comes across as it stands unless
  someone decides otherwise. See `06-bookings.md`. **Settled 2026-11-17
  (Marcel): ignore it.** It comes across as it stands; not asked, not fixed.
- **At cutover, re-check rentals against laptop counts.** On the 2026-09-11
  copy, one active rental sits on a date whose room legacy says has **no**
  laptops — event `eac2d8b5-3c87-43a1-a8aa-ab3e2e37fd70`, 2026-12-15; the count
  was most likely lowered after the booking. Legacy is in the same state and
  the rework refuses only *new* laptops, so it ports as it stands. Run against
  the cutover dump — any date where active rentals exceed `rentals_available`
  — and settle each with VIAK: raise the count, or drop the rental before its
  invoice is raised. Found 2026-09-24 with the laptop-count fix
  (`06-bookings.md`, *Laptops are counted*). **The script is
  `port:check-rentals`** (2026-10-21), a step in `Deploy.md`; on the current
  copy it finds this one and no other.
- **A fresh production dump before the cutover rehearsal.** The current copy is
  2026-09-11.
- **Licence copy at launch.** The mockups are wireframes, so nothing to decide,
  but the real copy cannot repeat `Twinmotion-Lizenzen.html`'s "Lieferung sofort
  per E-Mail" (delivery is a human at VIAK) or *Meine Lizenzen*'s validity dates
  (we do not track them).
- ~~**Null Tailwind's nine paired line-heights, or keep naming `leading-`.**~~
  **Done 2026-09-22**: `--text-*: initial` in `partials/type.css`, with a
  diff of 6,825 elements across nine pages at three widths (`09-public-site.md`,
  *A text size is only a size now*). This entry outlived it until 2026-10-21.
- **Count-check the other pivots and morphs the ports fill.** `event_expert` was
  empty for weeks because legacy calls it `event_user` and `PortCourses` only
  ever cleared it. An unfilled pivot raises nothing — no error, no null, no
  missing column — it just makes a relation permanently empty.

  **A second one surfaced on 2026-09-22**, from the other direction: `port:media`
  had filled **13 rows** with `mediable_type = App\Models\Event` and `Event`
  carried no `media()` relation at all, so a course's materials were unreachable
  for four days. Same silence. `media` has rows against four owners — Course
  258, User 48, Event 13, Message 20 — and **`User` still has no relation for
  its 48** (`08-accounts.md` says images attach to `Course`, `User`, `Hero` and
  `News`; `Hero` and `News` are chunk 04 and do not exist yet).

  So the check is now two-sided: every pivot a port fills, **and every
  `mediable_type` it writes, against a model that can read it back**.

  **Swept 2026-10-21, and now a command, `port:verify`** (`Deploy.md`, the
  cutover). Every pivot a port fills has a reader (`course_taxonomy`,
  `event_expert`, `message_user`; `role_user` through `User::roles()`), and
  foreign keys keep a pivot from pointing at nothing. The polymorphic columns
  have no such guard, so the command checks every `*_type` / `*_id` pair in the
  schema: the class exists, the owner exists, and which relation reads it.
  `User` has read its 48 since `HasMedia`. Found **3 media rows on messages
  that no longer existed**: walkthrough attachments from 2026-09-22/23, their
  messages gone with a later `port:courses` re-run (it rebuilds `events`, the
  cascade takes the messages, a morph row stays). Deleted with their files.
- ~~**Move the 13 course-material files off the public disk.**~~ **Done
  2026-10-21**, and the 20 message attachments with them: the private
  `attachments` disk, for ported and new uploads alike (`08-accounts.md`).

- ~~**A friendly 429 for a throttled login.**~~ **Done 2026-10-21**: the
  `login` limiter's response sends the sixth attempt back to the form, email
  kept, the wait under it (`FortifyServiceProvider`); the text is in *du*.
  Legacy never throttled, so the line had never been shown there. Fortify throttles through route
  middleware, so the sixth failed attempt in a minute is Laravel's bare 429 page
  rather than legacy's "Zu viele Loginversuche. Versuchen Sie es bitte in
  :seconds Sekunden nochmal." — which is sitting unused in `lang/de/auth.php`.
  A small view, but it is the page a locked-out customer sees.
