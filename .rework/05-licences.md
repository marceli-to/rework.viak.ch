# 05 — Software licences (being built)

The second thing VIAK sells.

## Status

Not built. Shape settled 2026-09-17 against the client's answers and the mockups
in `history/mockup/`, then **revised 2026-09-29** against the client's product
list: this replaces an existing shop, the catalogue has three levels rather than
two, and an order line has a quantity. See *The real catalogue* below. The
questions that list raised went to the client on 2026-09-29 and are under *Open
questions*; prices and article numbers are the one that blocks an import.

**2026-10-08: all seven answered**, with an updated list carrying prices and
article numbers. Nothing blocks the import any more; see *The client's answers*
right below, which supersedes parts of *The real catalogue*.

**2026-12-17: one reseller has an API after all.** McNeel's licence warehouse
eLIS, where VIAK holds its Rhino stock, has a Remote API that reads the stock
and delivers a licence to a customer. Read and measured that day, nothing
built: `20-elis.md`. It corrects *Fulfilment is manual, and there is no
reseller API* below for McNeel only.

**Built 2026-10-08, first slice: the catalogue.** What is there:

- **Schema** (`2026_10_08_000001_create_licence_catalogue`): `manufacturers`
  (taxonomy-shaped), `licence_products` (software group, maker, title, slug,
  description, `hosts`, `three_years_on_request`, publish, order),
  `licence_variants` (title, `sku`, net `price`, `licence_type`, `access`,
  `platforms`, `note`, `min_quantity`, `listed`, order). Products and variants
  soft-delete, since orders will point at them.
- **Import**: `php artisan licences:import` reads `database/data/licences.json`,
  which *is* the grouping below (generated once from the client's xlsx, which
  stays outside the repo). Rerunnable: what exists is left alone; `--refresh`
  writes the file over it and moves variants to the product the file names,
  for #47–49. 107 variants in 39 products (38 plus *Update Maxwell V5* on its
  own until #47), 9 new software groups, 15 makers.
- **Dashboard → Software** (`/dashboard/software`, in the main menu after
  *Experten*, Marcel 2026-10-08; the phone menu went to 16px, 16 apart, to
  fit a fourth item at 390px): one collapsible per software group, per
  product its maker, variant count, *ab CHF* (cheapest listed non-demo, net)
  and *Nur manuell* when no variant is on the site. The product form
  ([[LicenceProductSchema]]) ends in a collapsible *Varianten* list
  ([[VariantSection]]): rows drag into the dropdown's order, a pencil each to
  the variant's own form (`/dashboard/software/{product}/variante/{uuid}`,
  [[LicenceVariantSchema]]), a `+` to add. Marcel replaced the first build's
  repeater the same day: nine fields per variant on one page was too much.
- **The three levels are named Software → Produkt → Lizenz** in the UI
  (Marcel, 2026-10-08, later): *Software* is the group (`software`, what
  courses hang off: Rhinoceros), *Produkt* what has a maker and a page
  (`licence_products`: Rhinoceros 8, Bongo 2), *Lizenz* what is bought
  (`licence_variants`: commercial, update, demo). Before, *Software* meant
  both the group and the product, and the group was *Software-Gruppe*. The
  tables keep their names; in the code a Lizenz is still a variant. So the
  page lists *Produkte*, then *Software* and *Hersteller*; the product form
  is *Produkt erfassen* with a *Lizenzen* list; the variant form is *Lizenz
  erfassen*, its name field *Titel*; an order position picks a *Lizenz*.
- **Labels settled with Marcel, 2026-10-08:** the product form opens with
  *Titel*, then *Software* and *Hersteller* each full width. On the variant,
  `access` is *Nutzung*: *Einzelplatz (named)*, *Netzwerk (floating)*,
  *Einzelplatz oder Netzwerk* (the vendors' terms alone meant nothing to him);
  `listed` is *Im Shop bestellbar*, with a hint that unticked means only for
  orders VIAK enters (it is not *Publizieren*, which is the product's);
  *Mindestmenge* is the smallest quantity in the basket. No *Abbrechen*
  button: no dashboard form has one, *Zurück* does that job.
- **Software** (then *Software-Gruppen*) and **Hersteller** are lists on the *Software* page,
  below the groups, each under its own teal title with a `+` like the page's
  own header, not as collapsibles (Marcel, 2026-10-08: first built into
  *Einstellungen* as *Software*, renamed and moved the same day). The page
  has the dashboard's search (`?suche=`): products by name, maker, group,
  variant name or article number; groups and makers by name.
- **The shop's label for a variant is built, not typed** (Marcel,
  2026-10-08): about twenty names in the client's list are only the vendor's
  word (*floating*, *node-locked*, *named*). `LicenceVariant::shopLabel()`
  drops those words (and *Jahresmietlizenz*) from the name and adds Lizenztyp
  and Nutzung in German: *floating* → *Jahresmietlizenz, Netzwerk
  (floating)*; *Teams, named user* → *Teams, Jahresmietlizenz, Einzelplatz
  (named)*. A demo (no Lizenztyp) keeps its name. For the public software
  pages and the checkout, and already the dashboard's variant row, left of the
  article number and price badges (Marcel: name plus type and use read twice).
- **Adding a group or a maker from the licence form:** a `+` at the right of
  the *Software* and *Hersteller* labels opens a lightbox with *Bezeichnung*
  ([[TermDialog]]); saved, it joins the dropdown and is picked (Marcel,
  2026-10-08). The product's form is *Software erfassen* / *bearbeiten*,
  as the menu item, not *Lizenz* (Marcel, same day). The settings endpoint now refuses a name its list already
  has, whatever the case, in *Einstellungen* too. Their forms are the settings
  form under `/dashboard/software/liste/{kind}/{uuid}`; badges count courses
  and licences, and a used one is not deleted.

**Built 2026-10-08, second slice: licence orders and the dispatch worklist.**

- **Schema** (`2026_10_08_000002_create_licence_orders`): `licence_orders`
  (number, six digits as bookings and invoices; user, `invoice_id`, frozen
  `invoice_address`, `delivery_email`, `entered_by`, `paid_at`) and
  `licence_order_items` (variant nullable, frozen `title`, `sku`, unit
  `price`; `quantity`, `host`, `position`, **`dispatched_at`/`dispatched_by`
  per line**: one order can go to two resellers on two days). The proposal's
  `state` column became the lines' dispatch; *paid* is `paid_at` or the
  invoice's status, not a copy of it.
- **[[PlaceLicenceOrder]]**, for the admin now and the checkout later:
  freezes each line (a variant as *Product, shop label*, e.g. *V-Ray, Solo,
  Jahresmietlizenz, Einzelplatz (named)*), then **a priced order is invoiced
  at once**, one `LICENCE` line per order line at 8.1 %, `itemable` the line,
  the description *2 × …, für SketchUp*, and its PDF made. **A free order has
  no invoice and is paid when placed**: the *A free order* proposal, built.
- **Backoffice → Bestellungen** (`/dashboard/bestellungen`): *Offene
  Bestellungen* (a line still to send, oldest first) and *Versendete* (newest
  first, paged), searched by number, customer, line title or article number.
  Each row has the payment as a badge (*Kostenlos*, *Bezahlt*, *Rechnung
  offen*) and *1 von 2 versendet*. The `+` picks the customer in a lightbox.
- **The order's page** (`/dashboard/bestellung/{uuid}`): customer, *Lizenzen
  an*, the invoice (PDF link) and per line *Versendet*, which turns into a
  badge with date and who; *Versand offen* undoes a mistaken tick.
- **Bestellung erfassen** (`/dashboard/kunde/{uuid}/bestellung/erfassen`,
  from the list's `+` only; the customer page lists the orders but enters
  none, Marcel 2026-10-08):
  invoice address from the customer's own, *Lizenzen an* (empty: the
  account's), positions of one select over the whole catalogue (**unlisted
  variants marked *nicht im Shop***) or ***Freie Position*** (Bezeichnung,
  Preis netto), *Hostsoftware* where the product has hosts, *Anzahl*
  starting at the minimum but not held to it, and the running total.
