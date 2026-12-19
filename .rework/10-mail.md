# 10 — Mail, and seeing the flows work

What the application tells people, when, and how to watch it happen before a
real student ever receives one.

## Status

**Built 2026-09-29**; the two *Invoice paid* rows on 2026-10-20, with the
card-payment page. Every row of the
flow table below is a queued [[VIAKMail]] with its listener, its tests and its
scenario step; the Kontakt and Firmenschulung mails followed on 2026-10-06.
What is in place is listed under *Built so far*.

Still open:

- ~~**Invoice paid**~~ **built 2026-10-20** with the card-payment page
  ([[13-checkout]]): sent once per card payment, from [[RecordCardPayment]].
- ~~**Licence orders send nothing**~~ **built 2026-10-20** for shop orders
  ([[13-checkout]]): `LicenceOrderConfirmation` to the customer with the
  invoice, `LicenceOrderInfoAdmin` to the office. An order VIAK enters on the
  dashboard sends the customer's mail too, not the office's (Marcel,
  2026-10-21).

*As scoped, 2026-09-24:* no Mailable existed. The domain events fired —
`BookingMade`, `BookingCancelled`, `EventConfirmed`,
`ParticipantThresholdCrossed` — but no listener sent anything, and the only
mail leaving the app was Fortify's stock verification and password reset. So
a student could register, book, have their course confirmed and invoiced, and
hear about none of it.

Nothing blocks it. Everything legacy attaches — invoices and the participation
confirmation — is already generated ([[03-invoices]]).
Two things to settle on the way in, **both settled 2026-09-29**:

- ~~how the queue worker runs in production~~ — **cron**: `schedule:run` each
  minute starts a worker that empties the queue (`00-foundation.md`, *Queue
  and schedule*);
- ~~legacy's `->from(env(...))` in all 24 mailables~~ — mail reads
  `config('mail.from')`, and `config('mail.admin')` (`MAIL_ADMIN_ADDRESS`) for
  what legacy calls `env('MAIL_TO')`. A test fails on any `env()` outside
  `config/`.

## The rule that comes before any mail: nothing reaches a real inbox

**The ported database holds real student and expert addresses.** A prototype
that sends mail from it sends to VIAK's customers. Same principle as Run My
Accounts ([[03-invoices]]): mocked until cutover.

Legacy already did this, twice: `Mail::alwaysTo(env('MAIL_TO'))` in
`AppServiceProvider`, and `Tasks/Job` swapping the recipient for `MAIL_TO`
outside production. The rework keeps it as **one** guard —
`Mail::alwaysTo(config('mail.catch_all'))` in `AppServiceProvider` whenever
`! app()->isProduction()` — with a test that fails if it goes missing. Belt and
braces: locally the mailer is also pointed at a catcher (below), so even a
missing guard only reaches Herd.

## The flow table — the spec

Mapped from legacy on 2026-09-24: `app/Listeners/*Handler.php`,
`Tasks/ObserveEventState`, `Facades/ParticipantsChange`, `Facades/Message`,
`Api/EventMessageController`. Legacy has no `$listen` map — the handlers are
auto-discovered — so the listeners **are** the map. *Admin* means legacy's
`env('MAIL_TO')`.

This table is what "the flows work" means. Each row becomes a test and a step
in a scenario (below).

