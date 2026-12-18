# Software Ops (`swops`)

Software Ops automates the software sales of the site (formerly the 3d-software.ch shop): order to ComLine, delivery to the customer, ComLine invoice to RMA. It also delivers Rhino licences out of McNeel's eLIS warehouse, once that path is switched on (see *eLIS*). It is a self-contained module: `app/Swops`, `config/swops.php`, the `swops_*` tables and `tests/{Unit,Feature}/Swops`. Its design and contract live outside this repo, in viak-docs, `automation/sales-hub` (`operations.md`, `contract.md`, `flow-map.html`). The reference code is the Python harness in `automation/agent-test`; each class names its Python counterpart.

## Phase 1: shadow

Phase 1 runs in shadow mode only (`config('swops.mode')` is `shadow`). The intake takes the app's payment and dispatch events and the VIAK mailbox, the processor runs the five ComLine rules and the daily deadline check, and every decision and every would-be mail is recorded in the `swops_*` tables.

**Nothing leaves Software Ops in shadow mode.** No mail is sent, no Gmail label is set, nothing goes to Slack, no RMA call is made, and no app table is written. The one exception is the eLIS path: in shadow mode it delivers when a person presses its button, and it is off without `ELIS_KEY` (see *eLIS*).

**The shadow run follows reality.** Software Ops' own actions (the order mail to ComLine, the delivery mail, the shipped mark) are recorded with the moment of the decision, but they do not move a line's status, because nobody acted on them. Only real facts do: the payment, a person's order mail to ComLine, ComLine's confirmations and Lieferstatus mails, and the "Versendet" tick in the app (taking the tick off again opens the line again). So the deadline alerts run on the real timeline. The engine's and the tools' lookups in `swops_actions`, `swops_alerts` and the order history that decide something stay inside their mode (two exceptions: `swops_orders.other_handed_at`, once per order and without a mode, and the own-mail detection in `SwopsMail`, which a shadow Message-ID never matches); most tests and the replay run in `simulate`, where the own actions move the status as in the Python reference.

## Settings (`.env`)

| Key | Default | Meaning |
|---|---|---|
| `SWOPS_ENABLED` | `false` | Off: the observers and the listener record nothing, and nothing is scheduled. |
| `SWOPS_MANAGED_SINCE` | none | Orders placed in the app at or after this time are managed, and only mails dated at or after it carry events (older mails are stored as context only). None: no order is managed and no mail carries an event. Orders imported from the shop are never managed. Format `YYYY-MM-DD HH:MM:SS`, read in app time (Europe/Zurich). |
| `SWOPS_REQUIRE_DKIM` | `true` | ComLine's machine mails must carry `dkim=pass`. |
| `SWOPS_MAX_ORDER_CHF` | none | Rule 1 hands on an order above this total (`above_limit`). None: no limit. |
| `SWOPS_SIGNATURE` | `Visualisierungs-Akademie` | The signature line of every mail Software Ops writes (`{{signature}}` in `Templates/`). In shadow mode it only appears in the recorded would-be mails; it matters once Software Ops sends. |
| `SWOPS_GMAIL_CLIENT_ID`, `SWOPS_GMAIL_CLIENT_SECRET`, `SWOPS_GMAIL_REFRESH_TOKEN` | none | The Gmail sign-in for the fetch (a token with the `gmail.modify` scope, see *Going live*). |
| `SWOPS_GMAIL_MAILBOX` | none | The mailbox the fetch reads; the token must belong to it. **Required:** there is no default, and the fetch fails while it is unset. |

## Commands

| Command | What it does | Schedule (when enabled) |
|---|---|---|
| `swops:import-articles {path}` | Imports the SKU to ComLine article no. map (`comline_articles.json`). | by hand |
| `swops:fetch-mail` | Fetches new ComLine-related mails of the mailbox (from, to or cc a ComLine domain; never spam, trash or drafts), read-only, into `swops_mails` and the inbox. | every 5 minutes |
| `swops:process` | Feeds the pending inbox events to the engine in time order. Fails when an event failed. | every minute |
| `swops:daily` | Queues the daily deadline check. | 08:00 |
| `swops:report {--since=} {--until=} {--json}` | Reports what Software Ops decided in a period (`--since` default: 7 days ago; a date alone in `--until` means the end of that day, default now) per rule and per order line and step, next to the real step, plus the "Late by hand" lines (paid lines on eLIS, Epic, Avangate or direct paths not ticked "Versendet" within `swops.by_hand_deadlines`, evaluated at `--until`) and the failed events. Readable, or one JSON object with `--json`. It prints customer data (mail texts), so run it only over SSH, by the people who review the shadow run. | by hand |
| `swops:elis-stock` | Reads the stock of the eLIS warehouse, stores it and sends the low-stock mail when one is due. Read-only towards eLIS. | 08:10, while the eLIS path is on |

