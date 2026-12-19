# 19 — Conversion tracking: the plan (site, Tag Manager, Ads, Analytics)

How the site, Google Tag Manager, Google Ads and Google Analytics are made to
count the same things under the same names, so that VIAK can read what its ad
spend brings in. Continues `11-tracking.md`, whose step 2 ended at "the
container changes, by whoever holds the account": this is that work, widened
from the one `purchase` event to the soft conversions (Christoph, 2026-12-17).

- **Hard conversions**: a purchase, of a course or a licence.
- **Soft conversions**: an enquiry (Kontakt, Firmenschulung), something put in
  the basket, an account created, a newsletter signup.

## Status

| | |
|---|---|
| Written | 2026-12-17, with everything under *What is set up today* measured that day |
| Done | **container version 13, published 2026-12-17** in VIAK's Tag Manager while this plan was being written (*Version 13*, below): the `purchase` trigger with its Ads and GA4 tags, the Meta pixel's consent condition |
| Not readable yet | GA4 (access is being set up), Meta's Events Manager |
| Decided 2026-12-17 (Christoph) | one Ads account; one `Kauf` at the whole net value; enhanced conversions yes; **Meta ads run, on and off, so Meta gets its events with this work**; the Firmenschulung enquiry stays secondary; the newsletter signup is a soft conversion (*Decisions* 1 to 5, 7) |
| Waiting on | decision 6, which GA4 property stays: answerable once GA4 can be read |
| Built 2026-12-18 | **the app's events** (*What the app still has to push*, *As built*): `generate_lead`, `newsletter_signup`, `sign_up`, `add_to_cart`, `begin_checkout`, `view_item`, and `purchase` with the hashed address. Branch `tracking-events`. And a saved consent is restored before anything is pushed, which `purchase` lacked |
| Noted 2026-12-18 | a review of the cookie banner: its wording, a permanent link to the policy and the settings, Google Maps and Adobe Fonts loading unasked (*The banner and the Datenschutzerklärung*, below). **Decided the same day (Christoph), not built**: no link in the menu or a footer, the policy stays on Kontakt and the banner's link opens it; Consent Mode stays advanced and the bar's sentence changes |
| **Published 2026-12-19, container version 15** *Conversion-Tracking Phase 3* | all of phase 3 (*Phase 3 as built*, below): GA4 for every new event, Meta's events with the consent check, the pixel counted on the page a visitor accepts on, the five secondary Ads tags, `Kauf`. Previewed accepted and refused the day before (phase 4). The served `gtm.js` read version 15 right after, with the six labels, the pixel's flag and `autoConfig`, and no UA id. **Rollback**: publish version 13 again |
| **Published 2026-12-19, container version 16** *Erweiterte Conversions (Kauf)* | enhanced conversions on the Ads *Kauf* tag, with the customer data terms accepted in Ads (*2. Google Ads*, below). Rollback: version 15 |
| Deployed 2026-12-18 | both branches and the bar's sentence, `f7d5f186` (phase 1; `Deploy.md` has the checks). **Nothing counts differently yet**: the container reads only `purchase` |
| **Decided 2026-12-19 (Christoph, for VIAK)**, built, **live 2026-12-19** (production at 84b85453, checked on `/de/kontakt` and in `site-BxxP6O9a.js`) | the policy's round of changes as drafted: enhanced conversions in 11.11 yes; where a visit came from (new 8.4) kept **without consent, as long as the order or the account**; LinkedIn Ads struck; 8.1, one *Meta-Werbung* entry, 11.6 and the banner's *Notwendig* and *Marketing* as drafted (*What it comes to*, below). Enhanced conversions are switched on in Ads and Tag Manager only once this is online |
| Built 2026-12-18, branch `footer-privacy` | of that review: **two links in the homepage's footer after all** (*Impressum*, *Datenschutz*; Christoph, later the same day, in place of *no link*), still no text link in the menu; the collapsible on Kontakt is *Impressum und Datenschutz* and opens for `#impressum` and `#datenschutz`; the banner's link goes to `#datenschutz`; LinkedIn beside Instagram and Facebook, in the footer and as the menu row's third icon; **the map on Kontakt asks Google on a click**. Not in it: the bar's sentence, the wording for Meta, the fonts |

## What is set up today (measured 2026-12-17)

### The site

| Piece | State |
|---|---|
| Consent Mode v2, all four signals `denied` by default, the banner grants per category | built, live (`tracking/head.blade.php`, `cookie-consent.js`); the live page sends it |
| The container `GTM-M3L7WVP` in `<head>`, production only | live, the homepage loads it |
| `purchase` in `dataLayer` on the confirmation page: once per order, net value, `transaction_id`, items with `item_category` Kurs / Laptop / Lizenz | built 2026-12-14 ([[PurchaseEvent]]). **Nothing in the container reads it** |
| `generate_lead`, `sign_up`, `add_to_cart`, `begin_checkout`, `view_item`, `newsletter_signup` | ~~**not built**~~ **built 2026-12-18** (*As built*, below). Nothing in the container reads them yet |
| First-party attribution (`gclid`, `utm_*` kept with the checkout, `11-tracking.md` step 3) | ~~**not built**. Every day without it is unrecoverable~~ **built 2026-12-18** ([[Attribution]]; `11-tracking.md`, *Step 3 as built*) |
| *Wie bist Du auf uns aufmerksam geworden?* | built, counted in the dashboard |
| Old URLs keep `gclid` and `utm_*` through their 301 | built ([[OldSiteRedirects]]); `/de/kurse?gclid=…` checked |
| `3d-software.ch` | 301s to `/de/angebote/software`, so its ads land on this site and this container. **Without their `gclid` and `utm_*` until 2026-12-18**: the redirect dropped the query string, so no click of the *3D Software* account could be matched to anything, by Google or by us. It keeps the click now ([[ShopRedirectController]]) |
| `/` | 301s to `/de`, and dropped the query string the same way until 2026-12-18: an ad pointing at the root lost its click. Kept now |

### The container, live version 12

Read from the public `gtm.js`. Tag names and anything unpublished are not in
it; no tag carries an additional consent check.

| Tag | Fires on | Verdict |
|---|---|---|
| Conversion linker | every page | keep |
| Google tag, GA4 `G-KS5702S844` | every page | keep |
| Google Ads remarketing `940420705` | every page | keep |
| **Google Ads conversion** `940420705` / `Aa4HCPPes78CEOHctsAD`, value **CHF 100 fixed**, no transaction id | page view where the URL contains `checkout/confirmation` | **replace**, see below |
| GA4 event `Course_Form_Sent` | same trigger | replace with `purchase` |
| GA4 events `klick_email_adresse`, `klick_telefonnummer` | `mailto:` / `tel:` clicks | keep |
| GA4 event `min_3_pages` | page view, more than 3 pages | keep in GA4, out of Ads |
| Universal Analytics `UA-83757430-1`, three tags | page / confirmation / click | **delete**: UA stopped in 2024 |
| Meta pixel `1348356603888166`, Custom HTML, `PageView` only | every page, **no consent condition** | **replace**: consent, and the events Meta's ads can be judged by (*Decisions* 5) |

