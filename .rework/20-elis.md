# 20 — eLIS: Rhino licences out of McNeel's warehouse (live, every delivery by the button)

eLIS is McNeel's licence warehouse for resellers. VIAK buys Rhino licences in
packs, holds them there as stock, and a person hands each one to its customer in
the eLIS app. It has a Remote API. This document is the reference for
automating that step: what the API does, what VIAK's warehouse looked like when
it was measured, and what is still to decide.

## Status

| | |
|---|---|
| Written | 2026-12-17 (Christoph), the day McNeel Europe sent the documentation |
| Built | 2026-12-17 on branch `swops-elis`: `app/Swops/Elis`, the *Freigabe* step and the button on the Software Ops dashboard, tests against a fake warehouse. Off without `ELIS_KEY`; its mode follows Software Ops' (`Elis::mode()`, 2026-12-18). See *As built* and `app/Swops/README.md`, *eLIS* |
| Live | **since 2026-12-18 about 15:00**: merged and deployed (master `ae288ee8`), the new `ELIS_KEY` in production's `.env`, mode `approve` (Software Ops in shadow). First delivery by the button 15:17, order 013180. See *Live* |
| Measured | read-only against VIAK's production warehouse, `GET` only, 2026-12-17 about 15:34 to 15:41; again 2026-12-18 with the new key (see *The numbers the team types*) |
| Not tried | `POST /orders/returns`, and a refused duplicate invoice number. `POST /orders` is tried since 2026-12-18 (*Live*). The sandbox is **skipped** (Günes, 2026-12-18): its sign-in leads nowhere, and the first deliveries are real orders by the button in `approve` |
| Decided | 2026-12-17 (Günes): automate it inside Software Ops, first every delivery approved by a button (`approve`), then automatic below a cap (`alone`). See *The design*. 2026-12-18 (Günes): eLIS's number is our **invoice** number, no sandbox |
| Waiting on | questions 3 to 7 at the end; 89 and 90 in `Open-Questions.md` are answered, 91 still open |

**It corrects `05-licences.md`**, *Fulfilment is manual, and there is no
reseller API* (2026-09-17): for McNeel there is one. For every other maker that
section holds.

**Where it would be built: Software Ops** (`app/Swops`, its `README.md`). The
eLIS path exists there already, as a path a person runs:
`SupplierPath::forManufacturer()` sends every maker starting with *McNeel* to
`elis`, `config('swops.by_hand_deadlines.elis')` gives a paid line one working
day to be ticked *Versendet*, and `HandLines` / `NextStep` report it as *Über
eLIS liefern* and *eLIS-Lieferung überfällig*. Software Ops' design lives in
viak-docs (`automation/sales-hub`), which was not on the machine this was
written on: what is below has not been set against `contract.md`.

## The terms

The API names things differently from the eLIS app:

| eLIS app | Remote API | Here |
|---|---|---|
| Warehouse | Group | VIAK is `0-4-26` |
| Shipper | User | the person who delivers |
| Shipment | Order | one delivery, to a customer or to another group |

`0-4` is the group VIAK's stock comes from and goes back to, `0` the one that
owns the Rhino products (107 of the 115 in the system; 7 belong to `0-4`, one
to `0-4-186`). That `0-4` is McNeel Europe is a reading of who sent the
documentation, not something the API says.

## Access

| | |
|---|---|
| Address | `https://elisapi.mcneel.com` |
| Sandbox | `https://elisapi.mcneel.com/sandbox`, with a made-up warehouse created at `https://elis.mcneel.com/sandbox/`. It has its own key: the production key gets 401 there. **Creating the warehouse is untried**: the page asks for a Google sign-in and, by Günes on 2026-12-18, leads nowhere after it. The API side is there (`/sandbox/inventory` answers 401 without a key, an unknown path under `/sandbox` 404). To ask McNeel (sales.eu@mcneel.com) |
| Sign-in | the header `Elis-Api-Key` on every request. One key per warehouse, and it reads and writes: there is no read-only key |
| Switching it on | eLIS app, the name at the top right, *Warehouse Settings*, *Enable Remote API*; the key under *Actions > View Remote API Key*. On for VIAK as of 2026-12-17 |
| The key here | `ELIS_KEY`, new 2026-12-18: in production's `.env` (the one before it kept as `.env.bak-elis-20261218`) and in the local `.env`, where the fake is bound whatever it holds; read-only probes from a dev machine use it. `.env.example` and `Deploy.md` name the setting, never the key |
| Language | `Accept-Language` decides the product names (`de` gives *Rhino 9 - Kommerzielle Lizenz*). Without it, US English |
| Bodies | JSON in and out. `POST` takes its arguments as a JSON body |
| Documentation | McNeel's Google Doc *Remote API Overview*, id `17aDdFa_8tpJrKbhWi-09-VfPRTWeup2cstWfuNMSon8`, sent 2026-12-17 in the mail thread *eLIS Remote API – documentation* (sales.eu@mcneel.com). The forum thread the mail also names, `discourse.mcneel.com/t/enable-remote-api-key/56612`, is 404 without a sign-in and was not read |