| Trigger | Legacy mailable | To | Attaches | Subject | Rework today |
|---|---|---|---|---|---|
| Student registers | `StudentRegistered` | student | — | Bestätigung Anmeldung | **Built 2026-09-29** as `EmailVerification`, in place of Laravel's stock mail (`User::sendEmailVerificationNotification`); also what a changed address gets |
| Admin creates an expert | `ExpertCreated` | expert | — | Dein VIAK-Zugang | **Built** as `AccountInvitation`, to students too (#26), from [[CreateAccount]]: a signed 72-hour link to `/zugang/{uuid}`, good once (it carries a fingerprint of the password hash). Legacy's `/expert/finish` trusted the form; this cannot be replayed or pointed at another account |
| Booking made | `BookingCompleted` | student | — | Buchungsbestätigung – *course* | **Built 2026-09-29** ([[SendBookingMails]]) |
| | `BookingCreatedInfoExpert` | each expert | — | Neue Anmeldung für *course* | **Built**, as `BookingCreatedInfo` (one class for both) |
| | `BookingCreatedInfoAdmin` | admin | — | Neue Anmeldung für *course* | **Built**, to `config('mail.admin')` |
| | `RentalAddedInfoAdmin` | admin, if rental | — | Buchung Mietcomputer für *course* | **Built** |
| | `EventConfirmationStudent` | student, **if event already confirmed** | invoice (+ rental invoice) | Kursbestätigung – *course* | **Built**: the booking raises the invoice (it did not until b6c866e), [[SendCourseConfirmation]] renders its PDF, the mail attaches it. One invoice with a rental line, so one PDF |
| | `EventMessageStudent` × every earlier message | student, late booker | — (files linked in the body) | the message's subject | **Built**, one mail each, recorded as recipients; files link to the gated download |
| Student cancels, no penalty | `BookingCancelled` | student | — | Annullationsbestätigung – *course* | **Built 2026-09-29** as `BookingCancelledStudent` ([[SendCancellationMails]]); names the credit code for a paid invoice |
| | `BookingCancelledInfoAdmin` | admin | — | Abmeldung für *course* | **Built** |
| Student cancels, with penalty | `BookingCancelledWithPenalty` | student | penalty invoice | Annullationsbestätigung – *course* | **Built**: amount and rate read on the cancellation day; the invoice attached unless paid ([[SendCancellationConfirmation]]) |
| | `BookingCancelledInfoAdmin` | admin | — | Abmeldung für *course* | **Built** |
| Rental added later | `RentalAdded` | student | rental invoice | Buchung Mietcomputer für *course* | **Built 2026-09-29**: `SetRental` announces [[RentalChanged]]. No attachment is ever possible: a laptop is added only before the seat is invoiced, and bills on the course's invoice |
| | `RentalAddedInfoAdmin` | admin | — | ″ | **Built** |
| Rental removed | `RentalCancelledInfoAdmin` | admin | — | Stornierung Mietcomputer für *course* | **Built** |
| Kontakt form sent | — (new, legacy has no form) | admin, Reply-To the sender | — | Kontaktanfrage von *name* | **Built 2026-10-06** as `ContactMessage` ([[ContactController]]) |
| Firmenschulung enquiry | — (new) | admin, Reply-To the contact person | — | Anfrage Firmenschulung von *Firma* | **Built 2026-10-06** as `TrainingEnquiry` ([[TrainingController]]) |
| Seats reach minimum | `ParticipantsMin` | admin | — | Min. Teilnehmerzahl erreicht – *course* | **Built 2026-09-29**: the three are one `ParticipantsChange` ([[SendThresholdMails]]) |
| Seats reach maximum | `ParticipantsMax` | admin | — | Max. Teilnehmerzahl erreicht – *course* | **Built** |
| Seats drop below minimum | `ParticipantsBelowMin` | admin | — | Min. Teilnehmerzahl unterschritten – *course* | **Built** |
| 10 days out, still planned | `EventCancelOrConfirmReminder` | admin | — | Reminder – *course* | **Built**: `events:remind`, hourly, *crossed and not yet reminded* (`events.reminded_at`) |
| Event confirmed | `EventConfirmationStudent` | each student | invoice (+ rental invoice) | Kursbestätigung – *course* | **Built 2026-09-29** ([[SendConfirmationMails]]); one PDF per seat, the rental a line on it |
| | `EventConfirmationExpert` | each expert | — | Bestätigung – *course* | **Built** |
| Event cancelled | `EventCancelStudent` | each student | — | Kursabsage – *course* | **Built**: `SetEventState` now announces [[EventCancelled]] with the seats given up; the next two *published* dates offered |
| | `EventCancelExpert` | each expert | — | Kursabsage – *course* | **Built** |
| Event closed | `EventClosedStudent` | each student who **participated** | participation confirmation | Teilnahmebestätigung – *course* | **Built 2026-09-29** ([[SendClosingMails]]): only seats ticked as attended (`bookings.participated_at`, ported from `hasParticipated`, 439 ticks), the PDF made by `RenderParticipationConfirmation` before the mail attaches it |
| Expert posts a message | `EventMessageStudent` | each booked student | — (files linked in the body, `storage/uploads/…`) | the message's subject | **Built 2026-09-29**: `PostMessage` announces [[MessagePosted]], every frozen recipient is mailed; files link to the gated download |
| | `EventMessageExpert` | the author, if *selfcopy* | — (files linked) | ″ | **Built** |
| Invoice paid | `InvoicePaidConfirmation` | student | — | Zahlungsbestätigung Rechnung *no.* | **Built 2026-10-20** ([[SendInvoicePaidMails]]). As in legacy only for a card payment, never for a bank payment the books report; once per payment, however often Stripe reports it |
| | `InvoicePaidNotification` | admin | — | ″ | **Built**; *Kund:in* for legacy's *Teilnehmer*, as a licence order has no participant |
| Licences ordered (shop or dashboard) | — (new, legacy sold none) | customer | invoice, if priced | Bestellbestätigung – Bestellung *no.* | **Built 2026-10-20** ([[SendLicenceOrderMails]]); says *bezahlt* or offers the card, whichever is true when it is sent |
| | — (new) | admin | — | Neue Softwarebestellung *no.* | **Built**, with article numbers, hosts and the dashboard link; shop orders only |
| Admin without a second factor, before the switch date | — (new) | each admin without a confirmed factor | — | Ab *date*: Zwei-Faktor-Anmeldung für Dein Admin-Konto; *In einer Woche*; *Morgen* | **Built 2026-12-19** as `TwoFactorReminderMail` (`announce`, `week`, `day`) from `two-factor:remind`, daily 08:00 ([[RemindTwoFactor]]); each kind once per person (`two_factor_reminders`), at most one a run, nothing once the date is reached ([[21-security]]) |
| Second factor confirmed or switched off | — (new) | the account itself | — | Zwei-Faktor-Anmeldung eingerichtet / ausgeschaltet | **Built 2026-12-19** as `TwoFactorNoticeMail` from Fortify's `TwoFactorAuthenticationConfirmed` / `…Disabled` ([[SendTwoFactorNotices]]); says when, and what to do if it was not them |
| Admin whose role rests asks for the setup link | — (new) | the account itself | — | Zwei-Faktor-Anmeldung einrichten | **Built 2026-12-19** as `TwoFactorSetupLinkMail` ([[TwoFactorSetupLink]]) |
| Event deleted | nothing — **refused while active bookings exist** | — | — | — | The API deletes regardless — see *Oddities* |

24 mailables and 28 rows when counted (2026-09); the licence-order, payment and two-factor mails came after. Four are sent from two triggers.

### Open, 2026-09-29

- ~~**Attendance, for *Event closed*.**~~ **Decided and built 2026-09-29
  (Marcel): non-participants get no confirmation.** `bookings.participated_at`,
  ported from legacy's `hasParticipated` flag with the time it was ticked;
  asked in the lightbox that closes the event (dashboard, *Attendance is asked
  when closing* in `07-dashboard.md`); closing sends the
  confirmation to ticked seats only, once.
- ~~**The password-reset mail is Laravel's stock one, in English, on legacy
  too.**~~ **Translated 2026-09-29 (Marcel)**: `PasswordReset`, VIAK's own German
  mail in the verification mail's words, sent from
  `User::sendPasswordResetNotification`.

### Oddities worth deciding rather than copying

- **Deleting an event sends nothing — because legacy never lets it happen to
  anyone booked.** *Corrected 2026-09-24; the first draft said nobody was told.*
  The dashboard's event form
  (`resources/js/vue/backend/dashboard/views/course/event/Form.vue:212`) swaps
  the *Löschen* button for *"Diese Veranstaltung kann nicht gelöscht werden, da
  N Buchung(en) vorhanden sind"* whenever `data.bookings` is non-empty, and
  `Event::bookings()` is the **active** bookings (`notFlagged('isCancelled')`).
  Past events show no delete at all (`v-if="!data.is_past"`). So a delete never
  needs a mail: an event with people on it has to be cancelled, and cancelling
  is what tells them.

  **The gap is on the server, in both.** Legacy's `destroy()` detaches the
  experts and deletes, with no check — the rule lives only in the Vue template.
  The rework's `EventController::destroy` checks `EventPolicy::delete`, which
  is `isAdmin()` and nothing else. **Closed in the rework 2026-09-24**
  (b60c515): `Admin\EventController::destroy` refuses with a 422 while the
  event has any booking, cancelled ones included.
- **A late booker receives every earlier message**, one mail each
  (`Facades/Message::past`, called from the checkout). A student booking into a
  course with eight notes gets eight mails at once. **Settled 2026-09-24
  (Marcel): keep it as legacy does** — one mail per message, no digest. The
  booking listener sends them after the booking confirmation, and records each
  student as a recipient the way `PostMessage` does.
- **Booking onto a confirmed event sends two mails** — the booking confirmation
  and the course confirmation with the invoice. Correct, since the invoice is
  raised at checkout in that case ([[RaiseInvoiceForBooking]]), but it is two
  mails where one would do.
- **Restoring a cancelled booking from the dashboard fires `BookingCompleted`**,
  so the student is sent a new booking confirmation. Probably right; note it
  when building `CreateBookingForUser`'s listener.
- **`EventClosedStudent` goes only to bookings flagged `hasParticipated`**. The
  rework split *past* from *booked* on the date ([[09-public-site]]); closing is
  where attendance matters, so the rule holds.
- Legacy's threshold and reminder mails match on **equality**, and lose the
  notification when a step skips the value. Already fixed on the rework's side
  (`NotifyParticipantThreshold`, and `Todo.md` for the reminder); the reminder
  command must use the same *crossed, and not yet reminded* shape.

## How to watch the flows

Five layers, each catching what the others cannot. **1 to 3 come with the first
mailable**; 4 and 5 as the table fills.

### 1. The flow table above

The spec. A flow "works" when its rows are true — every recipient, every
attachment. Without it, "I clicked and a mail arrived" says nothing about the
three that did not.

### 2. A mail catcher, locally

`.env` ships `MAIL_MAILER=log` with `MAIL_PORT=2525`, which is Herd's mail port.
Set `MAIL_MAILER=smtp` and every mail lands in Herd's mail inbox (Herd Pro →
*Mail*), rendered, with attachments. Without Herd Pro, `brew install mailpit`
and point `MAIL_PORT` at 1025; same result.

