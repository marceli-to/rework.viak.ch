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

## What is set up today (measured 2026-12-17)

### The site

| Piece | State |
|---|---|
| Consent Mode v2, all four signals `denied` by default, the banner grants per category | built, live (`tracking/head.blade.php`, `cookie-consent.js`); the live page sends it |
| The container `GTM-M3L7WVP` in `<head>`, production only | live, the homepage loads it |
| `purchase` in `dataLayer` on the confirmation page: once per order, net value, `transaction_id`, items with `item_category` Kurs / Laptop / Lizenz | built 2026-12-14 ([[PurchaseEvent]]). **Nothing in the container reads it** |
| `generate_lead`, `sign_up`, `add_to_cart`, `begin_checkout`, `view_item` | **not built**. The site pushes no soft conversion at all |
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

- [ ] **A flashed event**, rendered once by the site layout: a small
  `Tracking::push()` into the session that the next page turns into a
  `dataLayer.push`, the way [[CheckoutSession]] hands over `purchase`. The
  three below use it.
- [ ] `generate_lead` from [[ContactController]] and [[TrainingController]].
  **Not on the honeypot branch**: both answer `sent` to a bot too, so the
  event needs its own flag, not the existing flash.
- [ ] `newsletter_signup` from [[NewsletterController]], the same way: not on
  the honeypot branch, and not when Mailchimp refused the address, which the
  visitor is thanked for all the same.
- [ ] `sign_up` from [[RegisterResponse]]. An account VIAK creates in the
  dashboard, or an invitation accepted, is not one.
- [ ] `add_to_cart` in `site/stores/basket.js` (`add()`, `addLicence()`), with
  the item as `/api/basket/price` returns it.
- [ ] `begin_checkout` on the address step, `view_item` on the course and the
  licence page.
- [x] **Step 3 of `11-tracking.md`** (built 2026-12-18, *Step 3 as built*
  there): `gclid`, `gbraid`, `wbraid`, `fbclid`, `msclkid`, `utm_*`, the
  referring host and the landing page kept in the session and copied onto the
  `Checkout`, the `LicenceOrder` and a new `User`. The only record that sees
  buyers who refuse cookies, and what a later offline import into Ads would
  be built from. It remembers a visit for two hours, not a click for ninety
  days.
- [ ] **Enhanced conversions** (decided 2026-12-17): `purchase` carries
  `user_data.sha256_email_address`, the buyer's address trimmed, lower-cased
  and hashed on the server, so the plain address never sits in `dataLayer`
  where every tag of the container could read it. Google's tags send it only
  with `ad_user_data` granted.
- [ ] **The Datenschutzerklärung** (`site/contact/_imprint.blade.php`) names
  it: a hashed e-mail address goes to Google Ads with a purchase, with
  marketing consent. The banner's *Marketing* text may need the same half
  sentence. **Before** the tag that sends it is published.
- [ ] **A way to test before publishing.** GTM loads in production only, so a
  new tag can be watched there only with a real order. Either a flag that
  lets staging load the container (with GA4's developer-traffic filter on),
  or one real test order, by invoice, cancelled in the dashboard afterwards.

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
  rebuild *3D Software*'s campaigns in it and pause them in 317-836-5496. Campaign work, for whoever runs the campaigns; a campaign's
  history does not move with it. Final URLs straight to
  visualisierungs-akademie.ch, not through 3d-software.ch's redirect
  (`Open-Questions.md` #86).

### 1. The app's events

- [ ] The list above, deployed. Check in the browser console on the live site:
  `dataLayer` holds the event after each action.

### 2. Google Ads: the conversion actions

Windsor can create and change them (`create_conversion_action`,
`update_conversion_action`), so this can be done from a Claude session, each
change confirmed first. Created as **secondary**, so nothing changes yet.

- [ ] In 151-550-1040: rename `Kursbuchung` to `Kauf` (it counts licences
  too); value *unterschiedliche Werte*, count *jede*, data-driven attribution.
  Set it secondary until phase 6.
- [ ] In 151-550-1040: `Anfrage Firmenschulung`, `Kontaktanfrage`, `Konto
  erstellt`, `Warenkorb`, `Newsletter-Anmeldung`, as in the table, count
  *eine*, no value, all secondary and staying so.
- [ ] Nothing in 317-836-5496: that account goes (phase 0).
- [ ] Note each action's conversion id and label (*Tag einrichten → Google Tag
  Manager verwenden*) under *Ids*, below.
- [ ] Enhanced conversions: accept the customer data terms in the account and
  switch them on for `Kauf`, method *Google Tag Manager*.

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
- [ ] **Delete**: the three UA tags and their settings variable, `Course_Form_Sent`.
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

### 4. Test and publish

- [ ] Preview (Tag Assistant) on the live domain, banner accepted: each action
  fires its GA4 tag and its Ads tags once; `Kauf` shows the order's net value
  and its uuid; a reload of the confirmation page fires nothing.
- [ ] The same with the banner refused: Google's tags fire, consent reads
  *Abgelehnt*; **no Meta tag fires and nothing is requested from
  `facebook.net`**.
- [ ] Meta's Events Manager, *Events testen*: each event arrives once,
  `Purchase` with its value in CHF.
- [ ] Publish, with a version name and a note that points here.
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
| New labels | `Kursbuchung` / `Kauf`: `IIytCJKGx84dEOHctsAD`; the others to fill in, phase 2 |