Three things the documentation does not say, or says wrongly:

- **The address in the documentation is wrong.** Its link goes to
  `/remote-api/`, which is 404. The paths hang directly off the host.
- **A 401 repeats the key it was sent.** The body of
  `error_security_invalid_api_key` carries `"details": "API Key Sent: <the
  key>"`. Whatever calls eLIS must never log or show a 401's body. Found by
  sending the production key to the sandbox address, which printed the key
  into that session's output: **the key is to be replaced** (question 3 below).
- **A missing object is `200` with `null`**, not 404 (`/orders?id=1`). A path
  that does not exist is 404 with an HTML page; an error is JSON with `error`,
  `description` and `details`, though the 401 is sent as `text/html`.

## What it can do

| Call | What it gives | Tried |
|---|---|---|
| `GET /inventory` | per product the count of licences `valid`, `offline`, `returned`, `exchanged` | yes |
| `GET /licenses` | every licence in stock: `id`, `serialNumber`, `productId`, `licenseKey`, `offline`, `returned`, `exchangeLicenseId`, `ancestorLicenseId` | yes |
| `GET /licenses?orderId=` | the licences of one delivery | yes |
| `GET /licenses?customerId=` | a customer's licences | yes |
| `GET /licenses?email=` | the same by the customer's address | no |
| `GET /licenses?groupId=0-4-26&invoiceNumber=` | the licences delivered under one of our invoice numbers | yes |
| `GET /orders` | the 100 newest deliveries: `id`, `date`, from and to (group or customer), `userId`, `invoiceNumber`, `remarks`, `exchangeId`, `isReturn` | yes |
| `GET /orders?id=`, `?customerId=`, `?email=` | one delivery, or a customer's | `customerId` yes |
| `GET /products?id=` | one product with its names in every language, download, licence agreement and support addresses, and what it can be exchanged for | yes |
| `GET /products?groupId=*` | all 115 products of the system | yes |
| `POST /orders` | **delivers**: `quantities` (`{"R90": 2}`, several products in one call) to `toCustomer` (`email` required; `firstName`, `lastName`, `companyName`, `countryId`, `preferredLanguageId`, `phoneNumber`, `address` optional) or to `toGroupId`. Optional `invoiceNumber` (must be new for the group), `remarks`, `notifyCustomer` (default true: eLIS mails the customer), `attachments` (base64, 2 MB at most, sent with that mail). Answers with the order and its licences, keys included | **no** |
| `POST /orders/returns` | **takes back**: `licenseIds` from `fromCustomerId` or `fromCustomerEmail`, optional `invoiceNumber` and `remarks` | **no** |

What it cannot do:

- **Buy stock.** The packs arrive as orders from `0-4` to VIAK, made on
  McNeel's side. No call asks for one.
- **Exchange a version** (Rhino 8 for 9). The error list knows exchanges
  (`error_data_license_not_exchangeable`), no documented call makes one, and
  `GET /exchanges` is 404.
- **Read a customer.** `/customers`, `/groups` and `/users` are 404. A
  delivery names its customer by an id only; the way in is the address we
  already have.
- **Page through the deliveries.** `/orders` is the newest 100 and nothing
  else: `offset`, `page`, `limit`, `start`, `count`, `before`, `date`,
  `groupId` and `invoiceNumber` on it were all ignored. An older delivery is
  reached by its id, its customer, or through `/licenses` by invoice number.
- **Anything but McNeel.** V-Ray, Cinema 4D and the rest are not in eLIS.

`GET /products` without an argument is empty for VIAK (it lists what a group
owns as a maker), so the catalogue is `?groupId=*`.

## What VIAK's warehouse looked like (2026-12-17)

**Stock**, at 15:41:

| Product | Name | In stock |
|---|---|---|
| `R90` | Rhino 9 - Kommerzielle Lizenz | 50 |
| `R90U` | Rhino 9 - Kommerzielles Upgrade | 30 |
| `R90-E` | Rhino 9 - Studentenlizenz | 1 |
| `R90U-E` | Rhino 9 - Studenten-Upgradelizenz | 2 |

At 15:35 it was 47 `R90` and three `R80` counted as *returned*. At 15:36 the
three were exchanged for Rhino 9 under VIAK's own eLIS user, while the
measuring ran; see *Exchanges* below.

**A licence in stock seems to have no key.** `licenseKey` was `null` on the
one stock licence whose fields were printed (of 80; the others were only
counted) and filled on all 24 delivered ones that were looked at. If that
holds for all, the key comes into being with the delivery.