- *(2026-10-20: **an order can be cancelled** while nothing on it has been
  sent, paid or not (Marcel): *Bestellung stornieren* in the order page's
  danger zone ([[CancelLicenceOrder]]). It leaves the worklist for a third
  list, *Stornierte Bestellungen*; its invoice is cancelled
  (`order_cancelled`) and reversed in the books; a paid one shows *Bezahlt:
  von Hand zurückzahlen*, and its storno stays open in Run My Accounts until
  the refund. The customer's profile shows *Storniert*. No mail goes out.)*
- *(2026-10-20: shop orders now mail the customer and the office,
  `13-checkout.md`; an order entered here still mails nobody.)*
- *(2026-10-21, Marcel: an order entered here mails the customer the same
  *Bestellbestätigung* with the invoice attached, through the same
  [[LicenceOrderPlaced]]; the office gets no copy of an order it entered
  itself. The form says so above *Bestellung erfassen*.)*
- Not decided, so not built: **no mail** goes out yet, neither to the
  customer (the invoice is in *Rechnungen* to send) nor to VIAK; that is the
  checkout's design ([[10-mail]]). Dispatch does not wait for payment, since
  #2 is still open: the worklist shows both and leaves it to VIAK. An order
  cannot be cancelled yet.

**Next, in order:** the public software pages and the checkout
(`13-checkout.md`), which need the design review the mockups still lack.

**Built 2026-10-08, third slice: the software pages** (Marcel: "as similar
to the course page as possible", the list with its filter too).

- **Where the copy lives: on the Software**, the level the page is about
  (Rhinoceros), not the product. Migration
  `2026_10_08_000003_add_page_to_software` gives `software` the course's own
  columns by the course's names, all translatable: `slug`, `subtitle`,
  `short_description`, `full_description`, `information` (*Weitere
  Informationen*, one column where a course has two: Marcel asked what the
  unlabelled second editor was for, and it went),
  `seo_description`, `seo_tags`; images through the media table (the course
  form's *Bilder*, owner `software`); categories in `software_category`, the
  courses' own categories. Every existing row got its slug. The slug is made
  once in `Software::booted()`, whichever door creates the row (form,
  settings list, the product form's `+`, the import); renaming keeps it.
- **Dashboard → Software is one list since, drawn as *Kurse*** (Marcel,
  2026-10-08: products and a separate *Software* list made no sense once a
  software had a page): a collapsible per software (all of them, by name,
  dimmed unpublished, products counted), the **pencil** on it to the
  software's form, its products inside, a **`+`** under them adding a
  product already filed under it (`?software=`, the form's new `prefill`).
  The title's `+` adds a software. **Hersteller went back to
  *Einstellungen*** the same day (Marcel); the `+` beside the product form's
  select still adds one.
- **The software form**: the pencil and the title's `+` open
  *Software erfassen / bearbeiten* ([[SoftwareSchema]], `views/Licence/Software.vue`,
  `/dashboard/software/liste/software/{uuid}`), the course form minus number,
  fee, facts, PDF text, levels, languages and videos. Delete refused while a
  course or product uses it.
- **`/de/software`**: the course list's page with a card per software
  (`card/software`: category, title, square teaser; overlay maker(s),
  number of products, *ab CHF … exkl. MWST*) and **the course list's filter
  panel**, now taking its selects as a prop ([[SoftwareFilter]]): the
  categories as links, then *Hersteller*, *Lizenztyp*, *Plattform*,
  *Nutzung*. A software matches when one of its listed licences does; a
  licence for *Einzelplatz oder Netzwerk* counts as both. Options only where
  something carries them. The header's *Software* links here now.
- **Only software with something to order is on the site**
  (`Software::onSite()`): published, with a published product that has a
  listed licence. Software only courses use (SketchUp, Godot) has no page,
  and a maker whose products are all hidden (Gemvision) is not offered.
- **`/de/software/{slug}`**: the course page's hero and collapsibles.
  *Aktuelle Kurse* becomes **Lizenzen: every product** (Marcel's pick over a
  page per product), drawn as *Aktuelle Kurse* (`card/product`; Marcel
  picked it from four drafts, 2026-10-09): **the product a heading** (name,
  maker, description, *3-Jahreslizenz auf Anfrage*), **every licence a row
  of its own** under a grey hairline (`shopLabel()`, listed only). From
  `lg` the row is `5 / 3 / 4`: the licence with its platforms, note and
  *Hostsoftware* where the product has hosts; the price (a demo
  *kostenlos*); *Anzahl* (starts at the minimum) beside *In den
  Warenkorb*. Nothing to pick, so no select: a long name wraps. Name teal
  (`h3`), maker on its line at the right, 64px between products; *Alle
  Preise exkl. MwSt.* once under the list.
  Then **Kurse** (the courses that teach it, as course cards),
  *Detailbeschrieb*, *Weitere Informationen* (`span-8`), *Kundenmeinungen* (testimonials
  whose subject is the software, as a course's), and *Weitere Software*.
- **The button does nothing yet**: the basket is courses only and behind a
  login; adding licences is the checkout (`13-checkout.md`), next.
- Left out against the wireframe, because the course page has neither: the
  Vorhaben tags and the image gallery. **3d-software.ch's URLs** and where
  they redirect: a cutover question.

## The client's answers — 2026-10-08

The client sent the list back (`Software_Lizenztypen_claude.xlsx`, same name, now
with *Preis ex. MWST* and *Artikelnr.*) and answered 33–39 in one mail.

| # | Answer | What it does to the shape |
|---|---|---|
| 33 | **Every row has a price and an article number.** The column says *ex. MWST*: prices are **net**. | The import is unblocked. VAT is added on top at 8.1 %, as already decided for licences. All 107 article numbers are unique. |
| 34 | **No 3-year product.** "3-Jahreslizenz auf Anfrage erhältlich" is information shown on the product. | `term_years` and the second select go. One select per product. A product flag prints the sentence; it is not a variant and not priced. |
| 35 | **A demo is a free order.** All 10 demos are CHF 0. | A demo is a variant at price 0, ordered like any other. See *A free order* below. |
| 36 | **Hidden products are never ordered on the site.** VIAK records the products that are ordered regularly (Rhino EDU…) and enters the order by hand when one comes in by mail or phone. | *Not listed* means: in the admin's order form, never on the site, not reachable by link. Closes question 1, Bildung: the site never sells an EDU licence. |
| 36 | **The blank line is wanted back.** Today VIAK creates a manual order, adds an "empty product" and types title and price; there are too many one-off variations a year to keep them all as products. | The admin order gets a free line: title and price typed in, no variant. Already proposed under *The blank product*; now a requirement. |
| 37 | **Variants as a dropdown, consistently, updates included.** | Updates and upgrades are variants of the product they update, not products. |
| 38 | **A note is enough** for "nur zusammen mit Neulizenz". | No dependency rules in the basket. A free note on the variant. |
| 39 | **No other minimum or maximum quantities.** | `min_quantity` stays for the four Teams variants (3). No maximum. |
| — | Twinmotion corrected; MyArchitectAI's demo now has no licence type; MyArchitectAI and V-Ray Render Node 20 Stück are **new products**, and the client wants the render node as one product with the count in the dropdown. | The three data fixes are done. Render nodes were already planned as variants (1 / 5 / 20 Stück). |

### What changes in the shape

- **One select, not two.** Without terms, a product page shows one dropdown of
  its variants. Nothing else selects.
- **Licence type, access and platform move to the variant.** Consistent grouping
  puts perpetual and subscription rows in one product (formZ 10: Core, Pro,
  Pro Jahresmiete, three updates, demo), and platform differs inside a product
  (Enscape Collection is Windows only, Solo is not). Still display only.
- **A free `note` on the variant** carries what the spreadsheet's remark column
  says per row: "nur zusammen mit Neulizenz", "5 Rendernodes", "Inkl. 5 Simnodes",
  "Aktivierung auf max. 2 Computern", "Studio + alle Plugins".
- **`listed` is on the variant, not the product.** Grouping updates into
  products puts hidden rows beside listed ones: Rhinoceros 8 EDU, EDU Upgrade and
  the Lab licences are variants of Rhinoceros 8. The site shows the listed
  variants; a product with none is not on the site at all (MatrixGold, the
  Education Collections).
- **No "Preis auf Anfrage" in the catalogue.** Every row has a price, the
  cheapest is a demo at 0. Proposal: the price is not nullable; on-request goes,
  and an enquiry is the Kontakt form. A one-off price is the blank line.
- **Host software stays a choice frozen on the order line** (Maxwell V5 plugin,
  RealFlow Plugin), unchanged.
  **Since 2026-10-09 the hosts are picked from the Software list** (Marcel):
  *Hostsoftware* in the product form is checkboxes, two columns, kept in
  `licence_product_host`; it was a comma list, where *Rhino* and the list's
  *Rhinoceros* were two spellings of one program. The migration matched the
  names (Rhino, SketchUp and Cinema 4D under the list's spelling) and added
  Archicad and Maya to the list, unpublished; `licences.json` now spells
  them as the list does. A software a plugin runs in cannot be deleted. The
  order line still freezes the host's name as text.

### A free order — proposal

A demo costs 0, so a basket of only demos has nothing for Stripe to charge
(Stripe Checkout refuses a zero amount) and nothing to invoice. Proposal: a
zero total skips payment, the licence order is created **paid**, no invoice is
raised (a CHF 0 invoice would only post noise to Run My Accounts), and it lands
on the dispatch worklist like any other, because VIAK still has to get the demo
from the vendor. A demo beside a priced licence is a 0 line on that invoice.
Touches `13-checkout.md`.

### Grouping proposal

The client asked for it, the import needs it, and nobody has drawn it yet. 107
rows become **38 products**; *(hidden)* marks variants not listed. Product names
lose "(Jahresmietlizenz)", which moves to the variant's licence type.

| Group | Product | Variants |
|---|---|---|
| Rhino | Rhinoceros 8 | Vollversion, Update; *(hidden)* EDU, EDU Upgrade, Lab 30 seats, Lab 30 seats Upgrade |
| | Bongo 2 | Vollversion, Update |
| | VisualARQ 3 | Vollversion, Update; *(hidden)* Educational |
| | Lands Design 6 | Vollversion, Update |
| | Karamba3D PRO | Jahresmietlizenz, Demoversion |
| | MatrixGold *(hidden)* | one |
| | Drakon | one |
| V-Ray | V-Ray | Solo named, Premium floating, Collection named, Collection floating |
| | V-Ray Render Node | 1, 5, 20 Stück |
| | V-Ray Education Collection *(hidden)* | 0–14, 15–29, 30–49, 50–74, 100+ seats |
| | Chaos Vantage, Chaos Phoenix, Chaos Scans | one each |
| Twinmotion | Twinmotion | Jahresmietlizenz, Demoversion |
| Unreal Engine | Unreal Engine | Jahresmietlizenz, Demoversion |
| Veras | Veras | Pro named, Pro floating, Ultra floating, Demoversion |
| formZ | formZ 10 | Core, Pro, Pro Jahresmietlizenz, Update 9/8/7 auf 10, Demoversion |
| Cinema 4D | Cinema 4D | Einzelperson, Teams named (min. 3), Teams floating (min. 3) |
| | Maxon One | Einzelperson, Teams named (min. 3), Teams floating (min. 3) |
| | Rhino.io | one |
| Enscape | Enscape | Solo named, Premium named, Premium floating, Collection named, Collection floating, Demoversion |
| | Enscape Education Collection *(hidden)* | 0–14, 100+ seats |
| Corona | Corona | Solo named, Premium floating, Collection named, Collection floating |
| | Corona Render Node | 1, 5 Stück |
| KeyShot | KeyShot Studio | Professional, Business, Web, VR |
| Lumion | Lumion View | Jahresmietlizenz, Demoversion |
| | Lumion Pro | named, floating, Demoversion |
| Maxwell Render | Maxwell V5 Bundle | node-locked, floating, Update node-locked, Update floating |
| | Maxwell V5 (plugin, host choice) | node-locked, floating |
| | Maxwell V5 Studio | node-locked, floating |
| | Maxwell V5 Rendernodes | mit Neulizenz (note), separat, Update |
| Anima | Chaos Anima | floating, Demoversion |
| ZBrush | ZBrush | one |
| RealFlow | RealFlow 10.5 | node-locked, floating, Plus node-locked, Plus floating |
| | RealFlow Plugin (host choice), RealFlow Simnodes | one each |
| HDR Light Studio | HDR Light Studio | PRO, PRO floating, AUTOMOTIVE, AUTOMOTIVE floating |
| MyArchitectAI | MyArchitectAI | Starter, Studio, Team, Demoversion |

Two calls in it are ours and could go the other way: the Education Collections
are their own hidden products (seat bands of a university licence, not an
edition of V-Ray), while Rhino's EDU rows are hidden variants of Rhinoceros 8.
The catalogue admin lets VIAK regroup either way.

### Still open after the answers

- **"Update Maxwell V5, node-locked / floating"** (MXS-1501, MXS-1502): an update
  of the plugin or of Studio? Decides which product they sit under; left out of
  the table above.
- **Lumion Pro Floating**: article number LUM-1005, but its shop URL ends in
  LUM-10260. Which is right? The only mismatch among the 101 rows with a URL.
- **The grouping above**, for the client's nod before the import.

These are #47–49 in `Open-Questions.md`.

The short version: **there is no integration, and a licence is not an entity.**
Fulfilment is a human forwarding an email, and *Meine Lizenzen* is purchase
history. What is left is a catalogue with variants, an order line, and an admin
worklist. Chunk 03 owns the money and is where the real weight sits.

## Fulfilment is manual, and there is no reseller API — answered 2026-09-17

**Corrected 2026-12-17 for McNeel: there is one.** Rhino is not ordered from a
reseller per sale. VIAK holds a stock of Rhino licences in McNeel's warehouse
eLIS, and step 3 and 4 below are one act there: a person hands a licence from
the stock to the customer's address in the eLIS app. eLIS has a Remote API
that does exactly that (`POST /orders`), with a sandbox. It was read and its
reading calls tried on 2026-12-17; nothing is built and nothing is decided.
Everything about it is in `20-elis.md`, including what it would take to
automate the step in Software Ops (`app/Swops`), where eLIS is a path run by
hand today.

What that does **not** change: this section holds for every other maker
(ComLine's are Software Ops' own subject, by mail), the worklist and the
*Versendet* tick stay the record of a dispatch, a paid and not yet fulfilled
line stays a normal state, and the two decisions further down stand until
somebody decides otherwise: *we never hold a licence key* (eLIS's answer
carries the keys, nothing needs to keep them) and *Meine Lizenzen is history*.

The whole loop, as the client described it:

1. The customer orders the licence on the site and pays.
2. VIAK receives an email.
3. A human at VIAK orders the licence from the reseller.
4. A human at VIAK sends the licence to the customer.

**No integration. No vendor SDK, no API credentials, no sandbox, no third-party
failure modes.** That is the single largest thing this answer removes, and it
takes most of the imagined weight of this chunk with it. What remains on our side
is small and entirely ours:

- a purchasable product,
- a basket line and an order that is not a course booking,
- a notification to VIAK when one is bought,
- an admin surface where a human marks it dispatched.

### What it costs instead

Delivery is at human speed. Nothing can promise a key on the payment
confirmation screen, no queued job can deliver one, and the gap between "paid"
and "has licence" is however long it takes someone at VIAK to work through their
inbox. That gap has to be modelled — an order item that is paid and not yet
fulfilled is a normal state here, not an error — and it has to be visible to the
customer, because they have paid for something they do not yet have.

It also means the dispatch step is the only thing standing between a paying
customer and silence. An email to `info@` is not a work queue. The admin needs a
list of outstanding licence orders that a person can work through and tick off,
and that list is the actual deliverable of this chunk.

## Anyone may buy — answered 2026-09-17

Students and non-students both. A licence sale does not require a course
booking and does not require ever having been a student.

This is the structural half of the answer, and it lands on chunk 03, not here:

- **`invoices.booking_id` cannot survive.** A licence-only order has no booking.
  That alone does *not* force Order/OrderItem — a polymorphic `invoiceable`
  solves it, and more cheaply. The open question is whether one checkout produces
  one invoice or several; see `03-invoices.md`.
- **A buyer is a user with no booking.** Chunk 01 ported 578 users who are all
  students. The rework now has account holders who have never attended anything —
  which touches the role pivot from chunk 02, the account pages, and whatever
  the checkout does about guests.
- **A basket can hold both.** A course and a licence in one checkout — billed on
  two different triggers, so two invoices on two different days. See below.

## A licence bills on a different trigger — belongs to chunk 03

A course invoice is raised when the **event is confirmed**, not at checkout —
mean lag 27.7 days in the live data. A booking is a commitment; until the course
has the numbers there may be nothing to charge for.

A licence has no such step. No headcount, nothing to call off, available the
moment it is paid for — so it is invoiced **at purchase**.

That means a basket holding a course and a licence necessarily produces two
invoices, on different days. Not a compromise; it falls out of the domain. It
also means `invoices.booking_id` goes (a licence invoice has no booking) while
the scalar `vat` column can survive, since each invoice still covers one billing
event. See `03-invoices.md` for the schema call and for the one question it
raises: whether VIAK orders from the reseller before or after the money arrives.

## What a licence is — answered 2026-09-17

The first answer was "the software as a shop item, that's it". Put next to the
mockups, it resolved into three decisions:

| | Decision |
|---|---|
| **Variants** | **Yes.** A product has purchasable variants — Einzelplatz / Netzwerk / Studierende — at their own prices. The "ab CHF 590.–" on the hub is the cheapest of them. |
| **Preis auf Anfrage** | **Real.** Some software cannot be bought directly at all. ~~Seven of the nine products on `Software.html` are in this state, so it is the common case, not the exception.~~ **2026-09-29:** that count came from the mockup. In the real catalogue nearly everything is sold at a price, so this is the exception. |
| **Meine Lizenzen** | **Purchase history only.** Not a licence with a life. |

### Meine Lizenzen is history — and that is the decision that shrinks this chunk

The mockup shows validity ("Gültig unbefristet", "Gültig bis 03.02.2027"), a
renewal ("Verlängert am 03.02.2026") and a per-licence "Verwalten →". **None of
that is being built.** The page lists what the customer bought and when.

This is worth stating loudly because it removes an entity. A licence is **not** a
record with an owner, a state and a lifespan — it is a line on an order that has
been fulfilled. Everything that would have followed from the other reading goes
away with it:

- no `Licence` model holding a key, a seat count and a validity window,
- nothing that has to notice an expiry, and no scheduled job to notice it with,
- no renewal flow — a renewal is just buying again,
- no "Verwalten", which would have meant either a vendor portal we do not
  integrate with or an account management surface nobody has designed.

It also means **we never hold a licence key.** VIAK forwards it from their own
mailbox; it does not pass through the system. That is one less secret to store,
and it is why the history page can only ever show a product, a variant and a date.

The cost is the customer's: a year after buying an annual licence, *Meine
Lizenzen* will still say they bought it and will not say whether it still works.
That is a fair v1 trade — the licence's real state lives with the vendor anyway —
but it is a deliberate departure from the mockup, not an oversight. **Do not
"fix" it later without asking.**

### Rentals due for renewal — built 2026-11-25

The one exception the client asked for (#83, 2026-11-25: "build the list,
maybe even with the reminder process"). It does **not** make a licence a
record: nothing about a lifespan is stored, the year is worked out from the
order ([[RentalRenewals]]).

- **Where**: *Backoffice → Bestellungen*, a fourth list, *Mietlizenzen, die
  bald auslaufen*, shut with its count. The search does not reach it.
- **What counts**: a line whose variant is a *Jahresmietlizenz*, or a line
  with no variant whose title says *miet* (the shop's old versions). Price 0
  is a demo and never counts; a cancelled order never counts.
- **When**: the order's date plus one year; listed from 60 days before to 30
  days after, soonest first. Imported shop orders count alike, so the first
  list after cutover holds the shop's rentals.
- **Renewed**: the same customer ordered the same variant (or a line of the
  same title) later, on an order not cancelled. The row goes.
- **The reminder is a button** (Marcel, 2026-11-25: option 2 of none, a
  button, automatic). *Erinnerung senden* sends [[RentalRenewalReminder]] to
  the order's customer: the line, the order, the end date and *Lizenz
  verlängern*, which opens the product's block on its licence page (the
  software list for a line without a variant).
- **The admin reads the mail before it goes, and may change it** (asked for
  2026-12-17; until then a confirm only described it). The button opens a box
  with the recipient, the subject (fixed) and **one editor holding the whole
  text** ([[RentalReminder]]), filled from `mail/licence/renewal-text`. What
  is left there, cleaned ([[MessageHtml]]), is the mail; nothing keeps it, and
  the next reminder starts from the suggestion. The editor writes paragraphs,
  bold, lists and links only, so the mail's table is now three lines and its
  button a link.
  `reminded_at` / `reminded_by` on the line; the row shows *Erinnert am … von
  …*, and *Nochmals erinnern* sends again.

### Mietlizenzen on Mein Profil — built 2026-12-03

Oliver, reviewing (2026-12-03): the customer wants to see their running
licences with an end date, each with *Verlängern* to the product in the shop.
**Still no licence record**: it is the renewal list's rule turned to one
customer (`RentalRenewals::running`). Only rentals have an end, so only they
are listed; a bought licence stays a line under *Bestellungen*.

- *Mietlizenzen*, a shut collapsible with its count before *Bestellungen*,
  only for a customer who has one (`row/rental`): the line, its order and
  date, *Gültig bis* (order date plus one year), *Verlängern*.
- Every rental still running, and one ended up to 30 days ago with an
  *Abgelaufen* badge; a renewed one gives way to its renewal; price 0 and
  cancelled orders never.
- *Verlängern* opens what the reminder mail's button opens
  (`RentalRenewals::renewUrl`): the licence page of the line's product, the
  software list for a line without a variant.
- Not on the dashboard's customer page; the office has the renewal list.

## The real catalogue — 2026-09-29

The client went through their existing shop with Claude and sent the result as a
spreadsheet (`Software_Lizenztypen_claude.xlsx`, kept outside the repo on
Marcel's desktop): one row per product, with Hersteller, Produktart (Software /
Plugin), Lizenztyp (Perpetual / Subscription), Lizenzzugriff (named / floating),
Plattform, Frontend-Sichtbarkeit, a remark and the shop URL.

### This replaces 3d-software.ch — answered 2026-09-29

**Its URLs, 2026-11-12** (the client's page tree): every path on its hosts is
one 301 to its new page ([[ShopRedirects]], `database/data/shop-redirects.json`,
built from the list by a script kept beside it in `.rework/content/3d-software/`).
A product page goes to the licence page holding its article number, resolved
on each request, else to its Angebot; categories and the old plugin tree to
the Angebot; blog posts to the Angebot they are about; start, shop and blog
to the software list; Kontakt, Beratung and Impressum to `/de/kontakt`; what
the map does not name to the software list. Maxwell deactivated (the client)
and not mapped. Checked by `port:check-shop-urls` (`Deploy.md`).

**The 24 article numbers without a product (#74), answered 2026-11-17**
(Oliver, `3d-software_alle_URLs_neu.xlsx`): none become products. The 19
he sent to their Angebot are mapped to it straight, without the `sku:`
lookup, so the check no longer lists them as misses. Four take another
product: ALL-1011 (Anima 3-year floating) goes to Chaos Anima, ALL-1001,
whose block already says *3-Jahreslizenz auf Anfrage erhältlich*; LUM-10260
to LUM-1005 (#48); `/public/Test/SW10228` to HDR-1101. Mesh2Surface and
Penguin go to the software list. The map is edited by hand since; the
script beside the list only wrote its first version.

VIAK already sells software, at **3d-software.ch**. Nothing above knew that; it
was all derived from the mockups. **The rework replaces that shop.** So the
catalogue is not a blank page to be designed, it is an existing one to be moved,
and the mockup's nine products are not the scale.

The spreadsheet has **no prices**, and the article numbers (RHN-1002, VRY-1001…)
survive only inside the shop URLs. Both were asked for on 2026-09-29, open
question 2 below. We do not scrape them from the old shop: the client owns the
numbers and should hand them over.
**2026-10-08: handed over**, net, in the updated list.

### The old shop's orders — built 2026-11-25

`php artisan port:shop` ([[PortShop]]) brings 3d-software.ch's orders and
customers over at cutover, after `port:users` (`Deploy.md`). It reads the
shop's Shopware 6.5 database through the `shop` connection (`SHOP_DB_*`).

**The right database.** The shop runs on `dsoftwa_before` on its own server
(its `.env.local.php`-style override; plain `.env` says the Shopware default
`root:root@localhost/shopware`). A database `3d-software` on db01.metanet.ch
looks like it but is a leftover: everything in it stops on 2024-02-16. Check a
dump before using it: `SELECT MAX(order_date_time) FROM \`order\`` must be
the day it was taken. Load it with `SET FOREIGN_KEY_CHECKS=0` first: one
media row in the shop's own data breaks a foreign key. Dumps go in
`.rework/` and are gitignored (`.rework/*.sql`): customer data.

**What it held on 2026-11-25:** 3,062 orders from 2020-04-29 to that day,
1,850 customer emails, 3,301 lines (2,245 on a licence in our catalogue;
the rest are old versions, Rhino 6/7 and the like, kept as sold). Rentals
(*Jahresmietlizenz*) are about half the lines since 2025, 123 customers in
the last twelve months. **The shop has no subscription**: a renewal is the
customer ordering again (168 of 346 customer-and-licence pairs did), which
is what [[#Meine Lizenzen is history]] assumes. Prices are net, one payment
and one delivery per order, no shipping.

**Decided with Marcel, 2026-11-25:**

- **Accounts merge by email**, case ignored: the VIAK account where there is
  one (its own data untouched), else a new account from the newest billing
  address, without a mail. **Shop passwords carry over** (bcrypt, as
  Laravel): 1,193 of the new accounts can log in with theirs; guests use
  *Passwort vergessen*. The address counts as verified (licences went to it).
- **The shop's number is the order number**, six digits (13101 → `013101`);
  new orders continue after the highest.
- **No invoice is raised** and nothing goes to Run My Accounts: the shop
  invoiced. The order keeps the shop's `total` (with VAT), shown where an
  invoice's total would be, and the customer's `comment` (licence keys,
  other delivery addresses turn up there), shown on the dashboard's order
  page. `shop_order_id` marks it; [[LicenceOrder::payment]] reads its
  payment from `paid_at` alone, so it is *Kostenlos* only at a total of 0.
- **The shop's states were not kept up**, so: an order older than **three
  months** counts as sent, an open payment older than **twelve months** as
  paid, both counted back from the newest order in the dump. Marcel:
  "ignore those, but to be safe create a list". Each run writes
  `storage/app/private/port/shop-orders.csv` (semicolons, BOM: opens in
  Excel) with every order where it assumed something or that stays open.
  On the 2026-11-25 dump: 505 rows; 459 assumed sent, 220 assumed paid
  (CHF 282,650, nearly all 2020 rows from the old Shopware 5 move), 17
  payments left open (CHF 60,126), 12 orders on the worklist, 4 cancelled
  orders the shop shows as paid (refund to check).
- A cancelled order comes in cancelled and unpaid, so it raises no
  *von Hand zurückzahlen*; the list names the paid ones.

Rerunnable: it deletes the orders it made and imports again; accounts it
made are matched by email next time. It refuses when an order entered here
holds a shop number. **Not run against the local database** that staging
dumps are made from: it would put real customers on staging.

### What is in it

| | |
|---|---|
| Products | **107**, in 17 groups (Rhino, V-Ray, Twinmotion, Cinema 4D, Maxwell…) |
| Manufacturers | 15 — Chaos alone has 35 products, Next Limit 19 |
| Listed in the shop | 94; the **13 hidden** ones are all EDU, lab and university seat-band licences |
| Licence type | 57 subscription, 40 perpetual, 10 none (the demos; MyArchitectAI's corrected 2026-10-08) |
| Demos | 10 |
| Updates and upgrades | 14 |

### Three levels, not two

The 2026-09-17 shape was `software` → variants. The list does not fit it. A
spreadsheet group is **not a product**: the Rhino group holds plugins by five
different makers (Bongo, VisualARQ, Lands Design, Karamba3D, Drakon), and the
client's own dropdown example splits V-Ray from V-Ray Rendernode, both in the
V-Ray group. So:

```
software            the group — Rhino, V-Ray, Maxwell…  (what courses hang off)
licence_products    V-Ray, V-Ray Render Node, Bongo 2…  manufacturer_id, slug, copy
licence_variants    Solo named / Premium floating / 5 Stück / Update…  price, term
```

**2026-10-08:** the variant loses `term` and gains `sku`, licence type, access,
platform, `note` and `listed`; see *What changes in the shape* above.

- **`software` stays the group**, so courses and licences still meet on one row,
  which was the point for the Vorhaben pages. Eight of the 17 groups already
  exist as course software (Rhinoceros, V-Ray, CINEMA 4D, Twinmotion, Corona
  Renderer, ZBrush, Enscape, Lumion); Unreal Engine, Veras, formZ, KeyShot,
  Maxwell, Anima, RealFlow, HDR Light Studio and MyArchitectAI would be new rows.
  Drakon is a course software row *and* a product in the Rhino group — fine, the
  two levels are independent.
- **The manufacturer moves to the product.** The proposal below put
  `manufacturer_id` on `software`; the Rhino group alone has five makers, so it
  cannot live there.
- **The Hersteller filter** on the hub then filters products, not software.

### ~~Variants carry a term~~

**Superseded 2026-10-08:** there is no 3-year product, only a note on the
product (#34). One select, no `term_years`. Kept for the reasoning.

The client wants the edition in one dropdown and the term (1 / 3 years) in a
second. The cheapest shape that gives that: a variant is a flat, priced row, and
has an **optional `term_years`**. The page shows the distinct editions in the
first select and the terms that edition has in the second. No general
option/combination system — a product with no terms (every perpetual licence)
simply shows one select.

16 products say "3-Jahreslizenz verfügbar" but none has a 3-year product in the
shop today. Whether its price is fixed or 3× annual is open question 3.

The render-node packs (1 / 5 / 20 Stück) are **variants**, not a quantity: each is
its own SKU at its own price.

### Things that are not variants

- **Host software.** Maxwell V5 and the RealFlow Plugin come for Rhino, Archicad,
  Cinema 4D, SketchUp… at one price. Seven hosts × node-locked / floating as
  variants would be fourteen rows with identical prices. Instead the product
  declares a list of choices and the chosen one is **frozen on the order line**,
  like the price. VIAK needs it to order the right thing from the reseller.
- **Quantity.** "Mindestens 3 Lizenzen" on the Cinema 4D and Maxon One Teams
  licences is a quantity with a minimum. `licence_orders` below had no quantity;
  it gains `quantity`, and the variant gains `min_quantity` (nullable).
- **Platform, named/floating on products that allow both, "max. 2 Computer",
  "Studio + alle Plugins".** Display information on the product. Nothing
  computes with them. **2026-10-08:** on the variant, since one product now
  mixes them.

### Hidden products

The 13 EDU and seat-band licences are in the shop and sold, but not listed. That
is not `publish = false` — an unpublished product is one nobody can buy. It needs
a separate *not listed* state. Whether a customer can reach one on the site at all
(a direct link) or VIAK only ever invoices it is open question 5; if the latter,
a hidden product is just a preset for the blank one below.

This answers half of the Bildung question: education licences are real. They
are hidden and sold on request, which is the cheap middle option that question
already proposed.

**Answered 2026-10-08 (#36): the latter.** A hidden variant is only ever picked
by an admin entering an order taken by mail or phone; the site never shows or
sells it. `listed` sits on the variant (see above).

### The blank product — wanted, 2026-10-08

The client's example: someone wants an annual licence for only a few months, VIAK
works out the price by hand and still sends a normal invoice. That is **a licence
order an admin creates**, with a free title and a free price instead of a
variant: `licence_variant_id` becomes nullable, and the order freezes a title as
it already freezes the price. It should still land on the dispatch worklist,
because VIAK still has to order it from the reseller.

Chunk 03 already allows the invoice side: `invoice_items.itemable` is nullable and
the line carries its own description.

### Catalogue admin

The client wants to create, edit and delete products themselves. Expected — the
catalogue is theirs and changes, EDU products are added on demand. A dashboard
screen, not a seeder.

### Data to fix before an import

- "TWinmotion" in three rows (Excel autocorrect).
- MyArchitectAI's demo is typed Subscription; every other demo has no type.
- MyArchitectAI (4 products) and V-Ray Render Node 20 Stück are marked visible
  but have no shop URL — new, presumably.

All three are in the 2026-09-29 questions. **Fixed by the client 2026-10-08**:
MyArchitectAI and the 20-node pack are new products. One new mismatch is open,
Lumion Pro Floating's article number (#48).

## The shape that falls out — proposed 2026-09-17

**2026-09-29:** partly superseded by *The real catalogue* above — three levels,
manufacturer on the product, a quantity and a host choice on the order. Kept as
written for the reasoning.

Small, and entirely ours. **Proposals, not decisions** — written down so the
build starts from something concrete rather than re-deriving it.

### `licence_orders` — the missing parallel to `Booking`

For a course, `Booking` is the thing that exists between checkout and invoicing:
it freezes what was sold, and the invoice arrives later when the event confirms.
A licence has no equivalent, and it needs one. The fulfilment state has to live
somewhere, and the admin worklist needs a table to query.

```
licence_orders   uuid, number, user_id
                 software_variant_id
                 price            frozen at purchase, as bookings.course_fee is
                 invoice_address  json, frozen — same reason as on bookings
                 state            AWAITING_DISPATCH | DISPATCHED
                 ordered_at, dispatched_at, dispatched_by
```

`invoice_items.itemable` then points at `Booking | LicenceOrder`, which is the
same morph pattern `course_taxonomy` already uses.

`dispatched_by` is worth having from the start: fulfilment is a person doing
something manual, and when a customer says the licence never arrived, the
question is who sent it and when.

Whether `state` gains a third value — dispatch before or after payment — was
question 2: **no** (2026-11-25). VIAK does both and decides per order, so
nothing is held back and the worklist shows each order's payment instead.

### `software` outgrows being a taxonomy

`software` is one of five identically-shaped taxonomy tables today: uuid, `json
title`, order, publish. The licence catalogue needs it to be a content entity —
slug, descriptions, SEO, a marketing page — plus **variants**:

```
software              + slug, summary, description, seo_*, manufacturer_id
software_variants     software_id, title, price NULLABLE, order, publish
```

**The nullable price is what makes "Preis auf Anfrage" work** without a second
model: a variant with a price is purchasable, a variant without one renders as an
enquiry. The hub's "ab CHF 590.–" is then `min(price)` over the priced variants.

The mockups also filter by **Hersteller** — Robert McNeel, Chaos, Epic Games,
Maxon — which is just another taxonomy, so the cheapest route is adding
`manufacturers` to the existing taxonomy migration's `TABLES` array. Identical
shape, no new pattern.

**This breaks a symmetry on purpose.** `2026_09_11_000002_create_taxonomy_tables`
deliberately built all five taxonomies from one loop because they differ only in
meaning. `software` now stops being one of the five and becomes a model with a
taxonomy-shaped past. That is the right call — it is the only one of the five
that is a thing customers buy rather than a label — but it should be a decision
rather than a drift.

The payoff is that courses and licences hang off the same `software` row, which
is exactly what the Vorhaben pages need: a curated list of courses *and* licences
for one tool, from one relation.

### The account area gates on being logged in, not on `Role::Student`

`Role::Student` is documented as "books courses". A licence-only buyer books
nothing and may well be a company. Nothing gates on the role yet, so this is a
note for when the SPA routes are built rather than a fix: *has an account* is not
one of the three capabilities, and should not be made into one.

~~The roles stay as they are.~~ **Superseded 2026-09-30**: the student role
goes and every account is a customer (`12-customers.md`). Admin and Expert
stay, so the pivot decision in `02-courses-events.md` holds.

## Open questions

**All answered 2026-10-08**; the answers and what they changed are in *The
client's answers* at the top. What is left from them is #47–49 there.

- ~~1. Is the Bildung tier in scope, with its Nachweis?~~ **No**: EDU licences
  are hidden variants, ordered by mail or phone and entered by VIAK. No proof
  flow, no enquiry variant.
- ~~2. (OQ 33) Prices and article numbers~~: delivered, net.
- ~~3. (OQ 34) The 3-year term~~: not a product, a note on the product.
- ~~4. (OQ 35) Demos~~: a free order.
- ~~5. (OQ 36) Hidden products~~: never on the site; VIAK enters the order. The
  blank line is wanted back.
- ~~6. (OQ 37) Updates and upgrades~~: variants in the dropdown, consistently.
- ~~7. (OQ 38) "Nur zusammen mit Neulizenz"~~: a note.
- ~~8. (OQ 39) Minimum and maximum quantities~~: none beyond the Teams' 3.

Not blocking:

- **Pricing rules** — none yet (asked 2026-09-17). Whether discount codes apply
  to licences, and whether students pay differently, can be decided once the
  catalogue exists.
- **Payment methods** — both software mockups advertise TWINT, credit card and
  invoice. Belongs to chunk 03.
- **Copy at launch.** The mockups are wireframes and their words are filler —
  `Twinmotion-Lizenzen.html` currently promises "Lieferung sofort per E-Mail",
  which a human-in-the-loop process cannot honour, and *Meine Lizenzen* shows
  validity we do not track. Nothing to decide, but the real copy has to say that
  a licence arrives by email once VIAK has ordered it.
- **Rhino's delivery through eLIS** (2026-12-17): whether it is automated, on
  what trigger, and who writes to the customer. `20-elis.md`, *Open
  questions*; 89 to 91 in `Open-Questions.md`.
