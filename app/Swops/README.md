# Software Ops (`swops`)

Software Ops automates the software sales of the site (formerly the 3d-software.ch shop): order to ComLine, delivery to the customer, ComLine invoice to RMA. It is a self-contained module: `app/Swops`, `config/swops.php`, the `swops_*` tables and `tests/{Unit,Feature}/Swops`. Its design and contract live outside this repo, in viak-docs, `automation/sales-hub` (`operations.md`, `contract.md`, `flow-map.html`). The reference code is the Python harness in `automation/agent-test`; each class names its Python counterpart.

## Phase 1: shadow

Phase 1 runs in shadow mode only (`config('swops.mode')` is `shadow`). The intake takes the app's payment and dispatch events and the VIAK mailbox, the processor runs the five ComLine rules and the daily deadline check, and every decision and every would-be mail is recorded in the `swops_*` tables.

**Nothing leaves Software Ops in shadow mode.** No mail is sent, no Gmail label is set, nothing goes to Slack, no RMA call is made, and no app table is written.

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

## Reading orders

Only the processor creates `swops_orders` / `swops_lines` rows, on an order's first load. Everything that only reads (the report, `HandLines`, `Decisions` and the dashboard) goes through `Orders::readOnly()`, which treats a missing row as an unsaved default and writes nothing. So a page view or a report never races the processor for a row.

## Dashboard

A read-only page for admins (`web`, `auth`, `role:admin`), beside the app's own dashboard. The code is in `Dashboard/` with its own route file and views (`swops::`), both loaded from `SwopsServiceProvider`; nothing in the app's routes or assets changes, and there is no link to it from the Vue dashboard yet.

- `/software-ops`: the orders, as two lists. *Offen* has the filters Hängt, Wartet auf Zahlung and Beim Lieferanten; *Erledigt* is the whole history since `SWOPS_MANAGED_SINCE`, 25 orders a page. Both are searchable (the search filters while typing) and sortable. The state sits in the address (`liste`, `zeigen`, `sort`, `umgekehrt`, `seite`, `suche`).
- `/software-ops/bestellung/{number}`: one order. It shows the next step, the facts, each line's steps, and a history built from those steps. A click on a step opens Software Ops' decisions for it (`Review\Decisions`); shadow entries are marked "Schatten" and start "Hätte".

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