**Deliveries.** The 100 newest orders reach back to 2026-11-03, six weeks:

- 86 went to customers, 14 moved between groups.
- Those 86 carried **191 licences**: 166 `R90U`, 12 `R90`, 9 `R90U-LAB`,
  3 `R90U-E`, 1 `R90-E`. Rhino 9's upgrade is nearly all of it.
- 63 of the 86 were a single licence; the rest 2 to 9, one of 18 and one of 27.
- By week (45 to 51): 5, 7, 4, 10, 26, 19, 15.
- All 94 orders made on VIAK's side carry one and the same user.

**Every delivery to a customer already carries an invoice number**, typed by
hand: 82 as `R` and four digits (2026-11-03 to 12-17), and **four as six
digits, from 2026-12-15**, the day after production started, which is the
shape of this site's order and invoice numbers. So the link from an eLIS
delivery to our order exists today, and `/licenses?groupId=0-4-26&invoiceNumber=`
reads it back.

**The numbers the team types** (measured 2026-12-18, read-only, with the new
key). The six-digit ones are our **invoice** numbers, never order numbers. Each
eLIS delivery came a few minutes before the team ticked that order *Versendet*
(eLIS dates are UTC):

| eLIS delivery (Swiss time) | Number in eLIS | Invoice of order | Ticked *Versendet* |
|---|---|---|---|
| 15 Dec 10:18 | 000617 | 013169 | 15 Dec 10:22 |
| 16 Dec 10:50 | 000620 | 013172 | 16 Dec 10:52 |
| 17 Dec 09:38 | 000618 | 013170 | 17 Dec 09:39 |
| 17 Dec 09:45 | 000621 | 013173 | 17 Dec 09:47 |

The other customer deliveries since 2026-12-14 carry `R` and four digits:
old-shop orders still being worked off (whether the old shop's order or invoice
numbers was not checked). Nothing is filed under 013169 in eLIS. A number eLIS
holds nothing under answers `200` with `[]`. No invoice in production belongs
to more than one licence order, and a free order has none.

**Stock arrives in packs.** Six orders from `0-4` between 2026-11-25 and
12-14, each with an invoice number of the shape `ME00-000000`; the three that
were opened held 50 licences each (two of `R90U`, one of `R90`). At 166
upgrades in 44 days, a pack of 50 lasts about thirteen days on average, and
less than a week at the pace of week 49.

**Exchanges.** Two were seen, 2026-11-26 and 2026-12-17 15:36. Each is four
orders within 17 seconds, between VIAK and `0-4`, all with an `exchangeId` and
none with an invoice number; the one of 12-17 gave three `R80` and received
three `R90`. Done in the eLIS app.

## Our articles and theirs

Nothing joins a `licence_variants.sku` to an eLIS product yet. Read off the
names, from `database/data/licences.json` (the dashboard may have moved on
since):

| Our article | Licence | eLIS product | In stock 12-17 |
|---|---|---|---|
| `RHN-1003` | Rhinoceros 9, Vollversion | `R90` | 50 |
| `RHN-1013` | Rhinoceros 9, Upgrade (Promo) | `R90U` | 30 |
| `RHN-1091` | Rhinoceros 9, EDU | `R90-E` | 1 |
| `RHN-1092` | Rhinoceros 9, EDU Upgrade | `R90U-E` | 2 |
| `RHN-1093` | Lab license 30 seats | `R90-LAB`? | 0 |
| `RHN-1094` | Lab license 30 seats Upgrade | `R90U-LAB`? | 0 (9 delivered since November) |
| `RHN-1002` | Rhino 8 Vollversion | `R80` | 0 |
| `RHN-1012` | Rhino 8 Update | `R80U` | 0 |
| `RHN-1121`, `RHN-1122` | Bongo 2, Vollversion and Update | `B20`, `B20U` | never stocked |

The two Lab rows are a guess: eLIS also has `R90x30` (*Kommerzielle Lizenz, 30
Anwender*), and whether one `R90-LAB` is the whole lab of 30 is not in the API.
VIAK confirms the table before anything delivers by it (question 4).

## What an automation would do

A sketch to decide against, nothing more.