The queue is `database`, so a mail that is queued sits in `jobs` until a worker
runs. Keep `php artisan queue:work` running alongside `composer dev`, or a flow
will look broken when it is only waiting.

### 3. Scenario commands — a lifecycle, step by step

`php artisan scenario:play <name>`. Each scenario builds its own throwaway
course, event and students, the way `DevUsersSeeder` does ([[Test-Users]]), then
goes through the **real Actions** in order, printing what it did and pausing for
Enter between steps. Between steps: look at the inbox, open the portals, check
the dashboard.

It goes through the Actions and not the models, so it runs the paths the site
runs. It does not go through HTTP, so it does not replace clicking the
auth-gated screens in a browser ([[viak-tests-cannot-see-middleware]]).

The scenarios, one per branch of the table:

| Scenario | Steps |
|---|---|
| `confirm` | register → book (×min) → *min reached* → confirm → invoices mailed → close → confirmations mailed |
| `cancel` | register → book (×2) → cancel event → students and experts told |
| `late-booker` | confirm an event → expert posts two notes → new student books → booking + course confirmation + earlier notes |
| `student-cancels` | book → cancel early (no penalty) → book again → cancel late (penalty invoice attached) → *below minimum* |
| `rental` | book with rental → add rental later → remove it |
| `reminder` | planned event 11 days out → move the clock a day → reminder → run again → no second reminder |
| `paid` | confirmed booking → invoice marked paid (Run My Accounts stays mocked) → both paid mails |

