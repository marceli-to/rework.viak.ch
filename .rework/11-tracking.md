# 11 — Tracking and attribution (not yet built)

Where a customer came from, recorded well enough that VIAK can say what its ad
spend brings in.

## Status

**2026-12-17: what comes next is planned in `19-conversion-tracking.md`**: the
container, both Ads accounts and GA4 as measured that day, the soft
conversions, and the work in order. One thing below is out of date since: the
container's Ads conversion no longer fires on any form submit but on the
confirmation page's URL, still at a flat CHF 100.

**2026-12-18: a review of step 1's banner is noted there too** (*The banner
and the Datenschutzerklärung*): the bar's sentence, a permanent link to the
policy and the settings, and the map and the fonts loading unasked, which
step 1 left open. Not built.

**Step 1 built 2026-10-20** (*Step 1 as built*, below): GTM and the cookie
banner come across, with findings 2, 4 and 5 fixed. Steps 2 to 5 wait on #29 to
#32. **Step 2's `purchase` event worked out 2026-11-02 and deliberately not
built yet** (*Step 2 worked out*, below): without it Ads still counts every
form as a CHF 100 conversion after cutover, a booking among them.
**2026-11-26 (Marcel): step 5 dropped as planned.** Google's own reports answer
*woher kommen die Kunden* once step 2 sends `purchase` with its value; a report
of our own adds only the buyers GA4 never sees and the *aufmerksam* answers,
which does not justify a screen at VIAK's size. Next in tracking: **step 2,
then step 3** (cheap, and attribution not recorded from go-live is lost); in
place of step 5 a small count of the *aufmerksam* answers in the dashboard
(*Step 5*, below), **built 2026-12-14** (Oliver asked for it). **Scoped 2026-09-29** from the client's input (below) and a read of
what the live site sends today. Nothing in the rework tracks anything yet, and
**that is a parity gap**, not a neutral starting point: the live site runs a
Google Tag Manager container and a cookie banner, and the rework's layout
carries neither. Cutting over as things stand would switch VIAK's analytics and
ads measurement off.

## What the client asked for

> Was wir unbedingt machen & einrichten müssen, ist ein genaues Tracking der
> Kunden. Ich muss in Zukunft auswerten können, woher die Kunden kommen um
> Conversions zu tracken. Für das würde ich gerne 2 Wege implementieren:
> Automatisch mit Analytics und z. B. dem Meta Pixel für Meta Ads (gleiches dann
> für Google Ads, ChatGPT Ads etc.)
> Manueller Prozess: Im Buchungs-/Kaufprozess ein Popup "Wie wurdest du auf uns
> aufmerksam?" Mit einigen Optionen, die manuell vom Kunden geklickt werden
> können
> Aktuell geben wir einiges an Werbegeld aus, aber ich kann nicht nachvollziehen,
> was wirklich wie viel bringt.

Two ways, then: **automatic** (analytics and ad pixels) and **self-reported**
(a question in the checkout). They answer different things and both are worth
having: pixels see the click but lose everyone who declines cookies or blocks
scripts; the question reaches every buyer but only as well as people remember.

## What the live site does today (measured 2026-09-29)

Read from `../viak.ch/resources/views/web/partials/footer.blade.php`,
`../viak.ch/public/assets/cookieconsent/cookieconsent-init.js`, and the public
container itself (`https://www.googletagmanager.com/gtm.js?id=GTM-M3L7WVP`, which
anyone can download; the tag list below is read out of it).

**The page.** Production-only (`@production`): a Consent Mode default of
`ad_storage` and `analytics_storage` both `denied`, the GTM snippet for
`GTM-M3L7WVP`, and four `type="text/plain"` scripts that orestbida's
cookieconsent v3 unlocks per category to flip consent to `granted`.

**The container** holds fifteen tags:

| Tag | Fires on | Notes |
|---|---|---|
| Google tag, GA4 `G-KS5702S844` | every page | consent-aware (built-in) |
| Conversion linker | every page | keeps the `gclid` |
| Google Ads remarketing (`940420705`) | every page | |
| **Google Ads conversion** (`940420705` / `Aa4HCPPes78CEOHctsAD`), value **CHF 100 fixed** | **any form submit** | see finding 1 |
| GA4 event `Course_Form_Sent` | any form submit | same trigger |
| Universal Analytics `UA-83757430-1`, three tags | page / form / click | UA stopped processing in 2024; dead weight |
| GA4 events `klick_email_adresse`, `klick_telefonnummer` | `mailto:` / `tel:` clicks | |
| GA4 event `min_3_pages` | page view, > 3 pages in session | |
| **Meta pixel** `1348356603888166`, `PageView` only | every page | **Custom HTML**, see finding 3 |

### Findings

These explain most of *"ich kann nicht nachvollziehen, was wirklich wie viel
bringt"*. None is a code bug in legacy's PHP; they are container and banner
configuration.

1. **A booking is never counted as a conversion.** The Ads conversion fires on
   GTM's *form submit* trigger. Legacy's checkout completes with an
   `axios.post` from a button in `checkout/views/Summary.vue`, with no `<form>`
   around it, so the actual purchase fires nothing. What *does* fire it:
   login, registration, the newsletter box, password reset, the contact form.
   Each counts as CHF 100 regardless of what, if anything, was bought.
2. **`ad_storage` can never be granted.** The page unlocks the `ads` category,
   but `cookieconsent-init.js` defines only `necessary`, `analytics` and
   `functionality`. There is no switch a visitor could flip. Google Ads runs
   cookieless for everyone, including people who clicked *Akzeptieren*.
3. **The Meta pixel ignores the banner.** Custom HTML tags are not
   consent-aware, and this one has no consent condition on it, so it loads on
   every page view before and regardless of any choice. It also only sends
   `PageView`: Meta has no purchase or lead event to optimise ads against.
4. **Consent Mode is v1.** Only `ad_storage` and `analytics_storage`; Google's
   EU user consent policy (EEA, UK and Switzerland) has required
   `ad_user_data` and `ad_personalization` as well since March 2024, without
   which conversion and remarketing features for those users degrade.
5. **Small leftovers in the banner**: the *Kontakt* link points to
   `chamgroup.ch`, the privacy link to a February 2023 PDF, and one section
   links `href="#"`.

**The live site is not fixed.** These findings are what the rework must not
carry across; they are fixed in the rework and at cutover, nowhere else. The
client should still hear them, because they explain why the ad numbers VIAK is
looking at today do not add up.

## What to build

### Principle: GTM stays the door, the app supplies the facts

The client wants Meta, Google Ads, "ChatGPT Ads etc." Each network adding its
own snippet to the Blade layout means a deploy per network. Instead, **GTM stays
the single entry point** (the existing container, so history and the Ads link
survive) and the application's job is to (a) ask for consent properly and
(b) push well-formed events into `dataLayer` at the moments that matter. Whoever
runs the ads then wires networks to those events in GTM without touching code.

### Step 1 — Parity: GTM and the banner come across (before cutover)

- A `x-tracking.head` component in the site layout, production-only as legacy
  has it, container id from `config('services.gtm.id')` (`GTM_ID`), not
  hard-coded. Nothing in the dashboard layout.
- The cookie banner, as Consent Mode **v2**: default all four signals `denied`,
  categories `necessary`, `analytics`, `marketing`. `marketing` grants
  `ad_storage`, `ad_user_data`, `ad_personalization`. Fixes findings 2 and 4.
- Styled to the site. The banner is new-ish UI, but it exists on the live site
  today, so parity applies: measure it there first.