1. **The trigger** is Software Ops' own: a paid line whose path is `elis`
   (or, since `Open-Questions.md` #2 came back *both, VIAK decides per order*,
   a person's go on an unpaid one).
2. **Check the stock** (`GET /inventory`) for every product of the order. Short
   of one: hand the order to a person, deliver nothing of it.
3. **Deliver** with one `POST /orders`: the quantities of all eLIS lines of the
   order, `toCustomer` from `LicenceOrder::deliveryEmail()` and the invoice
   address (name, company, `countryId`, `preferredLanguageId: de`), and
   **`invoiceNumber` our invoice number**, as the team types it today (first
   written as the order number; corrected 2026-12-18, see *The numbers the team
   types*).
4. **Record** the eLIS order id on the line and tick *Versendet*. The answer
   carries the licence keys; nothing needs to keep them (`05-licences.md`, *we
   never hold a licence key*, can stay true), eLIS has them under the invoice
   number.
5. **Warn on low stock**, since stock cannot be bought through the API: a
   threshold per product and someone who is told.

What makes it safe to build:

- **`invoiceNumber` is the guard against delivering twice.** eLIS refuses a
  second order with the same number (`error_data_duplicate_invoice`), so a
  retried job cannot hand out a second set of licences, provided one order is
  one call. An order delivered in two parts would need two numbers.
- **Nothing reaches the production warehouse from a prototype**, the same rule
  as Run My Accounts (`03-invoices.md`): a fake outside production, the
  sandbox for the first real calls, and a shadow run first, as Software Ops
  does for ComLine.
- **A delivery is not undone by deleting.** It is taken back with
  `POST /orders/returns`, which the customer's licence has to allow
  (`error_data_not_returnable`). `CancelLicenceOrder` refuses an order with a
  line already sent, so there is no flow today that would need it.

What it would change for the customer: for Rhino, and only for Rhino, the
licence could arrive minutes after the payment. The copy that promises no
time (`13-checkout.md`) would still be right, and *Meine Lizenzen* stays a
purchase history (`05-licences.md`: **do not "fix" it later without asking**),
although `/licenses?email=` could now show serial numbers.

## What VIAK's mailbox shows (2026-12-17)

Searched in the mailbox export of `baumberger@viak.ch` (which receives `hallo@`),
12,166 mails from 2025-12 to 2026-11-03. The file holds customer data and stays
outside the repo.

- **eLIS's mail to the customer** (two seen, where VIAK itself bought from Asuni):
  from `sales@mcneel.com` under the shipper's name, `Reply-To` the shipper, subject
  *McNeel Electronic License Delivery*, **in English** to a Swiss customer. It shows
  *Delivered To* (name, company, country, address), *From* (the shipper's company,
  address, phone, mail), *Shipment*, *Date*, **Sales Order** (our `invoiceNumber`),
  **Remarks** (our `remarks`, so the customer reads them), and per licence the
  product, download, licence agreement and support links, key and serial. A 2021
  screenshot from another reseller has the same layout.
- **VIAK gets a copy of every delivery**: *eLIS - Outgoing Shipment* and *eLIS -
  Ausgehende Lieferung* to the shipper user (customer, products, invoice number, a
  link to the delivery). About 100 between 2025-12 and 2026-11, against 86 in the
  six weeks after Rhino 9 came out.
- **VIAK did not rely on eLIS's mail alone.** After the delivery the team sent its own
  *Lizenzlieferung: Rhinoceros® 8*: thanks for the payment, the licence came in a
  separate mail from McNeel, check the spam folder, here are serial and key again,
  then the Rhino course, sometimes a CHF 50 course voucher. An older template (Oliver
  Schmid, 2024) gives the reason: *"Es kommt vor, dass die Lizenzmails geblockt
  werden."* Customers also come back months later without their key (one in
  2026-06 for an order of 2024).

## The design (decided 2026-12-17)

Decided by Günes in a design conversation; what is marked *(call)* was proposed and
not contradicted, and is the builder's to change with a reason.

### What it is for

A person hands every Rhino licence to its customer in the eLIS app today: 86
deliveries in the six weeks to 2026-12-17, nearly all of them one Rhino 9 upgrade.
The automation takes that step off the team for the ordinary order, keeps a person
on the unusual one, and gets the licence to the customer minutes after the payment.

**Anti-goals.** A licence delivered twice, or delivered to an order that was not
paid. Anything reaching the production warehouse from a prototype or a test. The site
holding licence keys (`05-licences.md`, *we never hold a licence key*, stays true).

### Where: Software Ops

Built inside `app/Swops`, as a new rule for the lines whose path is `elis`
(`SupplierPath::forManufacturer()`, McNeel). It uses Software Ops' intake (the
payment event), its outcome log and history, its order page, and its shadow
recording. Considered and not taken: a separate listener and job in the app with a
button in the Vue dashboard. It could go live sooner, but it would be a second
automation on the same order with its own way of testing without delivering, and
Software Ops would keep handing the same lines to a person.

The Software Ops design in viak-docs (`automation/sales-hub`: `contract.md`,
`operations.md`, `dashboard-design.md`) gets the new rule and the eLIS track, so the
two stay in step. Today `other_supply_path` sends eLIS lines to a person with the
others; with this rule eLIS lines leave that hand-on (Epic, Avangate and direct stay
in it).