`--no-pause` runs one straight through, `--keep` leaves its data for clicking
around afterwards; otherwise the scenario cleans up after itself. The clock is
moved with `Carbon::setTestNow()`, so the reminder does not wait ten days.

**Built 2026-09-29** (`app/Console/Scenarios/`, [[PlayScenario]]), all but
`paid`, which waits for the card-payment page like its mails. As built:

- Each step prints the mails it sent: subject, who it was **for**, and the
  attachments. Outside production every [[VIAKMail]] carries
  `X-VIAK-Intended-To` with the recipients the catch-all overwrote, so MailHog
  says it too.
- Mail is sent **in-process** for the run (`queue.default = sync`): a step's
  mails are in MailHog when it ends, no worker needed.
- People are `szenario-{run}-{name}@viak.test` with the dev password
  ([[Test-Users]]); students in `confirm` and `cancel` register through
  [[RegisterUser]], so they get *Bestätigung Anmeldung* too.
- `reminder` runs `events:remind --event={uuid}`, an option added for it, so
  the ported dates ten days out are not reminded along with it.
- `student-cancels` has Anna book again after the free cancellation and then
  cancel **five days out** (the full-fee window).
- Local and testing only, like `DevUsersSeeder`. Ctrl-C mid-run skips the
  clean-up; the leftovers are the `szenario-` users and the *Szenario …* course.

