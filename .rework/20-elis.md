# 20 — eLIS: Rhino licences out of McNeel's warehouse (looked at, not built)

eLIS is McNeel's licence warehouse for resellers. VIAK buys Rhino licences in
packs, holds them there as stock, and a person hands each one to its customer in
the eLIS app. It has a Remote API. This document is the reference for
automating that step: what the API does, what VIAK's warehouse looked like when
it was measured, and what is still to decide.

## Status

| | |
|---|---|
| Written | 2026-12-17 (Christoph), the day McNeel Europe sent the documentation |
| Built | nothing. No code reads `ELIS_KEY`, there is no config entry |
| Measured | read-only against VIAK's production warehouse, `GET` only, 2026-12-17 about 15:34 to 15:41 |
| Not tried | the two calls that write (`POST /orders`, `POST /orders/returns`) and the sandbox |
| Waiting on | the questions at the end, 89 to 91 in `Open-Questions.md` |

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
| Sandbox | `https://elisapi.mcneel.com/sandbox`, with a made-up warehouse created at `https://elis.mcneel.com/sandbox/`. It has its own key: the production key gets 401 there |
| Sign-in | the header `Elis-Api-Key` on every request. One key per warehouse, and it reads and writes: there is no read-only key |
| Switching it on | eLIS app, the name at the top right, *Warehouse Settings*, *Enable Remote API*; the key under *Actions > View Remote API Key*. On for VIAK as of 2026-12-17 |
| The key here | `ELIS_KEY` in the local `.env`. Not in `.env.example`, not in `Deploy.md`: both when something is built |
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
   **`invoiceNumber` our order number**, as the team types it today.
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

## Open questions

1. **Is Rhino's delivery to be automated, and on what trigger?** On payment,
   or as today on a person's decision per order (#2)? Above which quantity or
   amount does a person look first: one delivery in the last six weeks was 27
   licences. *VIAK* (89 in `Open-Questions.md`).
2. **Who writes to the customer?** eLIS's own mail (`notifyCustomer`, in the
   customer's language, with our invoice attached if we send it along), or
   ours with eLIS silent, which means our mail carries the key. Nobody here
   has seen eLIS's mail as the customer gets it. *VIAK* (90).
3. **The key.** It was printed into a session's output on 2026-12-17 (see
   *Access*) and has to be replaced in *Warehouse Settings*, then in `.env`.
   Where production keeps it, and who replaces it how often, belongs in
   `Deploy.md` once something reads it. *Christoph*.
4. **The article table**, the two Lab rows above all. *VIAK* (91).
5. **Stock**: the threshold per product, who is told, and how a pack is
   ordered from McNeel today (by mail?), since that step stays a person's.
   *VIAK*.
6. **Buyer and licence holder.** `toCustomer` is one address. When *Lizenzen
   an* differs from the account, which name and company go to eLIS, the
   buyer's or the recipient's? To try in the sandbox, together with what an
   order to an address eLIS already knows under another name does.
7. **Exchanges and EDU.** Exchanges stay in the eLIS app. `05-licences.md`
   (#36) has EDU licences ordered by mail or phone and entered by VIAK, while
   Rhinoceros 9's two EDU rows are `listed` in `licences.json`: whether an EDU
   line is ever delivered without a person looking is VIAK's call.