### Two phases, as the contract's modes

The delivery is a new write operation, `deliver_elis` *(call: the name)*, and follows
`operations.md`'s hard rule 7, *mode per write operation* (`shadow`, `approve`,
`alone`), rather than a scheme of its own *(call, after the builder check: the two
phases Günes chose are exactly `approve` then `alone`)*:

| Phase | Mode | On payment | The button |
|---|---|---|---|
| first | `approve` | Software Ops decides what it would deliver and records it as an action **waiting for approval** (what it would deliver, why), delivers nothing | **is the approval**: a person checks and delivers for real |
| later | `alone` | delivers on its own when nothing below asks for a person | delivers the orders that wait for a person (those stay in `approve` per case) |

So the *Freigabe* step means what it means in `dashboard-design.md`, the approval of
an action in `approve` mode; that file's "entfällt" for eLIS changes. Approvals in
Slack (planned for phase 2 there) are not needed: the button on the order page is the
approval. The switch to `alone` follows the contract's learning rule (*Approvals*:
e.g. 20 approvals in a row without a change), and only a person makes it. The rest
of Software Ops stays in `shadow`; this is its first operation that does something
for real, and in the first phase it is always a person who lets it.

**The phases follow Software Ops' own mode** (Günes, 2026-12-18, replacing the
setting `SWOPS_ELIS_MODE` the build first had): `approve` while Software Ops runs
in shadow, `alone` once it runs live, off while it is off or no `ELIS_KEY` is set.
So eLIS goes automatic together with the ComLine rules and cannot be staged apart
from them; rule 7's mode per operation is set aside for it on purpose. Emptying
`ELIS_KEY` stops eLIS alone.

### When a person decides (the *Freigabe*)

In `alone`, an eLIS order waits for the button when any of these holds:

- **more than 10 licences** of eLIS products in the order, `swops.elis.max_quantity`
  *(10 decided; a setting so VIAK can move it)*. In the six weeks measured, two
  deliveries were above 9 (18 and 27);
- **a Lab or EDU line** (`R90-LAB`, `R90U-LAB`, `R90-E`, `R90U-E` and their
  successors): the Lab mapping is not confirmed (question 4) and EDU needs a person to
  check the student status. **The first release ships with the Lab articles
  unmapped** *(call)*, so the button refuses them too and a Lab order stays in the
  eLIS app until VIAK confirms the table;
- **the order is not paid**, an order on invoice VIAK chooses to deliver before the
  payment (`Open-Questions.md` #2): the button works on it, the automation never does;
- **a product of the order has no eLIS product** in the article table;
- **stock is short** for any product of the order (then the button cannot deliver
  either, see below);
- the order is frozen or cancelled, as for ComLine.

The rule delivers **all eLIS lines of an order in one call or none of them**. Lines
on other paths in the same order go on as today.

### The delivery

One `POST /orders` per order:

- `quantities`: the eLIS product of each line by the article table, summed.
- `toCustomer`: `email` from `LicenceOrder::deliveryEmail()`, `firstName`,
  `lastName`, `companyName` and `countryId` from the order's invoice address,
  `preferredLanguageId` from the order's language, else `de` *(call; whether eLIS
  then writes its mail in German shows with the first real deliveries)*. When
  *Lizenzen an* differs from the buyer, eLIS gets the recipient's email with the
  invoice address's name and company: left so (Günes, 2026-12-18; question 6).
- `invoiceNumber`: **our invoice number**, as the team types it today (Günes,
  2026-12-18; first written here as the order number, which the team never typed:
  see *The numbers the team types*). A free order has no invoice and goes under its
  order number. eLIS refuses a second order with the same number
  (`error_data_duplicate_invoice`, documented, not yet seen), which makes a retried
  job safe *(calls below, after the builder check)*:
  - **Before every delivery**, that number is looked up in eLIS
    (`/licenses?groupId=0-4-26&invoiceNumber=`). Something found: nothing is
    delivered, the order goes to a person (*"in eLIS schon geliefert"*). Only that
    number: a lookup under the order number as well would find nothing, since the
    team never used it (Günes, 2026-12-18).
  - **A refused duplicate** on the call itself (a retry after a timeout) is read back
    the same way. It counts as delivered only if products and quantities match the
    order exactly; then the lines are ticked and our mail goes out if it has not.
    Anything else goes to a person, nothing is ticked.
  - **An order with some eLIS lines already ticked** is not delivered by Software Ops
    or the button: a person finishes it in the eLIS app. One order, one eLIS
    delivery, one number.
- `remarks`: empty *(call)*: the customer reads them.
- `notifyCustomer`: true. **eLIS sends the licence** (decided).
- `attachments`: none *(call)*. Our invoice goes out by our own mails as today.

Before the call, `GET /inventory` for the order's products. After it:

- the eLIS order id is stored on the order (Software Ops' state) *(call: where)*;
- every eLIS line is ticked *Versendet* (`dispatched_at`, `dispatched_by` the person
  who pressed, none for Software Ops) the same way the dashboard's tick does, so the
  app, `LicenceOrderItemObserver` and the history see a real fact;
- **our mail** goes out (below);
- the licence keys in the answer are **not stored and not logged**. Neither is the
  body of any error: a 401 repeats the API key.

### Our mail to the customer

**eLIS plus a short VIAK mail without the key** (decided). Sent once per delivery,
after the eLIS call succeeded, in the order's language, from the site like its other
licence mails:

> Your Rhino licence has just been delivered by McNeel, in a mail from
> sales@mcneel.com (not by its subject: eLIS may title it in German). If it is not in your
> inbox, please check the spam folder. Questions: reply to this mail.
> *Rhino courses, with a link to the Rhino page of the website*.

The wording is VIAK's to approve. **No course voucher for now** (VIAK, 2026-12-18):
the mail keeps the upsell line with the link to the Rhino page. If a customer loses the mail, the team finds the key in eLIS by the
address (`/licenses?email=`).

### Stock

- No call buys stock: packs stay a person's order with McNeel Europe.
- **Short of stock**: the order waits, the *Freigabe* step shows *hängt* with
  "Kein Lager: R90U (0)", the button is disabled, nothing of the order is delivered.
- **Low-stock warning** at 10 licences left per product, `swops.elis.low_stock`
  *(call)*, as a Software Ops alert on the dashboard and a mail to the VIAK mailbox
  (`baumberger@viak.ch`, VIAK 2026-12-18). Read
  from `GET /inventory` on every delivery and once a day.

### On the dashboard

The order page and the list keep their 5-column grid. An eLIS line today shows
*Bezahlt*, a hatched block across the three middle columns (*Bestellt bis Lizenz,
von Hand*) and *Geliefert*. The hatched block becomes a real step, **Freigabe**,
spanning the same three columns, with the usual states (wartet, hängt, erledigt,
erledigt by Software Ops). *Geliefert* stays in column 5, aligned with ComLine.

```
                     Bezahlt   Bestellt  Bestätigt  Lizenz   Geliefert
12873  V-Ray         ███████   ███████   ███████    ░░░░░░░  ░░░░░░░
12874  Rhino 9 Upg.  ███████   ▓▓▓▓▓▓▓▓▓ Freigabe ▓▓▓▓▓▓▓▓▓  ░░░░░░░
12875  Epic          ███████   ╱╱╱╱╱╱╱ von Hand ╱╱╱╱╱╱╱╱╱╱  ░░░░░░░
```

On the order page (the large track):

```
Bezahlt       Freigabe                              Geliefert
erledigt      wartet · Team                         noch nicht
TWINT         2× R90U · an Lager 30                 über eLIS
17.12. 14:02  [ Über eLIS liefern ]
              Vorschlag 14:02: 2× R90U liefern ›
```

and once delivered: *Freigabe* erledigt by the person or Software Ops with its time,
*Geliefert* erledigt with the eLIS delivery number and "Mail an Kunde ✓".

- **The button is on the order page only**, inside the *Freigabe* step, never in the
  list. It asks once before it delivers *(call)*, and is disabled while stock is short
  or the order is cancelled.
- The proposal line is the existing decisions link: what Software Ops would deliver and why.
- Our mail goes into the order's history, not into a step.
- The legend's *von Hand, nicht automatisiert* stays for Epic, Avangate and direct.
- The dashboard is read-only today; the button is its first write: a `POST` route
  under the same `auth` and `role:admin`.

### Safety, and the way to production

1. **A fake eLIS client** outside production, as Run My Accounts is mocked
   (`03-invoices.md`); tests run against it.
2. ~~**The sandbox** for the first real calls~~ **Skipped** (Günes, 2026-12-18): its
   Google sign-in leads nowhere, and the button tried locally against the fake does
   what it should. What the sandbox was to show comes with the first real orders
   instead: eLIS's answer to `POST /orders` (`licences` or `licenses`, both read),
   whether its mail is German, and a refused duplicate, if ever. Question 6 is
   settled without it (*The delivery*).
3. **Production in `approve`**: real deliveries only by the button, each an approval of Software Ops' proposal. The first: a paid order of one licence, with the team keeping its hands off it in the eLIS app.
4. **`alone`** once the approvals have a good record (the learning rule), switched by a person.

The production key is replaced first (question 3) and goes into `.env` as
`ELIS_KEY`, with `.env.example` and `Deploy.md` updated when the code reads it.

### Left to the builder

The class and table layout inside Software Ops, where the eLIS order id is stored,
the setting names marked *(call)*, the article table's form (a column on
`licence_variants` or a map in Software Ops' articles), the wording of the alert
texts, and how the shadow comparison is reported (`swops:report` is the obvious
place).

### As built (2026-12-17)

What the builder decided where the design left it open; `app/Swops/README.md` (*eLIS*) is the reference for running it.

- **Rule 6** (`Elis\ElisRule`) runs beside rule 1 on the payment event. It records a proposal in both modes and never calls eLIS; in `alone` it queues the delivery for after the event's transaction.
- **`Elis\Deliverer`** is the write operation `deliver_elis`, called by the button and by that queued job.
- **A retry after a lost answer.** `swops_orders.elis_attempted_at` is saved before the call. The lookup by the invoice number (`Plan::number`, 2026-12-18; the order number at first) then reads: found, and an attempt of ours, and the same products and quantities: delivered (lines ticked, our mail sent). Found without an attempt of ours: `elis_already_delivered`, to a person. Found with an attempt but different: `elis_mismatch`, to a person. Code never repeats a failed call; the next press of the button does the lookup.
- **The eLIS order id** and the rest of the delivery's state are columns on `swops_orders`. When a delivery was only found again by its number, the id stays empty.
- **The article table** is `config('swops.elis.products')` (eight articles, Lab left out). EDU and Lab are told by the eLIS product's ending (`-E`, `-LAB`) or the variant's `education` mark.
- **Stock** is kept in `swops_elis_stock` as last read. The order page reads it live, at most once a minute; the list never calls eLIS, so short stock shows «hängt» on the order page only. The low-stock mail is for `R90` and `R90U` at 10.
- **Our mail** is `Elis\ElisDeliveryNotice` (`app/Swops/Elis/views/delivered.blade.php`), a draft in the site's «Du» form; it links to the Rhino page (`SWOPS_ELIS_COURSE_URL`) and offers no voucher. **From and Reply-To `hallo@visualisierungs-akademie.ch`** (`swops.elis.notice_from`, Günes 2026-12-18), not the site's `no-reply@` sender: it asks the customer to reply, and production's `MAIL_REPLY_TO` is read by nothing in the app. It leaves through Mailgun as the site's other mails, so hallo@ gets no copy, only the replies; no BCC (Günes: not needed). Its plain text is kept on the `elis_mail` action, so the order page's *Mail ansehen* shows what the customer got (from 2026-12-18; 013180's mail predates it and its first mail had no Reply-To).
- **The mode** was first `SWOPS_ELIS_MODE` (`off`, `approve`, `alone`). Since 2026-12-18 (Günes) it follows Software Ops: `Elis::mode()` is `off` without `swops.enabled` or without `ELIS_KEY`, `approve` while `swops.mode` is anything but `live` (shadow now), `alone` when it is `live`. There is no `shadow` for it: `approve` already delivers nothing by itself.
- **Not built:** approvals in Slack (not needed), a return or an exchange, the Lab articles, eLIS outcomes in the Python reference (the replay parity is untouched: the eLIS path is off there).