**The trigger changed since `11-tracking.md` was written.** In September the
Ads conversion fired on any form submit. Now it fires on the confirmation
page's URL. That is better, a login no longer counts, but:

- **Flat CHF 100**, whether the basket was a CHF 90 licence or a CHF 3,000 course.
- **Every load of the URL counts**, and the action counts *every* conversion
  (`MANY_PER_CLICK`). The redirect after the *aufmerksam* answer is a second
  load. A card payment cancelled on Stripe's page returns to
  `…/confirmation?abgebrochen`, and counts. Any signed-in visit to the URL
  renders the page, and counts. With no transaction id Google cannot drop a
  repeat.
- **Enquiries count nowhere now.** The Kontakt and Firmenschulung forms fire
  nothing; only `mailto:` and `tel:` clicks are seen.

### Version 13, live since 2026-12-17

Published the same afternoon, not from this repo; read through Windsor, which
has the container since then (account *ViAk*, container id `44491136`, one
workspace), and checked against the public `gtm.js`. Everything in the table
above still stands, plus:

- Variables `DLV - ecommerce.value`, `… transaction_id`, `… currency`; the
  trigger `CE - purchase`.
- `Ads Conversion - Kursbuchung (purchase)`: label `IIytCJKGx84dEOHctsAD`,
  value, currency and transaction id from the variables. **So `Kursbuchung`
  counts now**, at the real value. No user-provided data on it yet.
- `GA4 | purchase`, with the e-commerce data from the data layer. GA4 gets
  revenue from here on.
- `Meta Pixel` requires `ad_storage`. It still fires on page view only, so a
  visitor who accepts is counted from the next page on.

**The old tag was left in, as phase 3 says, and both actions were primary**,
so a sale stood in the *Conversions* column twice, once at CHF 100 and once
at its value. **`Submit Course Application` (id `669839219`) set secondary
the same day** (Christoph, through Windsor): it keeps counting under *Alle
Conversions*, for the comparison of phase 6, and `Kursbuchung` alone is the
sale that is bid on. `Ads Conversion Tracking _ Form Sent` still fires. Its
trigger is named `Form Submission` and was last changed around 2026-11-02,
the day of the call with Tag Manager support.

### Google Ads, account *Visualisierungs-Akademie Schweiz* (151-550-1040)

Read through Windsor. Auto-tagging is on, conversion tracking is the account's
own. **Last 90 days: CHF 1,211 spent, 1,117 clicks, 63.7 conversions**, made of:

| Conversion action | Conversions | Value | What it really is |
|---|---|---|---|
| `ViAk from Tag Manager (web) seiten_sitzung___3_seiten` | **55** | 0 | a session with more than three pages, imported from GA4 |
| `ViAk from Tag Manager (web) klick_email_adresse` | 4.7 | 4.7 | a click on a mail address |
| `Submit Course Application` | **3** | 300 | the container's tag above, the only one near a sale |
| `ViAk from Tag Manager (web) klick_telefonnummer` | 1 | 1 | a click on the phone number |

**The two campaigns on *Maximize conversions* bid on page views.** *S | 3D
Software | Bildung* (CHF 606, 33.4 conversions) and *S | Visualisierung |
Bildung* (CHF 293, 21.0) hold 54.4 of the 63.7, which is the three-pages
event. That action is flagged secondary at account level today, so either it
was primary until recently or the campaigns carry a goal of their own that
includes it: to check in each campaign's settings. The other four campaigns
run on manual CPC.

22 conversion actions exist. Besides the four above:

- **`Kursbuchung`**: category Purchase, a website tag, enabled, primary, and
  **without a conversion in 90 days**: the container's one Ads conversion tag
  feeds `Submit Course Application` (3 × CHF 100). It looks like step 1 of
  `11-tracking.md` Part 2, made and never wired. Reuse it.
- `ViAk from Tag Manager (web) Course_Form_Sent` and `… file_download`: GA4
  imports, both **primary**. A PDF download is a primary conversion.
- Two enabled imports from Universal Analytics (`… (Alle Websitedaten)`): dead.
- `GA4 | Visualisierungs-Akademie (web) purchase` and `http://3d-software.ch -
  GA4 (web) purchase`: offered by linked GA4 properties, hidden, unused. They
  show that **more than one GA4 property is linked** (*ViAk from Tag Manager*,
  *GA4 | Visualisierungs-Akademie*, *3d-software.ch - GA4*).
- Google's own (Lokale Aktionen, Click-to-Call, Anrufe über Anzeige, YouTube):
  leave them.

### Google Ads, account *3D Software* (317-836-5496)

**`NOT_CONVERSION_TRACKED`. Last 90 days: CHF 1,794 spent, 5,811 clicks, 0
conversions.** The larger of the two budgets is measured by nothing. Its
clicks now land on this site, where the container has no tag for this account.

**Decided 2026-12-17 (Christoph): VIAK's account, 151-550-1040, stays and
this one goes.** VIAK's has the conversion tracking, the container's tags and
the GA4 links. Until *3D Software*'s campaigns are moved or paused, its spend
stays unmeasured.

### GA4

Not readable yet. Known from outside: the container sends to `G-KS5702S844`;
no `purchase` reaches it, so it holds no revenue; which of the three linked
properties that id belongs to is open. Windsor has only nightnurse.ch's
property connected.

## Where it falls short

1. A sale is counted as a flat CHF 100 and can be counted twice; the real
   `purchase` event is pushed and ignored.
2. Bidding optimises towards sessions with more than three pages.
3. The *3D Software* account measures nothing.
4. GA4 has no revenue, so *woher kommen die Kunden* has no answer there either.
5. No soft conversion exists: the site pushes none, and the forms fire nothing.
6. Ads is cluttered with dead and misleading conversion actions; the container
   with dead UA tags.
7. The Meta pixel loads without consent and sends page views only, so Meta's
   ads, which VIAK runs on and off, cannot be judged by anything.
8. Nothing of our own records where a buyer came from.

## The target

**The site states facts, the container passes them on** (`11-tracking.md`).
One event on the site, one GA4 event of the same name, one Ads conversion
action in the one Ads account, one Meta standard event. Three rules keep it
readable:

- **Nothing is imported from GA4 into Ads.** Every Ads conversion is the Ads
  tag's own, fired by the same trigger as the GA4 event. Imports count by
  GA4's attribution, arrive late, and are how today's clutter came about.