The scheduled commands run in the background (`swops:process` and `swops:fetch-mail` do not overlap; a lock lasts 10 minutes at most, and `php artisan schedule:clear-cache` clears a stuck one), and every Gmail request has a 30 s timeout (10 s to connect).

Events wait for the mail fetch: `swops:process` handles only events up to the start of the last successful `swops:fetch-mail` (minus a minute for Gmail's search lag), so an app event never overtakes a mail that was already in the mailbox. Until a fetch has succeeded nothing is handled, and a missing or stale fetch (older than 30 minutes) is reported to the log every 30 minutes.

## Going live (shadow)

1. Set `SWOPS_GMAIL_MAILBOX` and `SWOPS_MANAGED_SINCE`, the moment the site takes its first orders (for example `2026-12-14 20:00:00`, read in Europe/Zurich).
2. Create the Gmail refresh token for the mailbox with the `https://www.googleapis.com/auth/gmail.modify` scope only, and set the three `SWOPS_GMAIL_*` sign-in keys. One token serves the shadow run and the later phases, which set labels and send mail; in shadow mode the code only lists and reads.
3. Run `swops:import-articles {path}` once, before enabling, so the order mails to ComLine carry ComLine's article numbers.
4. Set `SWOPS_ENABLED=true`. The scheduler then runs the three commands above.
5. Right after step 4 (with the Gmail settings from step 2 in place), run `php artisan swops:fetch-mail` once by hand. It checks the Gmail sign-in and the mailbox and records the first fetch, so the processor starts at once instead of reporting `MailFetchStale` until the first scheduled fetch.

Where the configuration is cached (`config:cache`), run `php artisan config:cache` again after each `.env` change, or the change has no effect. The other settings keep their defaults in shadow mode.

**What the fetch reads.** Only mail from, to or copied to `comline-shop.de` or `comline.de`. Other mail of the mailbox is never fetched, and a draft is never stored.

**Reading the shadow results.**
- `swops_outcomes`: one row per decision of the engine (event, rule, `act` or `hand_on`, reason, route, order).
- `swops_actions`: every step Software Ops would have taken, with `mode = shadow` and the moment of the decision (`occurred_at`): would-be mails (`kind` `supplier` or `delivery`, with recipients, subject and body), supplier updates, shipped marks, labels, hand-ons and invoice uploads.
- `swops_history`: the timeline per order, as a person would read it. `mode` is empty for a real fact (a person's step, ComLine's report) and `shadow` for Software Ops' own decision or action.

**Failed events.** An event the processor could not run gets `failed_at` and `error` in `swops_events`, is reported through the app's exception handler to its configured log channel (`LOG_CHANNEL`, by default the `stack`) as `EventFailed` with the event id and type, and makes `swops:process` fail. It is not taken again. After the cause is fixed, reset it so the next run takes it:

```sql
UPDATE swops_events SET failed_at = NULL, error = NULL WHERE event_id = '<event id>';
```

## eLIS: Rhino licences out of McNeel's warehouse

The code is `app/Swops/Elis`; the reference and the design are `.rework/20-elis.md`. It is Software Ops' first operation that does something for real. Its mode has **no setting of its own: it follows Software Ops** (`Elis::mode()`, Günes 2026-12-18).

| When | eLIS mode | On payment (rule 6) | The button «Über eLIS liefern» |
|---|---|---|---|
| Software Ops off (`SWOPS_ENABLED`), or no `ELIS_KEY` | `off` | nothing; eLIS lines are handed to a person with the other supply paths, as before | not there |
| Software Ops in shadow mode (phase 1, now) | `approve` | records a proposal (what it would deliver), delivers nothing | **is the approval**: a person presses it on the order page, and that press delivers |
| Software Ops `live` (a later phase) | `alone` | records the proposal and delivers it, unless the order asks for a person | delivers the orders that wait for a person |

So eLIS goes automatic together with the ComLine rules, when a person switches Software Ops to live; it cannot do so earlier or stay on the button later. That departs from hard rule 7 of `operations.md` (a mode per write operation) on purpose. **To stop eLIS alone**, empty `ELIS_KEY`: the rest of Software Ops keeps running.

**What the delivery is.** One `POST /orders` per order with all its eLIS lines, or none (`Deliverer`, the write operation `deliver_elis`). The order's invoice number is eLIS's `invoiceNumber`, as the team types it in the eLIS app (`Plan::number`; a free order, which has no invoice, goes under its order number). eLIS mails the licence to the *Lizenzen an* address; then every eLIS line is ticked «Versendet», and our own short mail goes out (`ElisDeliveryNotice`, no key in it). **No licence key is read, stored or logged**, and of an eLIS error only its code: eLIS's answer to a wrong key repeats the key.

**What waits for a person, also in `alone`** (`Plan::needsPerson`; the button delivers these):

- an unpaid order;
- more than `SWOPS_ELIS_MAX_QUANTITY` licences (10);
- an EDU or Lab licence.

**What nobody delivers through Software Ops** (`Plan::blocker` and `Deliverer`; the button is disabled or answers with the reason):

- a frozen or cancelled order;
- an order with some eLIS lines already ticked (finish it in the eLIS app);
- an article without an eLIS product in `config('swops.elis.products')` (the Lab articles, until VIAK confirms them);
- no delivery address;
- stock short of any product: nothing of the order is delivered;
- a number eLIS already holds from someone else, a delivery by hand in the eLIS app (`elis_already_delivered`).

**Never twice.** One run per order at a time; eLIS takes an invoice number once; the number is looked up in eLIS before every delivery; and `swops_orders.elis_attempted_at` is saved before the call. A call whose answer was lost (`elis_unconfirmed`) is never repeated by code. The next press finds the number in eLIS and counts it as delivered only when products and quantities equal the order's; otherwise it goes to a person (`elis_mismatch`). While eLIS shows nothing under the number, a new call waits five minutes after the lost one. A server error (5xx) of eLIS always counts as unknown, never as a no. A queued delivery that dies is put on record as `elis_unconfirmed` too.

**On a development machine with the sandbox**, Telescope does not record the requests to eLIS (their answers hold licence keys, and a refused key is repeated in the answer).

**Nothing reaches the real warehouse outside production.** `HttpElisClient` is bound only in production, or when `ELIS_URL` ends in `/sandbox` (McNeel's sandbox, with the key of a made-up warehouse). Everywhere else `FakeElisClient` is bound, whatever `.env` holds, and the tests run against it.

| Key | Default | Meaning |
|---|---|---|
| `ELIS_URL` | `https://elisapi.mcneel.com` | The API's address. The sandbox is `https://elisapi.mcneel.com/sandbox`. |
| `ELIS_KEY` | none | The warehouse's API key (eLIS app, *Warehouse Settings*, *Actions > View Remote API Key*). It reads and writes. **Empty: the eLIS path is off.** |
| `ELIS_GROUP` | `0-4-26` | The warehouse's id (a "group" in the API). A sandbox warehouse has its own. |
| `SWOPS_ELIS_MAX_QUANTITY` | `10` | More eLIS licences than this in one order wait for a person. |
| `SWOPS_ELIS_ALERT_TO` | `baumberger@viak.ch` | Who gets the low-stock mail. |

The article table (`products`) and the low-stock thresholds (`low_stock`: `R90` 10, `R90U` 10) are in `config/swops.php`.

**Stock.** eLIS's API cannot buy stock. `swops:elis-stock` reads the stock daily at 08:10 (while Software Ops is enabled and the eLIS path is on), every delivery reads it too, and the counts are kept in `swops_elis_stock`. A watched product at or under its threshold sends one mail (`ElisLowStock`) and shows on the dashboard's list; the next mail comes only after the stock was above the threshold again.

**The record.** `swops:report` has an eLIS section while the path is on: proposals, deliveries by the button and by Software Ops alone, refusals by reason, and the approvals in a row (`Elis\Record`). That number is what Software Ops' switch to live, which takes eLIS to `alone`, is weighed on.

**The way to production** (`.rework/20-elis.md`, *Safety, and the way to production*):

1. The fake, in development and tests (done).
2. ~~The sandbox~~ skipped (2026-12-18): its sign-in leads nowhere. It still works as described if McNeel opens one: `ELIS_URL=https://elisapi.mcneel.com/sandbox` with the sandbox warehouse's `ELIS_KEY` and `ELIS_GROUP` and `SWOPS_ENABLED=true`, on a development machine. An empty `/licenses` answer is `[]` (measured); still unseen are a refused duplicate number, the key `licences` or `licenses` in the answer to `POST /orders` (both are read), and whether eLIS's mail is German: the first real deliveries show them.
3. Production in `approve`: a new production key first (the one of 2026-12-17 was printed into a session), then `ELIS_KEY` (Software Ops is enabled and in shadow there, so that alone makes it `approve`). Prove the key by opening an eLIS order on the dashboard: the *Freigabe* shows the stock. Not by running `swops:elis-stock` over SSH: the jailed shell has no CA certificates, so every HTTPS call from it fails (`.rework/Deploy.md`); the scheduled run at 08:10 is not jailed.
4. `alone`, with Software Ops' live mode, switched by a person once the record is good (a later phase).

## Reading orders

Only the processor creates `swops_orders` / `swops_lines` rows, on an order's first load. Everything that only reads (the report, `HandLines`, `Decisions` and the dashboard) goes through `Orders::readOnly()`, which treats a missing row as an unsaved default and writes nothing. So a page view or a report never races the processor for a row.

## Dashboard

A page for admins (`web`, `auth`, `role:admin`), beside the app's own dashboard. It is read-only but for one route: `POST /software-ops/bestellung/{number}/elis`, the button «Über eLIS liefern» (`ElisController`), there while the eLIS path is on. The code is in `Dashboard/` with its own route file and views (`swops::`), both loaded from `SwopsServiceProvider`; nothing in the app's routes or assets changes, and there is no link to it from the Vue dashboard yet.

- `/software-ops`: the orders, as two lists. *Offen* has the filters Hängt, Wartet auf Zahlung and Beim Lieferanten; *Erledigt* is the whole history since `SWOPS_MANAGED_SINCE`, 25 orders a page. Both are searchable (the search filters while typing) and sortable. The state sits in the address (`liste`, `zeigen`, `sort`, `umgekehrt`, `seite`, `suche`).
- `/software-ops/bestellung/{number}`: one order. It shows the next step, the facts, each line's steps, and a history built from those steps. While the eLIS path is on, an eLIS line has the step *Freigabe* in place of the hatched block done by hand: what Software Ops would deliver, the stock, and the button, which asks once before it delivers. A click on a step opens Software Ops' decisions for it (`Review\Decisions`); shadow entries are marked "Schatten" and start "Hätte".

Where it reads from:

- **Orders:** `Board`, which wraps `Orders::readOnly()`.
- **Steps:** `Track`, which follows `LineStatus::of()`.
- **The next step:** `NextStep`, one fixed text per state, never written by a person or by Claude. It uses `Signals`:
  - `swops_alerts` for the line's current status;
  - `HandLines::among()` for late lines done by hand;
  - the invoice's `due_at`;
  - non-shadow `swops_actions` for the steps Software Ops really did.
- **Labels and dates:** `Format`.

The page shows only what really happened; the design is `automation/sales-hub/dashboard-design.md` and mockup v5 in viak-docs.

## Tests

```
herd php artisan test --compact tests/Unit/Swops tests/Feature/Swops
```

`tests/Feature/Swops/ReplayParityTest.php` is acceptance set 1 of `contract.md`. It seeds a trace of the reference replay into the test database (`Replay/TraceSeeder`), drives its events through the intake, the inbox and the processor (`Replay/TraceDriver`), and compares the outcome rows with the trace's `expected.csv` (`Replay/Parity`). The synthetic trace in `fixtures/trace-synthetic` always runs. A real trace (from `python -m flow.trace` in `automation/agent-test`) holds customer data and stays outside the repo. Run it with its folder:

```
$env:SWOPS_REPLAY_TRACE='<trace folder>'; herd php artisan test --compact tests/Feature/Swops/ReplayParityTest.php; Remove-Item Env:SWOPS_REPLAY_TRACE
```

Differences go to `storage/app/private/swops/replay-diff.txt` (git-ignored). Never commit it or anything from a real trace.