## Live

**Switched on 2026-12-18 about 15:00** with the deploy of master `ae288ee8` and the
new `ELIS_KEY` in production's `.env`. Production then read: Software Ops enabled,
`swops.mode` shadow, eLIS mode `approve`, the real client bound. Every delivery is a
person's press of «Über eLIS liefern».

### The first two presses (2026-12-18, Swiss time)

**013178: a race with a delivery by hand.** The button did nothing, rightly, but said
the wrong thing.

| Time | Who | What |
|---|---|---|
| 15:07:06 | Günes | opens the order page: the button shows, nothing is delivered |
| 15:08:21 | Oliver Baumberger | delivers 1× `R90U` in the eLIS app, under the invoice number 000625 |
| 15:09:04 | Oliver | ticks the line *Versendet* in the app's dashboard |
| 15:10:33 | Günes | presses the button, on the page loaded at 15:07 |

`Plan` found every eLIS line ticked, so the order counted as delivered and nothing was
asked of eLIS: one licence under 000625, no mail of ours. But the page answered
*«Über eLIS geliefert: 1× R90U. McNeel schickt die Lizenz, unsere Hinweis-Mail ist
unterwegs.»*, which is untrue for an order delivered by someone else: `Deliverer`
returns *delivered* for an order already out, and `ElisController` cannot tell it from
a delivery of its own. **Fixed the same day**: `Result` carries why an order counts as
delivered, and the page says what the press did: *«War schon geliefert (von Hand
abgehakt): 1× R90U. Nichts an eLIS geschickt, keine Hinweis-Mail.»*; for a delivery of
ours pressed again *«… Nichts Neues geschickt.»* or *«… Unsere Hinweis-Mail ist jetzt
unterwegs.»*; and when our mail fails, a red line that says so instead of *unterwegs*.
The team did not know about the button yet; until it does, it keeps delivering by hand
and writing its own *Lizenzlieferung* mail with the key.