**Found by playing `cancel`**: when the office cancels a date, it also gets
*Min. Teilnehmerzahl unterschritten* for it. `CancelBookingsForEvent` goes
through [[CancelBooking]], which announces `BookingCancelled`, and
[[NotifyParticipantThreshold]] sees the band drop. Legacy's handler flagged
the rows directly and never did. **Fixed 2026-09-29 (Marcel,
`Open-Questions.md` #34)**: a seat given up with the reason `EventCancelled`
records the band and announces nothing.

### 4. Telescope, local only

`laravel/telescope` as a dev dependency, registered only when
`app()->isLocal()`. Every request and command shows which events fired, which
listeners ran, what was queued, which mails went out and which failed. It
answers *"I confirmed the event — why is there no invoice mail?"* without
guessing. Not installed on production.

**Built 2026-09-29**: at `/telescope` ([[TelescopeServiceProvider]]). Kept
out of package discovery and registered from [[AppServiceProvider]] only when
`app()->isLocal()`; its migration is loaded from the vendor directory, not
published, so production gets no `telescope_entries` table.

### 5. Tests, and a preview page

- **One Pest test per row of the table**, with `Mail::fake()`: the right
  mailable to the right people with the right attachment, and nothing to anyone
  else. A flow proved once by hand stays proved.
- **A test that the non-production guard is in place.**
- **`/dev/mails`**, local only: every mailable rendered with fixture data, one
  link each. For design parity with legacy's markdown mails
  (`../viak.ch/resources/views/mail/`) the way the PDFs were measured against
  prod ([[03-invoices]]) — side by side, not from the source.
  **Built 2026-09-29** ([[MailPreviewController]], [[MailPreviews]]): 27
  entries, one per branch a view takes (with and without a credit code,
  penalty paid or not, confirmation with and without an invoice). The
  fixtures are written and rolled back on each request, so nothing is left
  and nothing is sent. Registered in `local` and `testing` only.

## Built so far

- **2026-09-29, later**: layers 3 to 5's tools, scenarios, Telescope and
  `/dev/mails` (above).
- **2026-09-29**: steps 1 to 3 (the guard, MailHog locally on 1025 with the
  inbox at http://localhost:8025, legacy's layout and theme), and the *booking
  made*, *cancels*, *confirmed*, *cancelled*, *message*, threshold, rental and
  reminder rows, registration and the admin-created account's invite. Every mail is a queued [[VIAKMail]], sent after
  the commit. **A cancellation because VIAK called the course off sends none of
  the cancellation mails**; *Kursabsage* (the event-cancel row) tells them.
  **Legacy's cancellation mails issued a discount code for an invoice already
  paid, while rendering.** First left out; **back since 2026-09-29 (Marcel)**:
  [[CancelBooking]] issues it ([[IssueCreditCode]]: the paid amount less any
  cost, fixed, a year, **good once** where legacy's was reusable for the year),
  and the three mails name it with legacy's offer of a refund.
  Checked in MailHog from real ported bookings: the look is legacy's, the
  invoice PDF is attached.
- **The course confirmation's *Zahlung per Kreditkarte*** goes to a placeholder
  page on legacy's URL (`Todo.md`, `Open-Questions.md` #28).
- **Found on the way**: a seat bought on an already-confirmed course was never
  invoiced, though `CompleteCheckout` said it was (fixed in b6c866e).

## Build order

1. Guard and config: `alwaysTo` outside production, `mail.from`, `mail.admin`,
   the test.
2. Catcher and worker locally (layer 2). No code.
3. The mail layout, ported from legacy's markdown theme, and `/dev/mails`.
4. The mailables by trigger, the table's order: booking made, cancelled,
   confirmed, closed, messages, thresholds, reminder, paid, rental. Each lands
   with its tests and its scenario step.
5. Telescope, once there is enough happening that reading the inbox is not
   enough.

**Done 2026-09-29: the course-date form's three state boxes**, which waited on this chunk
([[07-dashboard]], *Step 6*). Legacy's green *Veranstaltung bestätigen*, green
*Veranstaltung abschliessen* (once the date is past) and orange *Veranstaltung
absagen* sit between *Speichern* and the delete box, each behind a confirm,
and turn into *bestätigt am …* / *abgeschlossen am …* / *abgesagt am …* once
done. Their text promises mail, so they were left out of the form on
2026-09-24 (Marcel agreed) and land with confirmed, closed and cancelled in
step 4. The server half exists: `SetEventState` and `PATCH
/api/admin/events/{event}/state`; `setEventState` in `api/events.js` is already
there for the screen. Also then: the delete box's *N Buchung(en)* links to the
date's page, once the event page (dashboard step 7) exists.

Registration and password reset came in step 4 too, as `EmailVerification`
and `PasswordReset`, VIAK's own German mails in place of Laravel's stock ones.