- The Google map and the Elfsight widgets are third-party loads on page view;
  whether they wait for consent is the question already open under #18 and in
  `x-ui.map`. Settle it here, once, for all of them. **Settled 2026-12-18**:
  the widgets are gone (#18), the map asks Google on a click
  (`19-conversion-tracking.md`, *The banner and the Datenschutzerklärung*).

### Step 1 as built — 2026-10-20

- `x-tracking.head` in the site layout's `<head>` (not the dashboard's):
  `dataLayer` and `gtag`, Consent Mode v2 with all four signals `denied` and
  `wait_for_update: 500`, then the container from `GTM_ID`, **in production
  only and only when set**. `x-tracking.body` carries the `<noscript>`.
- The banner is `vanilla-cookieconsent` 3.1 from npm, the library legacy
  vendored (`site/components/cookie-consent.js`): legacy's cookie name
  `viak_cookie_consent`, its bar and box layouts and its wording, plus a
  **Marketing** category and an *Einstellungen* button on the bar (legacy's
  bar had only *Akzeptieren* / *Ablehnen*, so the categories were never
  reachable). `onConsent` / `onChange` send `gtag('consent', 'update')` and
  push `consent_update`; `onConsent` runs on every page load once a choice
  exists, so tags see it before they fire.
- Links: *Datenschutzerklärung* and *Kontakt* go to `/de/kontakt`, where the
  policy is (legacy linked a 2023 PDF, `#` and `chamgroup.ch`). Section 8.1 of
  the policy has *Cookie-Einstellungen ändern*, which reopens the box.
- Styled in `resources/css/cookie-consent.css` after legacy's overrides:
  Effra, teal title, the site's square teal buttons going black on hover,
  greys from the palette.
- **The bar redesigned, 2026-10-21** (Marcel's call, not parity): one row in
  the page column, text left, then *Einstellungen* as a link, *Ablehnen* as the
  outline button and *Akzeptieren* as the one solid button, both the same size
  so refusing stays as easy as accepting. *Datenschutzerklärung* moved into the
  text and the centred footer row went. In the box: a 20/24px title, and the
  close cross and category chevrons black on no background.
- **The box redesigned after SRF's, 2026-10-29** (Marcel's call, from
  srf.ch's consent screens): each category a white card, the library's
  collapsible kept (Marcel: no workaround to hold the text open), with the
  chevron moved beside the toggle on the right; short texts that name Google
  Analytics, Google Ads and Meta and that data may go to the USA;
  *Weitere Informationen* dropped, the privacy link once in the intro; three
  equal buttons under a rule, *Alle akzeptieren*, *Nur notwendige* (was *Alle
  ablehnen*; the necessary ones are never off), *Auswahl speichern*. SRF's
  first layer was **not** taken: it is a centred modal that blocks the page
  and offers no refusal without a second click, so the bar with *Ablehnen*
  stays. Its *Zwecke/Services* tabs were not taken either: they suit dozens of
  services, not three.
- **Shown in every environment**, so the client sees it on the prototype; only
  GTM is production-only. Confirmed 2026-10-21 (Marcel).
- **The copy says *du***, as the site does (Marcel, 2026-10-21); legacy's
  banner said *Sie*. The Marketing category's text is new, the rest is
  legacy's turned to *du*. A *Sie* left in it means the cookies. The library hides itself from bots (headless
  browsers included), which is right for search engines; a Playwright check
  has to mask `navigator.webdriver`.
- Finding 3 (Meta ignores consent) is fixed in the container, by whoever
  holds it: the tag needs a consent requirement or Meta's template.

### Step 2 — Events in `dataLayer`

GA4's recommended e-commerce names, because GA4, Google Ads and Meta's GTM
templates all understand them without mapping:

| Event | Where | Payload |
|---|---|---|
| `view_item` | course page | course id, title, category, price |
| `add_to_cart` | *Buchen* confirmed | event id, course, price, laptop yes/no |
| `begin_checkout` | basket → address | items, value |
| `purchase` | confirmation page, **once** | `transaction_id` = checkout uuid, `value` = net after discount, excl. VAT, `currency` = `CHF`, items |
| `sign_up` | registration completed | none |
| `generate_lead` | Kontakt / Firmenschulung sent (phase two, #24) | form name |

`purchase` is the one that matters. It is pushed server-rendered on the
confirmation page from the stored `Checkout`, flashed once, so a reload does
not count a second sale. The value is the checkout's own number, which is what
Ads and Meta should be optimising against instead of a flat CHF 100 (courses
are VAT-exempt, a laptop is not; see VAT rules in `03-invoices.md`, so *net*
is the comparable figure).

Then in GTM, not in code: the Ads conversion moves from *form submit* to the
`purchase` event with dynamic value, the Meta pixel moves to Meta's consent-aware
template and gets `Purchase`, the UA tags go. **Whoever holds the GTM account
does this**; see questions.

The live site and the rework share one container, and a published change
applies to both at once. So the new setup is prepared in a separate workspace
(or a GTM environment pointed at the rework's staging host) and **published at
cutover**, not before; the live site keeps running on today's version untouched.

### Step 2 worked out, 2026-11-02: not built now, not to be forgotten

**The trigger.** Marcel and VIAK had a call with Google Tag Manager support on
2026-11-02 about conversions not adding up. Tag Assistant on the live site
showed `ad_storage` and `analytics_storage` still **denied** when the
container loaded (`ad_user_data` and `ad_personalization` showing *Gewährt*
without ever having a default, which is finding 4). Support's advice: the
banner has to set `ad_storage` and `analytics_storage` to granted when a
visitor accepts. On the live site it never can (finding 2). **The rework
already does this** (step 1 as built: `onConsent` / `onChange` in
`site/components/cookie-consent.js`, defaults in `tracking/head.blade.php`).
**Checked 2026-11-02 on staging** (headless Chromium, `window.dataLayer`,
which exists without GTM): on load `consent default` with all four denied;
*Akzeptieren* pushes `consent update` with all four granted plus
`consent_update`; the next page load sends the saved grant again right after
the default; *Ablehnen* pushes all four denied. Marcel tests it himself too.
What staging cannot show is GTM reading it: after cutover, Tag Assistant on
the live domain should show *Gewährt* under *Aktueller Status* for
`ad_storage` and `analytics_storage` once accepted (`Deploy.md`, cutover).

Consent alone does not fix the count. Finding 1 changes shape after cutover
but does not go away: the Ads conversion fires on GTM's *form submit*, and the
rework's summary step *is* a `<form>` (`site/checkout/summary.blade.php`), so
a booking would now trigger it, but as a flat CHF 100 like login,
registration, the newsletter and the contact form, which still count too. Ads
still cannot tell a sale from a login. **Decided 2026-11-02 (Marcel): not
implemented right now.** The plan is written down here so it is picked up
later.

**Part 1 built 2026-12-14** (after go-live, [[PurchaseEvent]]): as below, with
three choices made on the way. A licence-only basket uses the licence order's
uuid as `transaction_id`; a basket worth nothing (a free demo licence) pushes
nothing; the item prices are list prices, the code is in `value` and named in
`coupon`, and a laptop is an item of its own (`item_id` `laptop`). A licence
paid by card counts when the customer is back from Stripe, paid or not: the
courses beside it are booked either way. What is left is Part 2, VIAK's.

**Part 1, the app (no client input needed).** The confirmation page
(`CheckoutController::confirmation`, `site/checkout/confirmation.blade.php`)
renders the sale, once:

```js
dataLayer.push({ ecommerce: null });
dataLayer.push({
  event: 'purchase',
  ecommerce: {
    transaction_id: '<checkout uuid>',
    value: 1240.00,          // net after discount, excl. VAT
    currency: 'CHF',
    items: [{ item_id: '05-161126', item_name: '…', price: …, quantity: 1 }],
  },
});
```

- Server-rendered from what `complete()` stored, not computed in the browser.
  `complete()` already calls `CheckoutSession::setOutcome()`; the purchase
  data goes there and the confirmation page consumes it, so a reload or a
  second return from Stripe pushes nothing. `transaction_id` lets Google drop
  any duplicate that still gets through.
- **Net** value: courses carry no VAT, laptops and licences do, so net is the
  comparable number. It replaces the flat CHF 100.
- Licence-only orders count too; they go through `complete()` as well.
- Pushed regardless of the banner; Consent Mode decides what Google may do
  with it.
- A test: the confirmation renders the event once, a reload does not.
- `view_item`, `add_to_cart`, `begin_checkout`, `sign_up` (the table above)
  are cheap in the same pass; `purchase` is the one that fixes conversions.

**Part 2, GTM and Google Ads (whoever holds the account, #29).**

1. Google Ads: a new conversion action, e.g. *Kursbuchung*, category
   Purchase, a different value per conversion.
2. GTM: a *Custom Event* trigger on `purchase`; Data Layer Variables
   `ecommerce.value`, `ecommerce.transaction_id`, `ecommerce.currency`.
3. GTM: a Google Ads Conversion Tracking tag for the new action, fed by those
   variables, fired by that trigger. The GA4 `purchase` event the same way.
4. **At cutover**: remove the *form submit* trigger from the old conversion
   and set the old action to *secondary* in Google Ads.

**Timing.** Items 1 to 3 can be published early despite the shared container:
they fire only on `purchase`, which the live site never pushes, so
visualisierungs-akademie.ch is unaffected. Only item 4 waits for cutover
(`Deploy.md`, cutover step 7). Before go-live the tags can only be seen firing
through a GTM environment (preview link) pointed at staging, because GTM loads
in production only.

### Step 3 — First-party attribution, stored with the checkout

Pixels only see consenting visitors without blockers. So the app keeps its own
record, independent of any third party:

- On the first request of a session, a middleware reads `utm_source`,
  `utm_medium`, `utm_campaign`, `utm_content`, `utm_term`, the click ids
  (`gclid`, `gbraid`, `wbraid`, `fbclid`, `msclkid`) and the external
  `Referer`, and keeps them in the session (the session cookie is already
  *necessary*; no new cookie).
- `CompleteCheckout` copies them onto the `Checkout`: a nullable
  `attribution` json column (landing path, referrer host, utm fields, click
  id). Same for the `User` at registration, as *first touch*.
- This only works if the ads' landing URLs carry UTM parameters. Google Ads
  auto-tagging supplies `gclid`; Meta and everything else need UTM templates
  set in each campaign. That is a task for whoever runs the campaigns.

Whether storing click ids against a customer record needs a line in the
Datenschutzerklärung is the client's (or their privacy advisor's) call; the
current one already covers *Zählpixel* and Google/Meta generally.

### Step 3 as built — 2026-12-18

- **One record per session** ([[Attribution]], session key `attribution`):
  `landing` (the path), `referrer` (the host only, and never one of ours or
  `checkout.stripe.com`, `config/tracking.php`), the five `utm_*`, the five
  click ids, `at`. Only what the request carried; a value is cut at 500
  characters, and `?gclid[]=` is nobody's click id.
- **Noted by [[RecordAttribution]]**, in the `web` group, after the response
  and only for a GET that answered with a page or a redirect. So the root,
  the old WordPress URLs and every `/de/…` page are seen; an image, a PDF,
  `robots.txt` and JSON are not.
- **Which touch.** The first page of a session, as planned, and after that a
  page that arrives with a campaign or click parameter the session does not
  hold: a second ad click replaces the first, which the plan did not say. A
  walk through the site, a link from elsewhere in the middle of a visit, and
  the same click again (a reload, the page a redirect led to) change nothing.
  A visit from nowhere is noted too, with its landing page alone, so it can
  be told from a row made before this existed.
- **Copied onto three tables**, each a nullable json `attribution`:
  `checkouts` ([[CompleteCheckout]]), `licence_orders` ([[PlaceLicenceOrder]],
  since a licence-only purchase makes no `Checkout`) and `users`
  ([[RegisterUser]]). The actions take it as an argument from the site's
  checkout; what VIAK enters in the dashboard passes none and stays null.
- **The limit: a session lives 120 minutes** (`config/session.php`; to check
  against production's `SESSION_LIFETIME`). An ad clicked on Monday and a
  course booked on Thursday: the checkout holds Thursday's visit, from
  nowhere, and only the account holds Monday's, if it was made then. So
  whoever reads this reads the checkout's and, where that names no source,
  the account's. Remembering longer takes a cookie of our own, which is a
  question for the banner: not built.
- **Two redirects dropped the click**, measured on production 2026-12-18 with
  `curl -sI`: `/?gclid=…` answered `Location: /de`, and
  `3d-software.ch/?gclid=…` answered `…/de/angebote/software`. Google's tags
  lost those clicks as well, not only this record. Fixed with it: the root
  keeps its query string, the old shop's redirect keeps the campaign and
  click parameters and drops the rest as before ([[ShopRedirectController]]).
  `www.` to the bare host and `viak.ch` to the canonical host already kept
  it.
- **Nothing shows it yet.** It is read in the database. Step 5's report stays
  dropped; a line on the order in the dashboard would be the small version.
- **The Datenschutzerklärung does not say it** (the paragraph above): one
  sentence for the round of changes `19-conversion-tracking.md` collects.
- Tests: `tests/Feature/Site/AttributionTest.php`.

### Step 4 — "Wie wurdest du auf uns aufmerksam?" (built 2026-11-25)

- **On the confirmation page, after the purchase** (decided 2026-11-25, which
  closes #32): neither the popup the client asked for nor the field on the
  summary step we first proposed. After *Buchen* the question cannot cost a
  sale. Every online purchase lands there, by invoice or by card, a card
  payment cancelled on Stripe's page included (`?abgebrochen`). It costs some
  answers: a buyer who closes the tab, or never comes back from Stripe, is
  not asked.
- **Optional by its place**: the purchase is done, so there is nothing to
  require it for. No preselection, since a forced or defaulted answer is a
  random one. Sending the form without a choice is refused, not stored.
- **Stored on the customer**, not the `Checkout`: `users.heard_from` (a key),
  `heard_from_other` (the text behind *Andere*) and `heard_from_at`. A
  software-only purchase makes no `Checkout`, a mixed basket makes a
  `Checkout` and a `LicenceOrder`, and the question is about how someone found
  VIAK, not this purchase. The report (step 5) reaches revenue through the
  user.
- **Asked once per customer**: the form shows while `heard_from` is null; a
  first answer stands, a second post changes nothing
  (`CheckoutController::storeHeardFrom`).
- The options live in `config/tracking.php` as key → label, so the stored key
  survives a relabel. **VIAK's list since 2026-11-30** (#31): Google-Suche,
  Instagram, Facebook, LinkedIn, KI-Suche, Empfehlung von KollegIn, Über
  einen Software-Hersteller, Andere. The placeholder `social` (Instagram or
  Facebook) left the choice; answers stored under it stay readable.
- **The *Andere* field shows from the start** (VIAK, 2026-11-30). Typing in
  it picks *Andere*; a text sent with no choice is taken as *Andere*
  (`StoreHeardFromRequest::prepareForValidation`).
- **It comes after every purchase**, a card or TWINT payment included: Stripe
  returns to the confirmation page (VIAK asked, 2026-11-30).
- Bookings the team enters in the dashboard are never asked; the self-reported
  source covers online buyers only.

### Step 5 — Seeing it: a dashboard report (dropped 2026-11-26)

**Dropped as planned (Marcel, 2026-11-26).** Once step 2 sends `purchase`
with its value, GA4 shows purchases and revenue by source, medium and campaign,
which is what the client asked for. What only a report of ours would add: the
buyers GA4 never sees (no marketing consent, ad blockers; Consent Mode only
models them) and the *aufmerksam* answers. Not worth a screen at VIAK's size.
**Instead:** a small count of the *aufmerksam* answers somewhere in the
dashboard, since nothing else shows them. The full report below is built only
if VIAK finds GA4 is not enough. Step 3 is built regardless: it is cheap, and
attribution not recorded from go-live cannot be recovered.

**The count as built (2026-12-14).** *Aufmerksam geworden durch*, a closed
collapsible at the end of *Kunden* (`components/customer/HeardFrom.vue`,
`GET /api/admin/customers/heard-from`, [[HeardFromController]]): every option
of `config/tracking.php` in its order with the number of customers who picked
it as a badge (zeros shown), the total on the title, and under *Andere* the
typed texts, trimmed and case-folded into one row each, most frequent first.
All time, no period: the question is asked once per customer.

The original plan, kept for reference: a dashboard screen (Vue, [[07-dashboard]]) over a date range: checkouts and
revenue grouped by self-reported source, and by `utm_source` / click-id
network, side by side, with a CSV export. Without this the data exists and
nobody looks at it. GA4 and the ad networks keep their own reports; this one is
the only place that sees *every* buyer.

### Later, not now

Server-side conversions (Meta Conversions API, Google Ads offline conversion
import or enhanced conversions) recover purchases the browser pixel misses. They
send customer data to Meta and Google from the server, which is a bigger
privacy decision and a real integration each. Worth it once steps 1 to 5 show
how large the gap actually is.

ChatGPT's ads: whatever measurement OpenAI offers advertisers when VIAK starts
has to be checked then. UTM parameters on the landing URLs work regardless, and
step 3 records them.

## Order of work

1. Step 1 (parity, built) and step 3 (attribution capture, **built
   2026-12-18**): no client input needed except the GTM access question (#29,
   answered: VIAK's).
2. Step 2's `purchase` event (**built 2026-12-14**), then the container changes by whoever holds the
   account (Part 2, VIAK's).
3. Step 4: built; the client's list in since 2026-11-30.
4. ~~Step 5~~ dropped (2026-11-26): a count of the *aufmerksam* answers in
   the dashboard instead; GA4 does the rest. **Built 2026-12-14**: see
   *The count as built* under step 5.
5. ~~At cutover: publish the new container version together with the switch.~~
   Nothing to publish at the cutover (2026-12-14): no version was prepared,
   since the `purchase` event is not built; the new site loads the same
   container, so VIAK's published tags run on as before.

## Questions for the client

Also in `Open-Questions.md` as #29 to #32.

- **#29 Who manages the GTM container and the ad accounts** (VIAK, or an
  agency)? The container changes in step 2 need edit access, and campaigns need
  UTM templates.
- **#30 Which networks, exactly?** Google Ads and Meta today; LinkedIn,
  ChatGPT, anything else planned?
- **#31 The answer options** for *Wie wurdest du auf uns aufmerksam?*. It is
  optional by being asked after the purchase.
- ~~**#32 Popup, or a field in the last checkout step?**~~ Neither: the
  confirmation page (2026-11-25).

Kurzfassung für den Kunden, zum Weiterleiten:

> Auf der heutigen Website wird eine Buchung nie als Conversion gezählt. Google
> Ads zählt stattdessen jedes abgeschickte Formular (Login, Registrierung,
> Newsletter) pauschal mit CHF 100. Zudem kann niemand Werbe-Cookies zulassen,
> weil der Cookie-Banner diese Kategorie gar nicht anbietet, und das Meta Pixel
> lädt ohne Einwilligung. Die heutige Website bleibt so, wie sie ist; korrigiert
> wird das mit der neuen Website. Dort: echte Kauf-Events mit Betrag, eigene Erfassung der
> Herkunft (UTM, Klick-IDs) bei jeder Buchung, die Frage «Wie wurdest du auf uns
> aufmerksam?» auf der Bestätigungsseite nach dem Kauf und eine Auswertung im Dashboard.
> Wir brauchen: Zugang zum Tag Manager (oder die Agentur), die Liste der
> Werbekanäle und die Antwortoptionen für die Frage.