**013180: the first delivery by the button.** Pressed 15:17:45 on a page loaded at
15:17:27, after checking that eLIS held nothing under 000627 and the line was not
ticked. eLIS delivery **757662**, 1× `R90U`, to the customer under **000627**, eLIS
time 15:17:46, no remarks. The line ticked *Versendet* at 15:17:45 in Günes' name, the
delivery and our mail recorded, history *«Güneş Direk: eLIS-Lieferung 757662: 1×
R90U»*. Our mail (*Deine Rhino-Lizenz – Bestellung 013180*) is a queued job; the queue
sent it within a minute, no failed job, nothing in the log. Stock afterwards: 27
`R90U`, 50 `R90`.

### What the first delivery showed

- **The answer to `POST /orders`** carries the delivery's id at `order.id`, an integer,
  as McNeel's example has it. Whether the licences come as `licences` or `licenses` is
  still unseen: the code reads neither.
- **`returned`, `offline`** (and an order's `isReturn`) are the numbers `0` and `1`, not
  `true` and `false` as the documentation shows. PHP reads `0` as false, so the lookup
  counts right. A trap for anyone probing with `jq`, where `0` counts as true.
- **eLIS's user on a delivery** tells the button from the eLIS app:
  `eds_remote_api@mcneel.com--0` on a delivery through the Remote API (757662),
  `baumberger@viak.ch--0-4-26` on one by hand in the app (000625). The name in our
  history is the website user who pressed the button, not anything of the key.
- **The record**: one approval by the button, no change; the count for the learning
  rule starts here.

### Still unseen

- **eLIS's mail to the customer**, and whether `preferredLanguageId: de` makes it
  German; and its copy to VIAK (*Ausgehende Lieferung*) for 000627. Software Ops reads
  only ComLine mail from baumberger@'s mailbox (`FetchMail::query`), so neither reaches
  it: someone has to look in that mailbox.
- **A refused duplicate number** (`error_data_duplicate_invoice`) and the answer to
  `POST /orders/returns`.
- What eLIS does with a customer it already knows under another name.

## Open questions

1. ~~**Is Rhino's delivery to be automated, and on what trigger?**~~ **Answered
   2026-12-17 (Günes): yes, both:** on payment up to 10 licences once live, by a
   person's button above that and for Lab, EDU and unpaid orders; shadow first, with
   every delivery by the button. See *The design*.
   *Was:* **Is Rhino's delivery to be automated, and on what trigger?** On payment,
   or as today on a person's decision per order (#2)? Above which quantity or
   amount does a person look first: one delivery in the last six weeks was 27
   licences. *VIAK* (89 in `Open-Questions.md`).
2. ~~**Who writes to the customer?**~~ **Answered 2026-12-17 (Günes): eLIS sends the
   licence, and VIAK follows with a short mail without the key** (spam folder, course).
   *Was:* **Who writes to the customer?** eLIS's own mail (`notifyCustomer`, in the
   customer's language, with our invoice attached if we send it along), or
   ours with eLIS silent, which means our mail carries the key. Nobody here
   has seen eLIS's mail as the customer gets it. *VIAK* (90).
3. **The key.** It was printed into a session's output on 2026-12-17 (see
   *Access*) and has to be replaced in *Warehouse Settings*, then in `.env`.
   **Replaced 2026-12-18** (Günes): the new key is in the local `.env` and
   answers `200`; in production's `.env` since the deploy of 2026-12-18.
   Where production keeps it, and who replaces it how often, belongs in
   `Deploy.md` once something reads it. *Christoph*.
4. **The article table**, the two Lab rows above all. *VIAK* (91).
5. **Stock**: the threshold per product, who is told, and how a pack is
   ordered from McNeel today (by mail?), since that step stays a person's.
   *VIAK*.
6. ~~**Buyer and licence holder.**~~ **Answered 2026-12-18 (Günes): left as
   built**: the *Lizenzen an* email with the invoice address's name and
   company. No editing of *Lizenzen an* after the order for now: the checkout
   asks for it (step 2, *Lizenzen senden an*) and the dashboard's order form too.
   What eLIS does with an address it already knows under another name is still
   unseen.
   *Was:* `toCustomer` is one address. When *Lizenzen an* differs from the
   account, which name and company go to eLIS, the buyer's or the recipient's?
7. **Exchanges and EDU.** Exchanges stay in the eLIS app. `05-licences.md`
   (#36) has EDU licences ordered by mail or phone and entered by VIAK, while
   Rhinoceros 9's two EDU rows are `listed` in `licences.json`: whether an EDU
   line is ever delivered without a person looking is VIAK's call.
