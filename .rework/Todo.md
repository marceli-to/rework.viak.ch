# Todo

Open items that are deliberately *not* being solved yet. Each one records enough
detail to act on without redoing the investigation.

---

## Restore the 14 events lost to two-digit years

**Decided 2026-11-25: dropped** (Open-Questions #9). `port:courses` drops the
14 by id and reports it; the record below stays for the reasoning.

### What happened

`EventStoreRequest` validated `dates.*` with `required|min:1` — a string-*length*
check, not a date check. A day typed as `25.09.25` is parsed by
`Carbon::createFromFormat('d.m.Y', …)` as **year 25**, giving a large negative
timestamp. That value wins the `min()` in `EventController::store()` that derives
`events.date`, while the row's own `event_dates` entry falls back to the form
default — which is why so many date rows read the day the event was created.

An event stored in year 25 or 26 fails every upcoming-events comparison, so it
was published and then never appeared on the site. None of the 14 took a single
booking. Entered in three sittings: 2025-06-03 (11), 2025-11-13 (1), 2025-11-21 (2).

Fixed forward on the legacy branch `fix/invoice-due-at-auto-update` (commit
`d4974ff`): `date_format:d.m.Y|after:01.01.2000`. That stops new ones. The 14
existing rows are untouched.

### Reconstruction

`events.date + 2000 years` is always **the day that was mistyped**. Any
`event_dates` row that is not the creation date is a correctly-saved other day
of the same course. The affected courses run **Thursday + Friday** (Blender,
Godot) or a **single day** (SketchUp, Twinmotion).

The first four rows are where a real date row survived, and in every one of them
it is exactly the Thursday before / Friday after the mistyped day — which is what
validates the rule for the rest.

| # | Course | Mistyped day | Wkday | Real schedule | Basis |
|---|---|---|---|---|---|
| 202 | Blender Animation | 25.09.2025 | Thu | 25.–26.09. | both rows survived |
| 207 | Blender Rendering | 27.11.2025 | Thu | 27.–28.11. | both rows survived |
| 208 | Blender Animation | 12.12.2025 | Fri | 11.–12.12. | 11.12. survived |
| 211 | Godot Einführung | 05.12.2025 | Fri | 04.–05.12. | 04.12. survived |
| 203 | Blender Modeling | 09.10.2025 | Thu | 09.–10.10. | Thu+Fri pattern |
| 204 | Godot Einführung | 18.09.2025 | Thu | 18.–19.09. | Thu+Fri pattern |
| 205 | Godot Vertiefung | 06.11.2025 | Thu | 06.–07.11. | Thu+Fri pattern |
| 209 | Blender Modeling | 18.12.2025 | Thu | 18.–19.12. | Thu+Fri pattern |
| 210 | Godot Einführung | 04.12.2025 | Thu | 04.–05.12. | Thu+Fri pattern |
| 288 | Twinmotion | 12.03.2026 | Thu | 12.03. (1 day) | course is always 1 day |
| 294 | SketchUp | 26.01.2026 | Mon | 26.01. (1 day) | course is always 1 day |

### Three that need a human, not a rule

- **210 / 211 / 212** all resolve to *Godot Einführungskurs, 4.–5. Dezember 2025*.
  Almost certainly one course entered three times while the form misbehaved,
  not three courses.
- **294 / 295** are two identical SketchUp events on 26.01.2026. Same story.
- **213** lands on a **Saturday**; Blender Modeling has only ever run Thu+Fri.
  Here the day itself looks mistyped, not just the year. Do not restore from
  the data — ask what it was meant to be, or drop it.

Best estimate: ~10 real lost course dates, ~4 duplicate attempts.

### When it gets solved

**At migration, before we go to production.** Nothing in the build depends on the
answer: all 14 are in the past, none took a booking, and none of them has ever
been visible on the site. But the final port that produces the production
database cannot ship with a silent skip in it — whatever we decide has to be
written into `port:courses` and be reproducible on the cutover run.

`port:courses` currently **skips** all 14 and reports them. The two options:

1. Drop them. They are historical, unbooked, and invisible. Cheapest, loses nothing
   a customer ever saw.
2. Restore from the table above, so the course history is complete for reporting.

Either way the port must stop skipping silently once the decision is made — an
explicit drop list or an explicit reconstruction map, not a warning on stderr
that the cutover run is free to ignore.

---

## Fix `invoices.due_at` before the data goes to production

**Decided 2026-11-25** (Open-Questions #7 and #10): the paid ones stay as they
are, the open/overdue ones get the deadline they were issued with, recomputed
by `port:invoices` with legacy's rules and checked against their PDFs.

### What happened

`2023_01_11_133351_alter_invoices_table_add_due_at.php` added `due_at` as a bare
`timestamp`. It was the first TIMESTAMP column in `invoices`, so MySQL applied its
implicit rule and attached `ON UPDATE CURRENT_TIMESTAMP`:

```sql
`due_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
```

Nothing in the Laravel code asks for it and nothing in the codebase reveals it.
**Any write to an invoice row resets its payment deadline to now.** In the
2026-09-11 dump: all **541 paid invoices** have `due_at` within two hours of
`paid_at`, and every OPEN/OVERDUE invoice claims a deadline of today — bumped
daily by whatever last touched the row, so the deadline can never actually pass.
Invoice 000552 is dated 2026-08-13, marked OVERDUE, and due today. It also means
the legacy branch's *"payment deadline 10 days before event start"* change is
being silently overwritten.

Full write-up in `03-invoices.md`.

### What the migration has to decide

1. ~~**The column itself.**~~ **Done 2026-09-17, in chunk 03.** `due_at` is a
   nullable `date`: MySQL's implicit rule only attaches to TIMESTAMP and
   DATETIME columns, so the bug is unrepresentable rather than merely fixed, and
   `tests/Feature/Invoices/InvoiceTest.php` pins it. **Still to verify on the
   cutover database**, which is the half a test cannot do.
2. **The 541 lost deadlines.** Not recoverable from the `invoices` table. The
   question is whether they matter — for dunning, for the accounting export, for
   a reprinted PDF. If they do, they may be reconstructible from the invoice PDFs
   or from Run My Accounts, which received `duedate` at creation time. That
   reconstruction is migration work and has to happen against the dump we
   actually cut over, so it needs deciding before the port is frozen.
3. **The open and overdue ones.** These are live money. Whatever `due_at` they
   carry at cutover is the day the row was last touched, which is wrong for all
   of them. Either recompute from the booking's event start (the rule the legacy
   branch was reaching for) or carry them over knowingly wrong. Pick one, in the
   port.

   `port:invoices` carries them verbatim today and reports both halves as
   findings on every run — 541 paid deadlines lost, 12 open/overdue with a
   deadline equal to their last write, oldest 000419 dated 2025-05-26 and still
   OPEN. It will keep saying so until somebody decides, which is the point.

### Available earlier, independently

On the **live** site, `ALTER TABLE invoices MODIFY due_at TIMESTAMP NULL DEFAULT
NULL;` stops the bleeding immediately. It does not recover anything already lost,
and it does not remove any of the three decisions above — but every day it waits
is another day of open invoices having their deadline bumped. Worth doing whether
or not the migration is close.

---

## `/expert/finish` is an account-takeover path — the rework must not repeat it

**Found 2026-09-18 while scoping `08-accounts.md`, and confirmed against
production.** `POST /expert/finish` is unauthenticated, takes a **user uuid from
the request body**, and sets that user's password and `email_verified_at`. The
confirmation token is checked only on the GET that renders the form, never on the
POST, and the uuid is not validated at all — no signature, no expiry, no rate
limit.

User uuids are **public**: `/de/experte/{slug}/{user:uuid}` is a public route and
the experts index links to every one of them. At least one exposed account holds
an admin role (`02-courses-events.md`, users 501 and 2).

**Not fixed on the live site** (Marcel, 2026-09-29: the live site is not
touched). The rework resolves the user **from the token**, never from the request
body, through Fortify's reset flow and signed URLs, so the path closes at
cutover. Until then it stays open on the live site.

Four related authorization gaps, none as urgent, are recorded in
`08-accounts.md`: unconfirmed email and password changes, world-readable
generated PDFs, any student reading or posting to any event's message thread, and
any expert downloading any participant list.

**One of those the rework drops at cutover by not porting it**:
`storage/app/public/files/` holds **239 loose participant-list PDFs**, 27 MB of names and contact details, written by
`DocumentController::participantsList`, recorded in no table, deleted by nothing,
and served publicly through the `public/storage` symlink. Nothing references them,
so the port leaves them behind.

## Broken on the live site, and staying so until cutover

**The live site is not fixed** (Marcel, 2026-09-29). These are recorded so the
rework does not repeat them; each goes away at cutover:

1. **`/expert/finish`**, an unauthenticated account-takeover path. See above.
2. **The 2023 participation confirmations**, 95 students with 404ing download
   links. See below.
3. **294 loose participant-list PDFs** in `storage/app/public/files/`, 27 MB of
   names and contact details served through the `public/storage` symlink and
   referenced by no database row. Not ported.

## The 2023 participation confirmations — repaired by the port, not on the live site

**Found 2026-09-18** reconciling `user_documents` against a production storage
snapshot. Both bugs are confined to 2023 `PARTICIPATION_CONFIRMATION` rows;
invoices and every later year are clean. **No files are lost** — all 1,162
documents exist on disk.

1. **271 rows have a malformed `uri`** — the separator between `files` and the
   user uuid is missing, so `/storage/filesf962c8c4-…/x.pdf` instead of
   `/storage/files/f962c8c4-…/x.pdf`. Every one resolves once the slash is put
   back. **95 students** currently have at least one download link that 404s, and
   have had since 2023.
2. **157 surplus duplicate rows** — 17 file paths carry more than one row, up to
   **37 rows for a single booking**. The 272 rows of 2023 sit on 115 real files.

Together: a student who took a course in 2023 opens *Meine Dokumente* and sees up
to 37 identical entries, none of which download.

`EventParticipationConfirmation` builds the path correctly today, so (1) is an
old defect nobody repaired the rows for. (2) is most likely the legacy `Job`
queue re-running `EventClosedStudent`, whose constructor generates the PDF and
inserts the row as a side effect.

The rework's port normalises the uri and deduplicates on the file rather than the
row (`08-accounts.md`), so this is fixed at cutover. The live site is not
repaired.

## SEO: redirects, canonical, sitemap

**Blocks the cutover, not the build.** Raised by Marcel on 2026-09-18 — the legacy
URLs are indexed and must survive. The route decision itself is in
`00-foundation.md` under *Public URLs and locale*; what follows is the cutover
work it produces.

### The live domain is `visualisierungs-akademie.ch`

Checked 2026-09-18, because the repository name is misleading. **`viak.ch` 301s to
`visualisierungs-akademie.ch`**, which is the canonical host and the one that is
indexed. Every redirect, canonical tag and sitemap entry below targets that host,
and the `viak.ch` 301 has to keep working.

Three things confirmed on production at the same time:

- `/` and `/de` **both return 200** with an identical `<title>` and no canonical
  tag — the duplicate content is live, not theoretical.
- `/kurse` (unprefixed) returns **404**, so the `/de/` prefix is not optional.
- `/de/kurs/{slug}/{uuid}` is the real detail URL, as linked from `/de/kurse`.

One thing that makes the redirect cheap, from `01-schema.md`: **legacy uuids are
carried across rather than regenerated**, so the 301 can resolve the old URL by
its uuid and look up the current slug.

### The redirect map

**Checked 2026-10-21, and now a command: `port:check-urls`** (`Deploy.md`, the
cutover). It builds every URL legacy answers from the legacy database (the
fixed pages and portal paths, all 41 courses, every listed expert, the PDFs
under `/media/downloads`, ported images, an old card-payment link) and
follows each one on the rework. All land on a page, by 301 or directly,
with three exceptions. Two were found and fixed. One is expected:

- **Legacy's two privacy-policy PDFs** (the registration form linked the 2023
  one) 404'd. They now 301 to `/de/kontakt`, where the policy is.
- **`/robots.txt` and `/favicon.ico` answer 404 under Herd** with the file's
  own body. Herd's quirk: `php artisan serve` gives 200. Check them on the
  real server.
- **The 9 unpublished courses 404**, where legacy's `show` serves any course,
  published or not. Nothing links to them, so this is reported, not fixed.

The table below is the sketch from 2026-09-18. One row is out of date: experts
kept legacy's `/de/experte/{slug}/{uuid}` (`SiteUrl::expert`).

About **60 URLs**, which is the good news — 41 courses, ~17 experts with bios, and
a handful of fixed pages. Not thousands.

| From (legacy, indexed) | To |
|---|---|
| `/de/kurs/{slug}/{uuid}` | `/de/kurs/{slug}` — 301 |
| `/de/experte/{slug}/{uuid}` | `/de/experte/{slug}` — 301 |
| `/` | `/de` — canonical, not a redirect |

Everything else (`/de/kurse`, `/de/kontakt`, `/de/experten`,
`/de/individualschulungen`) is preserved as-is and needs nothing.

**Built 2026-10-29** (`14-angebote.md`, *The nav, the URLs*):
the courses move under Angebote. Each a single 301, straight to the target:

| From | To |
|---|---|
| `/de/kurse` | `/de/angebote/kurse` |
| `/de/kurs/{slug}` | `/de/angebote/kurse/{slug}` |
| `/de/kurs/{slug}/{uuid}` | `/de/angebote/kurse/{slug}`, not through `/de/kurs/{slug}` |

`port:check-urls` now **fails a URL that needs more than one redirect** (a
portal page may add the login's own). On the dev copy every course lands in
one hop; the only failures are Herd's `robots.txt` and `favicon.ico`. The
prototype's `/de/software` and `/de/software/{slug}` 301 too, to
`/de/angebote/software` and `/de/angebote/{slug}`.

The uuid form must keep resolving after cutover, so the redirect reads the uuid
and looks up the current slug rather than pattern-matching. Note the legacy quirk
it retires: the uuid resolves and the slug is *ignored*, so
`/de/kurs/anything/{uuid}` renders the course today.

### Three gaps legacy has and the rework should not

Measured on the legacy tree 2026-09-18. None is expensive, and all three are
easier to do while the templates are being rebuilt than afterwards.

1. **No canonical tag anywhere** in `resources/views/web/partials/head.blade.php`.
   `/` and `/de` both serve the homepage with nothing distinguishing them —
   duplicate content on the live site right now.
2. **No `hreflang`.** Costs nothing to emit and matters the day EN ships.
3. **No sitemap.** `public/robots.txt` is `User-agent: *` + `Disallow:` and
   nothing else.

**All three done in the rework (2026-09-29).** Canonical and `hreflang` are in
`components/layout/site.blade.php`. The sitemap is `/sitemap.xml`
([[SitemapController]]): the fixed pages, each published course by its slug,
each listed expert, on the canonical host, 46 URLs against the local port.
`robots.txt` names it. `SitemapTest` opens every URL in it and checks that the
page calls exactly that URL canonical. Left for cutover: submitting it in
Search Console (`Deploy.md`, step 6, since 2026-12-15).

**2026-12-15, branch `seo-geo`:** the check before go-live
(`09-public-site.md`, *SEO and GEO*). Shop URLs by article number, unlisted
experts 301 to Über uns, the *Was ist …?* pages in the sitemap, JSON-LD on
every public page. Copy is Oliver's (`Open-Questions.md` #84, #85).

**2026-12-16, after the audit on production** (`09-public-site.md`, *The audit
after the switch*): `/de/de/…` 301s, the `auth` screens are `noindex`,
`/de/angebote` is in the sitemap, descriptions are one line of 160. Open:

- [ ] Nine course texts link legacy's `/de/kurs/{slug}/{uuid}`:
      `content:relink` is built, it runs on production after the deploy
      (`Deploy.md`, step 6).
- [x] Course and Angebot cards: `alt` from the title where the image has none
      (661 of 737 images empty).
- [ ] Alt texts for the 73 public pictures, `database/data/media-alts.json`:
      `media:import-alts --write` on production after the deploy
      (`Deploy.md`, step 6). Oliver may want to read the file first.
- [ ] Measure Core Web Vitals on production (PageSpeed quota).

One unrelated thing worth doing at the same time, already noted in
`00-foundation.md`: `head.blade.php` loads a second Typekit kit, `kcs4ept`
(*neuzeit-grotesk*), referenced by no stylesheet. It is a dead render-blocking
request on every page of the live site.

## Before go-live: two upload checks on the production host

Both come from the expert portal's upload forms ([[09-public-site]]).

- **PHP's `upload_max_filesize` and `post_max_size`** have to allow the 32 MB per
  file that `UploadEventMediaRequest` promises, times up to ten files. If PHP's
  limit is lower, the upload fails before validation runs.
- **Upload one old `.doc` and one `.xls`** and check that they pass.
  `DocumentTypes` checks the type libmagic detects from the content, and
  libmagic versions differ on old Office files. Both passed on macOS on
  2026-09-23.

## With the admin dashboard's event screens: refuse deleting a booked event

**Do this when the dashboard's event form gets its delete button.** Found
2026-09-24 while scoping `10-mail.md`.

Legacy only lets an admin delete an event that nobody is booked on. The event
form (`../viak.ch/resources/js/vue/backend/dashboard/views/course/event/Form.vue:212`)
hides *Löschen* and shows *"Diese Veranstaltung kann nicht gelöscht werden, da
N Buchung(en) vorhanden sind"* when the event has active bookings
(`Event::bookings()` is `notFlagged('isCancelled')`), and past events show no
delete at all (`v-if="!data.is_past"`). Because of that, deleting never needs a
mail: an event with people on it has to be cancelled, and cancelling is what
tells them.

**The gap is on the server, in both apps:**

- **Legacy:** `Api/Dashboard/EventController::destroy()` detaches the experts
  and deletes, without checking anything. The rule only exists in the Vue
  template.
- **Rework:** `Api/EventController::destroy` checks only `EventPolicy::delete`,
  which is `isAdmin()`. No rework screen calls it yet, but the route is live,
  so a direct API call deletes an event people are booked on.

**What to build:**

- Refuse the delete on the server while the event has active bookings, and for
  past events. A policy `Response::deny()` with legacy's wording, so the
  dashboard can show the server's reason.
- Show the same message on the dashboard's event form in place of the button,
  linking to the bookings.
- Tests: refused with an active booking, allowed once every booking is
  cancelled, refused for a past event.

## ~~Kontakt and Firmenschulung: a refused form lands at the top of the page~~

**Done 2026-10-07** (Marcel's go): `SendContactMessageRequest` and
`SendTrainingEnquiryRequest` override `getRedirectUrl()` as the newsletter's
request does, so a refused form goes back to `#nachricht` / `#anfrage` with
its errors in view. Found the same day while building the newsletter form: a
failed validation redirected *back*, and the browser's referrer carries no
fragment.

## Other open questions

**Live questions now live in `Open-Questions.md`** — what is still unanswered,
who owes each answer, and what it holds up. What follows is the record of how
things were settled, kept so that no answer has to be re-derived, plus the few
items that are ours rather than the client's.

- ~~VAT on software licences~~ — **answered 2026-09-14**: 8.1 % added to the net
  price, **rounded to the centime** (not the legacy 0.05), and it posts to Run My
  Accounts exactly like a course. Courses stay VAT-exempt. Chunk 03 is unblocked.
  One standing constraint, not a question: the Run My Accounts client stays
  **mocked until cutover** — nothing posts to the client's live accounting from a
  prototype. See `03-invoices.md`.
- ~~Licence fulfilment: manual dispatch or reseller API?~~ — **answered
  2026-09-17: manual, and there is no API.** The customer orders and pays, VIAK
  gets an email, a human orders from the reseller and forwards the licence on.
  Nothing to integrate. Two consequences: *paid but not yet fulfilled* is a normal
  order state that the customer has to be able to see, and the admin needs a
  worklist of outstanding licence orders — an email to `info@` is not a work
  queue. See `05-licences.md`.
- ~~The licence catalogue, #1 and #33–39~~ — **answered 2026-10-08** with an
  updated list: prices (net) and article numbers on all 107 rows; no 3-year
  product, a note instead; a demo is a free order; hidden products are never
  ordered on the site, VIAK enters them, and wants the blank line back; updates
  are variants in the dropdown; "nur zusammen mit Neulizenz" is a note; no
  further quantity limits. So no Bildung tier either. Left: #47–49. See
  `05-licences.md`, *The client's answers*.
- ~~May a non-student buy a licence?~~ — **answered 2026-09-17: yes, anyone.**
  A licence-only order has no booking, so `invoices.booking_id` goes. A
  polymorphic `invoiceable` is enough for that on its own.
- ~~One checkout: one invoice or several?~~ — **answered 2026-09-17: several,
  and it is not negotiable.** Invoices are raised when a course is **confirmed**,
  not at checkout, because a booking does not mean the course will run. Measured:
  430 of 539 invoices are dated after their booking, mean lag 27.7 days, max 209;
  one customer booked two courses the same day and was invoiced 27 days apart. A
  combined invoice would have to be credited when one course is cancelled. A
  licence has no confirmation step and bills at purchase, so a mixed basket
  produces two invoices on two different days by construction.
- ~~Should an invoice have line items?~~ — **decided 2026-09-17: yes.** An
  invoice is a header plus lines and covers what became billable at the same
  moment, so a course and its laptop rental become one invoice instead of two
  bills. VAT moves to the line. **The port merges nothing:** all 561 legacy
  invoices become one-line invoices, the 29 rentals stay separate documents
  (their PDFs and numbers are already with customers, and reconciliation is
  row-by-row), and nothing is recomputed. See `03-invoices.md`.
- ~~Is the cancellation penalty enforced automatically?~~ — **answered
  2026-09-17: yes, and it stays that way.** The rule fires on cancellation; if
  VIAK then cancels the invoice, that is their decision. The data backs it: all
  14 qualifying cancellations were handled correctly — 10 raised a penalty
  invoice at the right rate, 4 were already paid in full in the 100 % window — and
  2 of the 10 were later waived by hand. One thing owed: legacy records a waiver
  as `status = CANCELLED` with a **null** `cancel_reason`, so the rework adds a
  third `CancellationReason` for a deliberate waiver. See `06-bookings.md`.

- ~~Does a discount code discount the order, or each course in it?~~ —
  **answered 2026-09-17: the order.** Legacy promised one and charged the other:
  the basket screen took a fixed CHF 50 off the total, `Booking::create()` took
  CHF 50 off each course. Three baskets, CHF 80 given away. Two consequences, both
  in `06-bookings.md`: a completed checkout becomes a **row** so the discount has
  something to be level with (not an invoicing entity — chunk 03's rejection of
  Order/OrderItem stands), and the discount is **drawn down** by each invoice as
  it is raised, capped at that invoice's net, rather than split proportionally at
  checkout. Draw-down strands nothing on a course that never runs, never edits a
  raised invoice, and makes the −149.00 invoice unrepresentable. Percentage codes
  are unaffected.

- ~~A student who has already paid cancels inside the 50 % window~~ — **answered
  2026-09-17: VIAK corrects it by hand.** No credit-note flow is built. It has
  never occurred in 710 bookings: all four already-paid late cancellations sat in
  the 100 % window, where the full fee was owed anyway. The one thing to keep in
  view is that a correction made *entirely outside* the rework leaves the invoice
  here reading PAID at the full amount, which then disagrees with Run My
  Accounts; cancelling the invoice with a reason and replacing it — the same
  affordance the penalty waiver needs — avoids that for free.
- ~~Are bookmarks worth porting?~~ — **answered 2026-09-17: keep them.** 17 rows
  across the life of the site, so the answer sets the budget rather than the
  question: two model methods on `User` over the existing pivot, two routes, the
  star on a course card, and no place in the SPA's primary navigation.

- **Licence dispatch: before or after payment?** Invoice payment is offered and
  fulfilment is a human forwarding a key. Dispatch first risks handing over a key
  that is never paid for; dispatch second makes the customer wait an invoice cycle.
  Decides whether fulfilment hangs off *paid* or off *ordered*. Client question.
  **Answered 2026-11-25: both, per order.** Fulfilment hangs off *ordered*;
  the worklist shows payment (#2).
- ~~What a licence actually is~~ — **answered 2026-09-17.** Products have
  **variants** (Einzelplatz / Netzwerk / Studierende) at their own prices; some
  software is **not directly purchasable** — "Preis auf Anfrage" is real and is
  the majority case, so a variant's price is nullable and a priceless variant
  renders as an enquiry; and *Meine Lizenzen* is **purchase history only**. That
  last one removes an entity: no licence record with a validity, no expiry to
  notice, no renewal flow, no "Verwalten", and no licence key stored anywhere —
  VIAK forwards it from their own mailbox. A deliberate departure from the
  mockup; see `05-licences.md` before anyone "fixes" it.
- **Is the Bildung tier in scope, with its Nachweis?** *The one licence question
  still open.* CHF 145/Jahr behind "Nachweis nötig", CTA "Nachweis einreichen" —
  an upload, a human review and an approval before the basket. Build it, treat
  Bildung as an enquiry variant (cheap, probably right for v1), or drop the tier.
  Gates a corner of chunk 05, not the chunk.
- **Licence copy at launch** — the mockups are wireframes and their wording is
  filler, so nothing to decide, but the real copy cannot repeat
  `Twinmotion-Lizenzen.html`'s "Lieferung sofort per E-Mail" (delivery is a human
  at VIAK) or *Meine Lizenzen*'s validity dates (we do not track them).
- **Licence pricing rules** — none yet (asked 2026-09-17). Whether discount codes
  apply to licences, and whether students pay a different price, stay open. Not
  blocking: decide after the shape is settled.
- **Historical invoice due dates** — recoverable from Run My Accounts? Folded
  into the `due_at` migration section above; only matters if dunning or the
  accounting export needs them.
- ~~Roles as a single enum column~~ — **resolved 2026-09-11**: reverted to a pivot.
  The hierarchy would have dropped the two top-listed public experts, who are
  Admin + Expert. See `02-courses-events.md`.
- ~~Poppins vs Effra~~ — **resolved 2026-09-11**: staying with Effra (Typekit
  `bmx5jih`).
- **Legacy quick win:** `head.blade.php` loads Typekit kit `kcs4ept`
  (neuzeit-grotesk), which no stylesheet references — a dead render-blocking
  request on every page. The rework does not load it; the live site keeps it.
- **Legacy bug: the app cannot run `config:cache`.** 53 runtime `env()` calls in
  `app/` and `routes/`. Every one of the 24 mailables does
  `->from(env('MAIL_FROM_ADDRESS'), env('APP_NAME'))`; `Tasks/Job`,
  `Tasks/ObserveEventState` and `Facades/ParticipantsChange` read `env('MAIL_TO')`
  for the admin recipient; `Facades/NewsletterSubscriber` reads
  `env('MAILCHIMP_TAGS')`. Cache the config on the live site and mail goes out
  from a null address, to a null admin. Nothing to fix urgently — it works because
  the config is never cached — but nobody should "optimise" that deploy without
  moving these to `config()` first. The rework bans `env()` outside `config/`; see
  `00-foundation.md`. **In the rework: done 2026-09-29** (`config('mail.admin')`,
  and a test enforcing the ban); the legacy tree still has all 53.
- **Legacy bug: the cancel-or-confirm reminder misses a day whenever the
  scheduler does.** `Tasks/ObserveEventState` matches
  `where('date', now()->addDays(10))` — an exact day. One missed minute-run on the
  wrong day and those events never get their reminder, because nothing asks
  whether the threshold has been passed. Same shape in
  `Facades/ParticipantsChange`, which notifies only on `== $max` / `== $min` /
  `== $min - 1`, so two bookings in one cycle step over the count and the
  notification is lost. The rework compares with `>=` / `<=` and guards with a
  flag. See **Notify on crossing, not on equality** in `00-foundation.md`.
- **Legacy oddity worth a look:** `Providers/EventServiceProvider` maps
  `Registered::class` in `$listen` without importing it, so it resolves to
  `App\Providers\Registered` — a class that does not exist, making the
  `SendEmailVerificationNotification` mapping dead. Auto-discovery of
  `App\Listeners` covers everything else, so nothing visibly broke; worth
  checking whether email verification on registration was ever meant to work.
- **Production PHP version** — the rework is pinned to 8.3. Raise it if production
  runs 8.4.
- ~~English on the public site~~ — **answered 2026-09-16: not in this rework.**
  The admin edits DE only; the data model stays translatable so the decision can
  be reversed cheaply. See `04-content.md`.
- ~~**Will EN ever be implemented?**~~ **Answered 2026-11-25 (client meeting):
  not in the foreseeable future, code and URL structure kept intact.** Not a
  never, so the translatable columns and the `{de, en}` Resource maps stay.
- ~~Does the client want to build pages we have not designed?~~ —
  **answered 2026-09-16: no.** The no-Statamic decision in `04-content.md` is
  settled rather than assumed.
- ~~Firmenkurse: participants, price, invoices, enquiry (#60–63)~~ —
  **answered 2026-10-26 (Marcel), all the small way**: a number, free lines,
  one invoice, the enquiry stays a mail. See `16-firmenkurse.md`.
- ~~Who may pay licences by invoice (#58)?~~ — **answered 2026-10-26 (Marcel):
  the customer chooses at checkout.** The path was already built behind a
  switch; the switch went and the choice is on the payment step. See
  `13-checkout.md`, *The path, built*.
- ~~The courses that fit no category (#66)~~ — **answered 2026-11-03 (client):
  they do not continue.** VIAK sets the 8 unpublished itself; *Weitere* empties
  and goes with no code change. See `14-angebote.md`, *The categories*.
- ~~The Rhino plugins: own Angebote or under Rhinoceros (#67)?~~ — **answered
  2026-11-03 (client): under Rhinoceros, tagged *Plugin*.** Built the same
  day: *Kurse · Lizenzen · Plugins* on the Angebot, the tag on the Software
  list's tile. Which other products are plugins is #68. See `14-angebote.md`,
  *Plugins*.
- ~~Plugins, the licence page, topic Angebote (#68, #71–73)~~ — **answered
  2026-11-12 (Oliver), with a reworked software list**: plugins become
  Angebote of their own with optional host programs (undoing #67's build), a
  licence page per Angebot with a block per licence, topic Angebote tagged
  *Kurs*, Maxon One on its own, Photoshop stays, Maxwell is deleted, DaVinci
  goes with its course. Questions left: #75–79. See `14-angebote.md`, *The
  answers of 2026-11-12*.

---

## ~~Rental capacity was flattened to a yes/no in the port~~

**Fixed 2026-09-24** — `06-bookings.md`, *Laptops are counted*. The column is a
count again, the port carries it, and `Event::rentalsLeft()` is enforced at
every sale. Kept below as found.

**Found 2026-09-24, building the dashboard's course list. A defect in built
code (chunk 06), not a dashboard question.**

Legacy's `events.rentals_available` is a **count of laptops**: 0 on 236 dates,
1 on 17, 2 on 78, 3 on 29. Legacy offers a rental only while fewer than that
many are booked (`Event::getHasRentalsAvailableAttribute()`), and its dashboard
shows *0 / 2 Mietcomputer*.

The rework's column is a `boolean`, and `PortCourses` writes
`(bool) $row->rentals_available` — so 1, 2 and 3 all became `true`.
`PriceBasket`, `CreateBookingForUser` and `SetRental` then offer a rental on any
date that has one **with no limit**: a room with two laptops can be booked for
five.

The fix: the column back to an unsigned small integer, the port carrying the
number, and one `Event::rentalsLeft()` that the three actions and the basket's
rental dialog ask. The dashboard rows then show *x / y* as legacy does; until
then they show how many are booked.

## Before cutover

The steps themselves are in `Deploy.md`; this list is what is still to build or decide.

- ~~**Rebuild the invoice card-payment page, or drop its button**~~ **Built 2026-10-20** (`13-checkout.md`; production needs the Stripe keys and webhook) (Marcel,
  2026-09-29: *"make sure to not forget this one"*). Legacy's
  `/de/zahlung/rechnung/{uuid}` is a Stripe checkout session
  (`PaymentController`). The course confirmation mail already carries the
  *Zahlung per Kreditkarte* button ([[SiteUrl::invoicePayment]]); the URL serves
  a placeholder page (`site/payment/placeholder.blade.php`). `Open-Questions.md`
  #28 asks whether card payment is still wanted. **Waits for the licence work
  (chunk 05)** and is designed with it: card payment will probably look
  different once software is sold (Marcel, 2026-09-29). **The two *invoice paid*
  mails come with it**: legacy sends them only after a card payment
  (`10-mail.md`).

---

## A product note on a free demo licence (seen 2026-11-26)

On staging's Enscape licence page (`/de/angebote/software/enscape`) every
licence block ends with *3-Jahreslizenz auf Anfrage erhältlich*, the free
**Enscape Demoversion** included, where it makes no sense. The note looks like
it is the product's, shown under each of its licences, rather than a note per
licence ([[05-licences]], `card/licence-block`). Not looked into: decide
whether the note belongs on the licence (and move it there for the paid ones)
or the block should skip it for a price of 0. Raised by Marcel's screenshot
the same day the Systemvoraussetzungen went in.