- **Only a purchase carries a value**, and it is the real one: net, after the
  code, without VAT. No invented values on soft conversions, so the
  *Conversion-Wert* column is revenue and nothing else.
- **Primary means "bid on this"**, secondary means "show me". Only primary
  actions are in the *Conversions* column; secondary ones are in *Alle
  Conversions*.

| Event (`dataLayer`) | When | GA4 | Ads action | Ads category | Primary | Count | Meta |
|---|---|---|---|---|---|---|---|
| `purchase` | confirmation page, once per order | key event, with e-commerce data | `Kauf` (today's `Kursbuchung`) | Kauf | **yes** | every | `Purchase`, with value and currency |
| `generate_lead`, `form_name: firmenschulung` | Firmenschulung enquiry sent | key event | `Anfrage Firmenschulung` | Lead-Formular senden | no | one | `Lead` |
| `generate_lead`, `form_name: kontakt` | Kontakt form sent | key event | `Kontaktanfrage` | Kontakt | no | one | `Contact` |
| `sign_up` | account created | event | `Konto erstellt` | Registrierung | no | one | `CompleteRegistration` |
| `add_to_cart` | a course or licence put in the basket | event, with e-commerce data | `Warenkorb` | In den Einkaufswagen | no | one | `AddToCart` |
| `newsletter_signup` | the footer's *Abonnieren* sent | event | `Newsletter-Anmeldung` | Abonnieren | no | one | none |
| `begin_checkout` | basket → address step | event, with e-commerce data | none | | | | `InitiateCheckout` |
| `view_item` | a course's or a licence's page | event, with e-commerce data | none | | | | `ViewContent` |
| `klick_email_adresse`, `klick_telefonnummer` | as today | event | none | | | | none |

`begin_checkout` and `view_item` are for the funnel and for remarketing
lists, not conversions.

**The newsletter has a name of its own**, not `generate_lead` with a third
`form_name`: `generate_lead` is a key event in GA4 and should stay a count of
enquiries somebody has to answer. Nothing to Meta for it: Meta's `Subscribe`
means a paid subscription.

## What the app still has to push (code, this repo)

No client input needed except decisions 2 and 3. Tests beside
`tests/Feature/Site/TrackingTest.php`.

- [x] **A flashed event**, rendered once by the site layout: a small
  `Tracking::push()` into the session that the next page turns into a
  `dataLayer.push`, the way [[CheckoutSession]] hands over `purchase`. The
  three below use it.
- [x] `generate_lead` from [[ContactController]] and [[TrainingController]].
  **Not on the honeypot branch**: both answer `sent` to a bot too, so the
  event needs its own flag, not the existing flash.
- [x] `newsletter_signup` from [[NewsletterController]], the same way: not on
  the honeypot branch, and not when Mailchimp refused the address, which the
  visitor is thanked for all the same.
- [x] `sign_up` from [[RegisterResponse]]. An account VIAK creates in the
  dashboard, or an invitation accepted, is not one.
- [x] `add_to_cart` in `site/stores/basket.js` (`add()`, `addLicence()`), with
  the item as `/api/basket/price` returns it.
- [x] `begin_checkout` on the address step, `view_item` on the course and the
  licence page.
- [x] **Step 3 of `11-tracking.md`** (built 2026-12-18, *Step 3 as built*
  there): `gclid`, `gbraid`, `wbraid`, `fbclid`, `msclkid`, `utm_*`, the
  referring host and the landing page kept in the session and copied onto the
  `Checkout`, the `LicenceOrder` and a new `User`. The only record that sees
  buyers who refuse cookies, and what a later offline import into Ads would
  be built from. It remembers a visit for two hours, not a click for ninety
  days.
- [x] **Enhanced conversions** (decided 2026-12-17): `purchase` carries
  `user_data.sha256_email_address`, the buyer's address trimmed, lower-cased
  and hashed on the server, so the plain address never sits in `dataLayer`
  where every tag of the container could read it. Google's tags send it only
  with `ad_user_data` granted.
- [x] **The Datenschutzerklärung** (`site/contact/_imprint.blade.php`) names
  it (built 2026-12-19, 11.11; not deployed when this was written): a hashed e-mail address goes to Google Ads with a purchase, with
  marketing consent. The banner's *Marketing* text may need the same half
  sentence. **Before** the tag that sends it is published. One round of
  changes to the policy with what *The banner and the Datenschutzerklärung*
  lists, below.
- [ ] **A way to test before publishing.** GTM loads in production only, so a
  new tag can be watched there only with a real order. Either a flag that
  lets staging load the container (with GA4's developer-traffic filter on),
  or one real test order, by invoice, cancelled in the dashboard afterwards.

## As built (2026-12-18)

Branch `tracking-events`. **Nothing counts differently until the container
reads these** (phase 3): today it reads `purchase` and nothing else.

| Event | Stated by | Pushed on | Carries |
|---|---|---|---|
| `generate_lead` | [[ContactController]], [[TrainingController]], after the mail went | the page the form redirects to | `form_name`: `kontakt` / `firmenschulung` |
| `newsletter_signup` | [[NewsletterController]], once Mailchimp took the address | the homepage | nothing else |
| `sign_up` | [[RegisterResponse]] | the page the registration lands on | `method: email` |
| `view_item` | [[CourseController]], [[LicenceController]], [[SoftwareController]] | the page itself, as it renders | the course's dates that take a booking; on the licence page and the Angebot, the software's own listed licences (not its plugins'). No `value`: none of them is *the* one viewed |
| `add_to_cart` | `site/stores/basket.js` | after the server priced the basket | the course and its laptop, or the licence with the quantity added; `value` at list price |
| `begin_checkout` | `basket.js`, from the address step | once per basket and tab (`sessionStorage`), since the step reloads with every address added | the whole basket |
| `purchase` | as before ([[PurchaseEvent]]) | the confirmation page | plus `user_data.sha256_email_address` |

- **One item shape** ([[AnalyticsItem]]) for all four e-commerce events,
  `item_id` the event's number, the SKU or `laptop`, so a *viewed, not
  bought* list matches. `/api/basket/price` carries each line's items
  (`analytics`), so the browser never builds one.
- **[[Tracking]]**: `push()` into the session, `pull()` by
  `tracking/events.blade.php` in the site layout's `<head>`, a page's own
  through the layout's `tracking` prop. Taken, not read: a reload pushes
  nothing twice. A honeypot's `sent`, or a refused newsletter address, pushes
  nothing.
- **The hash**: trimmed, lower-cased, for `gmail.com` / `googlemail.com`
  without the dots before the `@` (Google's normalisation), SHA-256 hex.
  The policy's sentence about it is still owed, **before** a tag sends it.
- **Consent restored before anything is pushed.** Found on the way: the
  banner's script is a module and runs after the page's inline pushes, so a
  returning visitor's `purchase` reached the container with every signal
  `denied`. Google's tags then sent it cookieless, and a Meta tag waiting
  for `ad_storage` would not have fired at all. `tracking/head.blade.php`
  now reads the banner's cookie and sends the update right after the
  defaults; an expired cookie counts as none. A visitor's **first** choice
  is still made after the page's pushes: the Meta base tag on
  `consent_update` (phase 3) covers the page view, an event on that very
  page is lost to Meta.
- To check on the live site after the deploy (phase 1): each action, then
  `dataLayer` in the console.

## The banner and the Datenschutzerklärung (noted 2026-12-18)

A review of the cookie banner in three points, passed on by Christoph on
2026-12-18 to be kept with this work. **Decided the same day what of it is
wanted** (*Decided 2026-12-18*, under each point), **and the way to the
policy and the map built that day on the branch `footer-privacy`** (*As
built*, at the end; the boxes ticked below). The bar's sentence was built
after, on master. Each point was checked the same
day against the code and the live page (`/de/kontakt`, fetched 2026-12-18).
Two hold; the first does not hold as written.

### 1. «Die Datenschutzerklärung nennt Google Ads und Meta nicht» (marked important)

The review: the banner's *Marketing* text says *«Mit Google Ads und Meta
messen wir…»*, the policy names neither, but Mailchimp, LinkedIn, Notion and
Stripe; add them to the policy, or change the banner if Meta is not in use.

**Checked: it names both.** Section 11.11 *Werbung* of
`site/contact/_imprint.blade.php` lists *Facebook-Werbung (Facebook Ads)* and
*Instagram Ads*, each with Meta Platforms as the provider and the
*Facebook-Pixel* by name, *Google Ads*, and *LinkedIn Ads*. Section 12 lists
Google Analytics and Google Tag Manager. The live page has the same text. And
Meta is in use: VIAK runs its ads on and off (*Decisions* 5). What is left of
the point is why a reader does not find it:

- [x] **Two words for one thing.** Built 2026-12-19: one *Meta-Werbung (Facebook und Instagram)* entry with the *Meta-Pixel*. The banner says *Meta*; the policy says
  *Facebook-Werbung*, *Facebook-Pixel*, *Instagram Ads*, with *Meta* only in
  the provider's company name. One wording in both.
- [x] **The banner's link does not land on the policy.** `privacy` in
  `cookie-consent.js` is `/de/kontakt`: the top of the page, with the policy
  14,000px long inside *Impressum*, the last collapsible, closed. **Decided
  2026-12-18: the link goes straight to the policy and opens it** (the
  anchor of point 2). Built: `/de/kontakt#datenschutz`.
- [x] **8.1 *Cookies* names no service and none of the banner's three
  categories**; the services are ten sections further down. Built 2026-12-19:
  two paragraphs, the three categories and Consent Mode.
- [x] **The policy names more than runs**: *LinkedIn Ads* with the Insight
  Tag, and the container holds no LinkedIn tag (version 13). VIAK's call, or
  their privacy advisor's, whether it stays for later. **Struck 2026-12-19**
  (Christoph): it comes back with a LinkedIn tag, if one comes.
- Enhanced conversions are not in it yet: the item above. The policy says
  *Sie*, the banner *du*; that is how it came from legacy.

### 2. No permanent link to the policy and the cookie settings

The review: nothing in the footer links *Datenschutz* or
*Cookie-Einstellungen*, both are reachable only through Kontakt; put two
small links in the footer, *Datenschutz* with an anchor to the section on
`/de/kontakt`, and *Cookie-Einstellungen*.

**Checked: holds.** Once the banner is answered, the only way back is Kontakt
→ *Impressum* → 8.1 *Cookie-Einstellungen ändern*
(`window.showCookiePreferences`). The site has no footer except the
homepage's (`site/landing/_footer.blade.php`: newsletter and address, as
legacy), and that one carries neither link.

- ~~**Where.** A footer on every page is new, not parity: legacy has none
  (`layout/site.blade.php`). The two places that exist: the homepage's
  footer, which most visitors never see again, and the menu's bottom row
  (`layout/header.blade.php`: mail, Instagram, Facebook), which is on every
  page. To decide before building.~~
  ~~**Decided 2026-12-18 (Christoph): no link, in the menu or in a footer.**
  The policy on Kontakt is enough as a place; the review's two links are not
  built.~~
  **Decided again later on 2026-12-18 (Christoph): two links in the
  homepage's footer after all, and still no text link in the menu.**
- [x] **The footer's two links**: *Impressum* and *Datenschutz*, under
  *Kontakt* on the right, where Instagram and Facebook were. Each goes to its
  part of the collapsible on Kontakt and opens it. Not the review's pair: its
  second was *Cookie-Einstellungen*, which stays the button in 8.1.
- [x] **The social links move left, under the newsletter, and LinkedIn joins
  them** (`linkedin.com/company/visualization-academy-switzerland-llc/`).
  New, not parity: legacy links no LinkedIn. **The menu's bottom row gets it
  as a third icon**, so the two places say the same; and
  `site.seo.organization.same_as`, the structured data's list of what the
  homepage links.
- [x] **The collapsible is titled *Impressum und Datenschutz***, not
  *Impressum*: the word a visitor looks for is on the page.
- [x] **The anchors**: `#impressum` on the collapsible, `#datenschutz` on the
  policy's card in `_imprint.blade.php`; the collapsible opens when the URL
  carries either (`x-ui.collapsible` is closed and `x-cloak`ed). The banner's
  `privacy` points at the second.
- ~~*Cookie-Einstellungen* calls `showCookiePreferences()`, as the button
  in 8.1 does.~~ Not built: the button in 8.1 stays the way back to the
  choice.

### 3. The banner promises more than the site does

The review: *«Das Tracking wird nur aktiviert, wenn du ausdrücklich
zustimmst»* is not quite true. With Consent Mode in the advanced mode
Google's tags send cookieless signals before any choice, and Google Maps
(Kontakt) and Adobe Fonts (Typekit) load without consent and are not in the
banner. A more careful sentence: *«Cookies für Analyse und Werbung setzen wir
nur mit deiner Zustimmung.»* Google Maps should load after a click, or get a
category.

**Checked: holds, all of it.**

| What loads before, or without, a choice | Where | In the banner | In the policy |
|---|---|---|---|
| The container and Google's tags, all four signals `denied`: cookieless pings (advanced Consent Mode) | every page, production (`tracking/head.blade.php`); phase 4 tests for exactly this | no | 12 |
| Google Maps JavaScript API, `maps.googleapis.com` | every view of Kontakt (`x-ui.map`, whose comment says nothing is asked). **On a click only, once `footer-privacy` is live** | no | 11.6 |
| Adobe Fonts, `use.typekit.net/bmx5jih.css` | every page (`layout/fonts.blade.php`), and every mail's layout | no | 11.8 |
| Cloudflare Turnstile | the pages with a form | *Notwendig*: «der Schutz der Formulare» | 11.1 |

Turnstile was not in the review; it is listed so the table is whole.

- [x] **The sentence** on the bar (`consentModal.description`): the review's
  wording is true in either Consent Mode, since it speaks of cookies, not of
  tracking. **Decided 2026-12-18: this sentence**, *«Cookies für Analyse und
  Werbung setzen wir nur mit deiner Zustimmung.»* **Built the same day**, in
  place of the second sentence; the first (*«Unsere Website verwendet
  Tracking-Cookies…»*) and the link stay. `ContactPageTest` holds it, in the
  source and in the served bundle.
- **Advanced or basic Consent Mode. Decided 2026-12-18 (Christoph): it stays
  advanced.** Basic (the container held back until a choice) would make
  today's sentence true and send Google nothing before a choice. What
  advanced buys is Google's modelling of those who refuse, and that only
  runs above a threshold: for Ads 700 ad clicks in 7 days per country and
  domain (Google Ads Help, *About consent mode modeling*). VIAK's account had
  1,117 clicks in 90 days, about 87 a week; with *3D Software*'s 5,811 moved
  into it, about 540. So today the pings of a visitor who refuses most
  likely reach no report, and nothing is lost either way; advanced keeps the
  modelling to start by itself once the volume is there, which is why it
  stays. Not seen, only reckoned from the clicks: Ads says which it is under
  *Conversions → Diagnose*. GA4's threshold (commonly given as 1,000
  consenting users a day on 7 of 28 days) is not confirmed from Google's own
  page, and GA4 cannot be read yet.
- [x] **Google Maps.** `11-tracking.md` step 1 left this "to settle here,
  once". Loading on a click needs no category and no change to the banner: a
  placeholder at the map's size (16:10) with *Karte laden*, the address is
  beside it already. A category of its own (*Externe Inhalte*) is the larger
  change and makes a fourth switch for one map. **Decided 2026-12-18
  (Christoph): on a click.** Built.
- [x] **Adobe Fonts**: name them in the banner's *Notwendig* text. Built
  2026-12-19, with the IP address Adobe receives. Hosting
  Effra ourselves would take the request away, but an Adobe Fonts kit does
  not, as far as known, allow it: to check before anybody proposes it.

### What it comes to

- Code, small, **built on `footer-privacy`**: the anchors with the banner's
  link on one, the collapsible's title, the footer's links, the map on a
  click. **And the bar's sentence**, built after both branches were merged.
  **Still to settle**: the banner's wording for Meta, with the policy's round
  of changes (one word in both).
- **`public/build` and the `tracking-events` branch**: the banner's link is
  JavaScript, so `footer-privacy` rebuilt the bundle (`site-*.js` and the
  manifest; the CSS came out the same). `tracking-events` had not built when
  this was written. Whichever is merged second runs `npm run build` again
  instead of merging the built files by hand.
- Text of the policy: VIAK's, or their privacy advisor's. One round, with the
  enhanced-conversions sentence above and the attribution's
  (`11-tracking.md`, *Step 3 as built*).
  **Drafted 2026-12-19** for VIAK to approve, before and after for each
  place (Claude doc *Datenschutzerklärung visualisierungs-akademie.ch –
  Änderungsentwurf*, https://claude.ai/artifact/CrywkjMTsBfNpBN39R38mP):
  enhanced conversions in 11.11, a new 8.4 on where a visit came from, 8.1
  with the banner's three categories and Consent Mode, one *Meta-Werbung*
  entry in place of Facebook and Instagram, 11.6 on a click, LinkedIn to
  strike or keep, the banner's *Notwendig* (Adobe Fonts) and *Marketing*
  (the hashed address). Open for VIAK: attribution without consent or not,
  how long it is kept, LinkedIn, and whether the Datenschutzpartner
  generator is kept in step.
  **Decided 2026-12-19 (Christoph: «Das passt alles für die VIAK»)**, each
  point as proposed: enhanced conversions yes, the attribution kept without
  consent as long as the order or the account, LinkedIn struck. **Built the
  same day**: `_imprint.blade.php` (8.1, 8.4, 11.6, 11.11),
  `cookie-consent.js` (*Notwendig*, *Marketing*), `public/build`;
  `ContactPageTest` holds the policy's new places and the banner's two
  sentences in the served bundle. Not deployed when this was written. Still
  open: whether VIAK keeps a Datenschutzpartner generator account in step;
  the text on the site is the current one either way, and section 13's
  credit stays.
- ~~To decide first: where the two links go (point 2), advanced or basic
  (point 3).~~ Both decided 2026-12-18, and the map: on a click. Still open:
  how the fonts are named (point 3).

### As built (2026-12-18, branch `footer-privacy`)

| What | Where |
|---|---|
| `SiteUrl::imprint()`, `SiteUrl::privacy()`: Kontakt with `#impressum`, `#datenschutz` | `app/Support/SiteUrl.php` |
| The footer: social links left with LinkedIn, *Impressum* and *Datenschutz* right | `site/landing/_footer.blade.php` |
| The collapsible's `opensOn`: fragments that open a shut block and scroll to the id | `components/ui/collapsible.blade.php` |
| The title, the two ids | `site/contact/index.blade.php`, `_imprint.blade.php` |
| The banner's link | `resources/js/site/components/cookie-consent.js`, and `public/build` |
| The LinkedIn icon, the menu row's third | `components/icon/linkedin.blade.php`, `layout/header.blade.php` |
| The map: *Karte laden*, then the script | `components/ui/map.blade.php` |

- **A browser does not scroll to what is hidden**, so the fragment alone
  would have done nothing: the block opens first. And Alpine's `x-show` shows
  in a `requestAnimationFrame`, so the scroll waits two frames. A tick or a
  timeout was too early: the block opened and the page stayed at the top,
  seen only for a link clicked on Kontakt itself (the banner's), not for a
  page loaded with the fragment. The comment in the component says so.
- **The map remembers nothing.** No cookie, no storage, no category: the next
  visit shows *Karte laden* again. Under it one line, *«Die Karte kommt von
  Google Maps. Beim Laden werden Daten an Google übertragen.»* The policy's
  11.6 still describes the map; whether it should say *on a click* goes with
  the round of changes to the policy.
- **Seen in a headless Chrome** against the branch served locally, 1280 and
  390 wide: `/de/kontakt` leaves the block shut and makes no request to
  Google (0 to `googleapis`, `gstatic` or `google.com`); *Karte laden* then
  makes 13 and takes the placeholder away. `#datenschutz` and `#impressum`
  open the block with the target 16px under the top of the window;
  `#nachricht` leaves it shut; the banner's link clicked on Kontakt opens it
  and lands the same, without a reload. The footer at both widths, the menu
  row with four icons, each 25 wide beside the 34 of the mail.
- **Not seen**: the map itself drawn after the click, since the check ran
  with a made-up key. The request is the one the page made before
  (`…/maps/api/js?key=…&callback=initMap&v=weekly`), so the first look at
  Kontakt on production is the check (`Deploy.md`).
- Tests: `ContactPageTest` (the title, the ids, only that block listening,
  no tag for Google in the page, the banner's link in the source and in the
  served bundle), `HomeIntroFooterTest`, `MobileChromeTest`.

## The work, in order

Phases 1 and 2 change nothing that counts today. Phase 3 does, on publishing.

### 0. Decisions and access

- [ ] The decisions below.
- [ ] GA4: editor on the property behind `G-KS5702S844`; connect it in
  Windsor (`googleanalytics4`), where only nightnurse.ch's is.
- [x] Connected 2026-12-17: the container in Windsor (`google_tag_manager`), so
  tag names, consent settings and unpublished workspaces can be read.
- [ ] Meta: access to the Events Manager of pixel `1348356603888166`, to see
  what arrives and to test.
- [ ] Tell whoever runs the campaigns before phase 6: it changes what the two
  *Maximize conversions* campaigns learn from.
- [ ] **One Ads account** (decided 2026-12-17: VIAK's, 151-550-1040):
  rebuild *3D Software*'s campaigns in it and pause them in 317-836-5496. **Tomi does it** (Christoph, 2026-12-19). Campaign work, for whoever runs the campaigns; a campaign's
  history does not move with it. Final URLs straight to
  visualisierungs-akademie.ch, not through 3d-software.ch's redirect
  (`Open-Questions.md` #86).

### 1. The app's events

- [x] The list above, deployed 2026-12-18 (`f7d5f186`). `view_item` seen in
  the served pages of a course and of Rhinoceros.
- [ ] Check in the browser console on the live site: `dataLayer` holds
  `add_to_cart` and `begin_checkout` after each action (`Deploy.md`).
- [ ] `item_name` of a licence repeats the software:
  *Rhinoceros 9 Rhino 9 Commercial*. Readable in a report, not pretty; the
  licence's own name would do.

### 2. Google Ads: the conversion actions

Windsor can create and change them (`create_conversion_action`,
`update_conversion_action`), so this can be done from a Claude session, each
change confirmed first. Created as **secondary**, so nothing changes yet.

- [x] In 151-550-1040: rename `Kursbuchung` to `Kauf` (it counts licences
  too); value *unterschiedliche Werte*, count *jede*, data-driven attribution.
  **Renamed 2026-12-18**, by hand: still primary, goal *Purchases*, value,
  count, window and attribution unchanged.
  ~~Set it secondary until phase 6.~~ **It stays primary** (2026-12-18): since
  version 13 it is the account's one primary sale, the old action secondary,
  and secondary would leave no sale to bid on. **By hand**: Windsor lists
  only actions with conversions, and `Kursbuchung` has none yet, so its id
  is not to be had there.
- [x] In 151-550-1040: `Anfrage Firmenschulung`, `Kontaktanfrage`, `Konto
  erstellt`, `Warenkorb`, `Newsletter-Anmeldung`, as in the table, count
  *eine*, no value, all secondary and staying so. **Created 2026-12-18**
  through Windsor (ids under *Ids*). The newsletter's category is *SIGNUP*
  (*Registrierung*), not *Abonnieren*: the API's only subscribe category is
  `SUBSCRIBE_PAID`, a paid subscription, the reason Meta gets nothing for it.
- [ ] Nothing in 317-836-5496: that account goes (phase 0).
- [x] Note each action's conversion id and label (*Tag einrichten → Google Tag
  Manager verwenden*) under *Ids*, below. **Read 2026-12-18**, by hand. **By hand, in Google Ads**: Windsor
  creates an action and returns its id, but has no field for its tag
  snippet, so the label a Tag Manager tag needs cannot be read through it
  (checked 2026-12-18). The phase 3 Ads tags wait for these labels.
- [x] Enhanced conversions: accept the customer data terms in the account and
  switch them on for `Kauf`, method *Google Tag Manager*. **By hand**: Windsor
  has no action for either (checked 2026-12-19). Christoph's go the same day.
  **Done 2026-12-19**: Christoph switched them on in Ads; Windsor reads
  `customer_conversion_tracking_setting_accepted_customer_data_terms` True.
  **The Tag Manager side is published as version 16** *Erweiterte
  Conversions (Kauf)* (2026-12-19, after the policy's 11.11 went live; rollback
  version 15): variable 68 `DLV - user_data`, variable 69 `UPD - Kauf (sha256
  email)` (user-provided data, code mode, `{sha256_email_address}`), and tag 37
  with `enableEnhancedConversion` on that variable, nothing else changed. The
  served gtm.js has `__awec` in code mode and `vtp_enableEnhancedConversion`.
  Still to see: Ads' diagnostics for *Kauf* after the next real purchases.

### 3. Tag Manager

In a workspace of its own, named after this doc.

**Version 13 has the `purchase` part of this**: its three variables, its
trigger, its Ads tag and its GA4 tag, and the consent condition on the Meta
pixel. What is left of each item below is the rest.

- [ ] **Variables**, data layer: `ecommerce.value`, `ecommerce.transaction_id`,
  `ecommerce.currency`, `ecommerce.items`, `form_name`.
- [ ] **Triggers**, custom event: `purchase`; `add_to_cart`; `sign_up`;
  `newsletter_signup`; `begin_checkout`; `view_item`; `generate_lead` with
  `form_name` equals `kontakt`; the same with `firmenschulung`; one for
  `view_item|begin_checkout|add_to_cart|purchase` (regex) for GA4.
- [ ] **GA4**: one event tag for the four e-commerce events, event name
  `{{Event}}`, *E-Commerce-Daten senden* from the data layer. One for
  `generate_lead` with the parameter `form_name`. One for `sign_up` and
  `newsletter_signup`.
- [ ] **Ads**: a conversion tag per action. `Kauf` takes value, currency and
  transaction id from the variables, and the buyer's hashed address through a
  *User-Provided Data* variable reading `user_data.sha256_email_address`
  (*Vom Nutzer bereitgestellte Daten einbeziehen* on the tag).
- [ ] **Names** that sort: `GA4 – purchase`, `Ads – Kauf`, `CE – purchase`,
  `DLV – ecommerce.value`.
- [ ] **Delete**: ~~the three UA tags~~ (gone already: workspace 16, read
  2026-12-18, holds 11 tags and none of them is UA), their settings variable
  `Google Analytics Settings` (id 9) and the variable `Datalayer URL` (id 18)
  if nothing reads it, `Course_Form_Sent` (tag 17, at phase 6 with its
  trigger).
- [ ] **Meta** (decided 2026-12-17: with this work, not later). Every Meta
  tag gets the consent requirement `ad_storage` under *Zusätzliche
  Einwilligungsprüfungen*, so nothing of Meta's loads for a visitor who
  refused:
  - the base tag (`init` and `PageView`) on every page, and on the
    `consent_update` event the site pushes, so that a visitor who accepts is
    counted on the page they accept on;
  - one tag per event of the table's last column, on the triggers above,
    each set to fire after the base tag (*Tag-Reihenfolge*);
  - `Purchase` with `value` and `currency` from the variables and the order's
    uuid as `eventID`, so a later server-side import can be matched to it.
  Custom HTML as today, or Meta's template from the gallery; either way the
  consent requirement is what today's tag lacks.
- [ ] **Meta's ads carry UTM parameters** (*URL-Parameter* on each ad):
  `utm_source=meta&utm_medium=paid_social&utm_campaign={{campaign.name}}`.
  Meta has no auto-tagging; without them GA4 files a Meta click under
  referral or direct, and the app's own record sees nothing.
- [ ] Leave the old Ads conversion tag firing until phase 6, for the overlap.

### Phase 3 as built (2026-12-18, workspace 16, not published)

Through Windsor, in the *Default Workspace* (16), the only one: Windsor
cannot make a workspace of its own. **Whoever publishes that workspace in
Tag Manager publishes this too**, so it should be the preview of phase 4.

| Kind | Name | Id | Fires on / reads |
|---|---|---|---|
| Variable | `DLV - ecommerce.items`, `DLV - form_name`, `DLV - method` | 39, 40, 41 | data layer v2 |
| Variable | `JS - Meta content_ids`, `JS - Meta num_items` | 42, 43 | the items' `item_id`s, their quantities added |
| Trigger | `CE - view_item`, `CE - add_to_cart`, `CE - begin_checkout`, `CE - sign_up`, `CE - newsletter_signup`, `CE - generate_lead` | 44 to 49 | the event |
| Trigger | `CE - generate_lead - kontakt`, `… - firmenschulung` | 50, 51 | the event and `form_name` |
| Trigger | `CE - consent_update` | 52 | the banner's choice, pushed on every load |
| Tag | `GA4 \| view_item, add_to_cart, begin_checkout` | 53 | 44, 45, 46; event `{{Event}}`, e-commerce from the data layer |
| Tag | `GA4 \| generate_lead` | 54 | 49; parameter `form_name` |
| Tag | `GA4 \| sign_up, newsletter_signup` | 55 | 47, 48; parameter `method` |
| Tag | `Meta \| Purchase` | 56 | 36; value, currency, `content_ids`, `num_items`, `eventID` the transaction id |
| Tag | `Meta \| InitiateCheckout`, `\| AddToCart`, `\| ViewContent` | 57, 58, 59 | 46, 45, 44 |
| Tag | `Meta \| Lead (Firmenschulung)`, `\| Contact (Kontakt)`, `\| CompleteRegistration` | 60, 61, 62 | 51, 50, 47 |
| Tag | `Ads Conversion - Anfrage Firmenschulung (generate_lead)`, `… - Kontaktanfrage (generate_lead)`, `… - Konto erstellt (sign_up)`, `… - Warenkorb (add_to_cart)`, `… - Newsletter-Anmeldung (newsletter_signup)` | 63 to 67 | 51, 50, 47, 45, 48; conversion id and label, no value, Conversion Linker on |
| Changed | `Meta Pixel` | 32 | All Pages **and** 52, once per page **by its own flag** (`window.viakMetaPageView`) |
| Changed | `Ads Conversion - Kauf (purchase)`, was `… - Kursbuchung (purchase)` | 37 | renamed with the action; nothing else |
| Deleted | `Google Analytics Settings` (UA), `Datalayer URL` | 9, 18 | read by nothing |

- **Every Meta tag requires `ad_storage`**, and each event tag calls `fbq`
  only if the base tag has defined it. The base tag fires on `gtm.js`,
  which the site's events follow in the queue (`tracking/head.blade.php`
  pushes `gtm.js`, `tracking/events.blade.php` after it), so it has run
  before them.
- **The pixel once per page**: the banner pushes `consent_update` on every
  load, so on that trigger alone a returning visitor would send `PageView`
  twice. Once per page, it fires on `gtm.js` for whoever accepted before,
  and on `consent_update` only for whoever accepts on this page. **Not by
  Tag Manager's *Einmal pro Seite***: the preview (2026-12-18) showed the
  pixel *Not Fired* on the first acceptance, trigger and consent both
  passed, because the `gtm.js` attempt that consent blocked had spent the
  page's one time. So the tag fires on every event of its triggers and its
  script runs `init` and `PageView` only while `window.viakMetaPageView` is
  unset. Tag Assistant therefore shows it *Fired* on each `consent_update`
  too; one `facebook.com/tr?…ev=PageView` per page is what counts.
- **Meta's automatic events off** (`fbq('set', 'autoConfig', false, …)`
  before `init`): it sent `SubscribedButtonClick` with the button's text on
  every click, and reads page metadata. Meta gets the events the site pushes
  and nothing it guessed. A
  visitor's **first** acceptance still comes after the page's own events,
  which Meta then misses on that page (*As built*, above).
- **The names follow the container's own style** (`GA4 | purchase`), not the
  `GA4 – purchase` proposed below.
- Not built: the user-provided data on `Kauf`, waiting for the policy. The
  Ads tags of the five actions were added once their labels were read.
- **The soft conversions carry no value** (*Only a purchase carries a value*,
  above), and no consent setting of their own: Google's tags follow Consent
  Mode, as tag 37 does.
- To look at in the preview: `GA4 | sign_up, newsletter_signup` sends
  `method` empty with the newsletter, which should leave the parameter out.

### 4. Test and publish

- [ ] Preview (Tag Assistant) on the live domain, banner accepted: each action
  fires its GA4 tag and its Ads tags once; **first run 2026-12-18**:
  `view_item` and `add_to_cart` fire GA4, Meta and (cart) the Ads tag once,
  with their e-commerce data; the pixel did not fire on a first acceptance
  (fixed, *Phase 3 as built*); `begin_checkout` not reached, as it comes on
  the address step behind the login. **Second run, same day, passed**: one
  `PageView` per page, on the first acceptance too; `ViewContent`,
  `AddToCart` (499 CHF, `14-080327`), and `begin_checkout` on the address
  step with GA4 and `InitiateCheckout`, each once. Meta also sent
  `SubscribedButtonClick`, its automatic events: switched off since
  (`autoConfig` false in the pixel), not previewed again; `Kauf` shows the order's net value
  and its uuid; a reload of the confirmation page fires nothing.
- [x] The same with the banner refused: Google's tags fire, consent reads
  *Abgelehnt*; **no Meta tag fires and nothing is requested from
  `facebook.net`**. **Passed 2026-12-18**: all four denied on every event;
  GA4 and `Ads Conversion - Warenkorb` fired; the pixel and every Meta tag
  under *Blocked by Consent Settings*; no request to Facebook, `fbq`
  undefined. An `_fbp` was there before the test though the saved choice
  refused: most likely from before version 13, when the pixel ignored consent
  (`autoClear` clears it when a choice changes, not on a later load).
- [ ] Meta's Events Manager, *Events testen*: each event arrives once,
  `Purchase` with its value in CHF.
- [x] Publish, with a version name and a note that points here. **Version
  15, *Conversion-Tracking Phase 3*, published 2026-12-19** (Christoph's go
  the same day). Version 14 exists and was never live as far as this doc
  knows; 13 is what was live before.
- [x] Live check, no preview: one `ev=PageView` per page, no
  `SubscribedButtonClick` (the `autoConfig` line, the one change not
  previewed), nothing to Facebook with the banner refused. **Passed
  2026-12-19**: accepted, one `PageView` on the first acceptance and on each
  page, `ViewContent`, `AddToCart` (899 CHF, `28-140127`), never a
  `SubscribedButtonClick`; refused, no request to Facebook, no script,
  `fbq` undefined.
- [ ] A day later: Ads shows the new actions as *Conversions werden erfasst*;
  GA4's realtime shows `purchase` with revenue.

### 5. GA4

- [ ] Settle which property is the one (decision 6); unlink the others from Ads.
- [ ] Key events: `purchase`, `generate_lead`. Remove `Course_Form_Sent`,
  `min_3_pages` and `file_download` from them.
- [ ] Currency CHF, time zone Zürich, data retention 14 months.
- [ ] **Unwanted referrals**: `checkout.stripe.com`, and TWINT's host if one
  shows up. Otherwise every card payment's sale is credited to Stripe instead
  of the ad or the search that brought the buyer.
- [ ] Custom dimension `form_name`. Enhanced measurement: form interactions off.
- [ ] Links: Google Ads (the one account), Search Console.
- [ ] Internal and developer traffic filtered.

### 6. Switch over and clear out

After two weeks in which `Kauf` and `Submit Course Application` ran side by
side and `Kauf` matched the dashboard's orders:

- [ ] `Kauf` **primary**. `Submit Course Application` secondary, its tag out of
  the container, the action removed a month later.
- [ ] Secondary or removed: `… Course_Form_Sent`, `… file_download`,
  `… klick_email_adresse`, `… klick_telefonnummer`,
  `… seiten_sitzung___3_seiten`, the two `(Alle Websitedaten)`.
- [ ] Each campaign's own goal setting: account default, no goal of its own
  that still holds the three-pages event.
- [ ] `Deploy.md`: cutover step 7 still describes the form-submit trigger.

### 7. Four weeks later

- [ ] Reconcile one month: `Kauf` in Ads and `purchase` in GA4 against the
  orders in the dashboard. GA4 and Ads will be lower (refused cookies,
  blockers); the gap is the argument for or against enhanced conversions and
  an offline import from the stored `gclid`.
- [ ] **Bidding.** Ads saw three sales in 90 days. *Maximize conversions* on
  `Kauf` alone has too little to learn from. Decide then, with clean numbers:
  manual CPC or *Klicks maximieren* until volume is there, or enquiries and
  the basket made primary with deliberate values.
- [ ] Remarketing lists from `view_item` and `add_to_cart` without `purchase`.

## Decisions

| # | Question | Recommendation, or the answer |
|---|---|---|
| ~~1~~ | ~~Two Ads accounts on one site: keep both, or move *3D Software*'s campaigns into VIAK's account?~~ | **Answered 2026-12-17 (Christoph): VIAK's account, 151-550-1040, stays; *3D Software*'s goes** (phase 0) |
| ~~2~~ | ~~One `Kauf` with the whole net value, or courses and licences apart?~~ A licence is resold at a small margin, a course is not, so revenue overstates what a licence sale is worth | **Answered 2026-12-17: one `Kauf` for now**; GA4 splits by `item_category` anyway. Split, or send margin, only when bidding goes by value |
| ~~3~~ | ~~Enhanced conversions: the buyer's hashed e-mail to Google with the purchase, which recovers sales that cookies miss~~ | **Answered 2026-12-17: yes**, and the Datenschutzerklärung is extended for it |
| ~~4~~ | ~~Is a Firmenschulung enquiry a primary conversion?~~ | **Answered 2026-12-17: secondary, for now** |
| ~~5~~ | ~~Does VIAK run Meta ads?~~ | **Answered 2026-12-17: yes, on and off, not constantly.** So Meta is part of this work: consent on the pixel and the events of the table |
| 6 | Which GA4 property stays? | The one behind `G-KS5702S844`, once it can be read |
| ~~7~~ | ~~The newsletter signup as a soft conversion?~~ | **Answered 2026-12-17: yes**, `newsletter_signup`, secondary in Ads |

## Ids

| | |
|---|---|
| Container | `GTM-M3L7WVP` |
| GA4 | `G-KS5702S844` |
| Ads, the one that stays | account 151-550-1040 (VIAK), conversion id `940420705`; old action label `Aa4HCPPes78CEOHctsAD` |
| Ads, to be closed down | account 317-836-5496 (*3D Software*), no conversion tracking |
| Meta pixel | `1348356603888166` |
| Tag Manager in Windsor | account `6003807049` (*ViAk*), container id `44491136` |
| Labels, conversion id `940420705` | `Kauf` (was `Kursbuchung`) `IIytCJKGx84dEOHctsAD`; `Anfrage Firmenschulung` `t-1iCKaTxM8dEOHctsAD`; `Kontaktanfrage` `SCpdCP7buc8dEOHctsAD`; `Konto erstellt` `rQhtCI7guc8dEOHctsAD`; `Warenkorb` `rSA0CMnluc8dEOHctsAD`; `Newsletter-Anmeldung` `w-u0COrdvM8dEOHctsAD` |
| New actions, created 2026-12-18 | `Anfrage Firmenschulung` 7951419814, `Kontaktanfrage` 7951248894, `Konto erstellt` 7951249422, `Warenkorb` 7951250121, `Newsletter-Anmeldung` 7951298282 |
