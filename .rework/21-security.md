# 21 — Security: what was checked, what was hardened, what is still open

A spot check of the code and the live site on 2026-12-18 (Christoph asked how
the site holds up against attacks run with AI), then a plan in stages. This
document holds the findings with their measurements, what was built against
them, and what waits for a decision. Question 92 in `Open-Questions.md` is its
short form.

## Status

| | |
|---|---|
| Checked | 2026-12-19: Plesk, read-only (*Plesk*). 2026-12-18: `composer audit`, `npm audit`, the routes without a limit, the message path, the live site's headers, cookies and exposed paths, DNS; the same evening the server itself, read-only over SSH (*The server*) |
| Stage 1, live | 2026-12-18, master `323ddcf9`, production at `4831656c`: the packages current (`Deploy.md`, *The pull with the package update*), the messages API cleans its body on the way in |
| Stage 2, built | 2026-12-18 on branch `hardening`, merged 2026-12-19 (`ccf7be87`), **not deployed**: the output gate, the headers, the limits, the password rule, `security.txt` (*What stage 2 builds*) |
| Routes | 2026-12-19: every route's authorisation reviewed, nothing that lets one customer reach another's data; two tests keep it so (*Who may call what*) |
| Built, not deployed | two-factor sign-in for admins, branch `two-factor` (2026-12-19, *Two-factor for admins*); a must from 2026-12-23 |
| Not built | a scheduled audit of the packages (question 93) |
| Waiting on | **no backup of files or databases exists, and the database port is open to the internet** (*Plesk*, 1 and 2; *The order to act in*): Christoph, Marcel. Then the old shop's copies and whether its customers of January 2024 are to be told. The rest under *To decide* |

## What the spot check found (2026-12-18)

| | Finding | Now |
|---|---|---|
| 1 | The locked PHP packages were 130 advisories behind in 20 production packages; `laravel/framework` 13.31.0, fixes from 13.46.0. `npm audit`: 4, one critical (Vite's dev server, not served in production) | fixed, live: framework 13.48.0, both audits report nothing |
| 2 | `POST /api/events/{event}/messages` stored its body as sent, and `RichText` kept attributes on the way out: an expert's account could store script that ran in the dashboard of every admin and in every student's course page | the way in fixed and live; the way out built (stage 2) |
| 3 | No response carries HSTS, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy` or a CSP | built (stage 2) |
| 4 | Registration, `POST /api/basket/price` and `/api/basket/recommendations` have no limit | built (stage 2) |
| 5 | Passwords: `min:8`, no check against known breaches, written out in five places | built (stage 2) |
| 6 | Admins sign in with a password alone | built (two-factor), deployed 2026-12-19, a must from 2026-12-23 |
| 7 | staging.viak.ch stood open with the dev accounts, whose password is in this repository, beside production on one host | in maintenance mode since that evening (`Deploy.md`, *Staging*) |
| 8 | DMARC is `p=none` on both domains, SPF ends in `~all`, no CAA record | to decide |

What held: `/.env`, `/.git/HEAD`, `/telescope`, the logs, `composer.json` and
`vendor/` all answer 404 on the live site; the cookies are `secure`,
`httponly`, `samesite=lax`; TLS 1.1 and older are refused.

## The server (2026-12-18, read-only)

Over `ssh viak-metanet`, with `SELECT` and `SHOW` only, and no value of any
secret printed: two `.env` files were compared key by key for *same* or
*different*.

**What is in order**

- Production: `APP_ENV=production`, `APP_DEBUG=false`, the session cookie
  secure. `public/` holds nothing but the app's own files: no PHP besides
  `index.php`, no archive, no dump. `storage/app/public` holds 381 files, none
  of them PHP, HTML, script or SVG. Nothing in either app is world-writable,
  and the app folders are closed to other system users (`drwxr-x---`).
- The database listens on `127.0.0.1` for the app; its user may only reach
  `viak_production`, has no global right, and sees no other database.
- **Staging and production do not share their database user, password,
  `APP_KEY`, Stripe keys, Run My Accounts key or Mailchimp key.** Staging's
  Stripe key is a test key. Shared: the SMTP account (staging can send mail as
  the academy) and the Maps key.
- None of the dev accounts exists in production (0 of 2439 users on
  `@viak.test`). No OAuth client is registered there, and one personal MCP
  token exists (Marcel's, last used 2026-12-17).
- **Laravel sees each visitor's own address** (220 distinct addresses in 707
  sessions of one day, none of them the server's): the limits keyed on
  `$request->ip()` count per visitor, and no `trustProxies` is needed.
- The day's access log (7519 requests, 1555 addresses): no 5xx, 19 requests
  for scanner paths (`.env`, `.git`, `wp-login` and the like), all 404; six
  sign-ins, one registration.
- SSH: two keys are authorised (Marcel's and Christoph's).

**What is not**

1. **A dump of the old shop's database was on the public web, until
   2026-12-19.**
   `https://update.3d-software.ch/3d-software-update.sql` answered 200 with
   62 303 560 bytes of `application/sql`, the size of the file in
   `/httpdocs/update.3d-software.ch/`; beside it
   `dsoftwa-latest_2024-01-12_14-45-30.sql.zip` (5 MB), `files/media_original.zip`
   and `public/media_neww.zip`. Seen by `HEAD` only, nothing was downloaded, so
   what is in it is not confirmed: by name and date it is the Shopware shop of
   January 2024, with its customers, their addresses and password hashes.
   The subdomain is a copy of the old shop whose document root is its project
   folder (its `.htaccess` hides `.env*` and `composer.*`, nothing else).
   **Moved out on 2026-12-19** (Christoph's go-ahead), the four files as they
   were, to `/moved-out-of-web-2026-12-19/update.3d-software.ch/` in the
   vhost's root, which no host serves; the address answers 404. **Who fetched
   it before is only known for seven weeks**: the subdomain's access logs
   reach back to 2026-10-31, and in them the four `HEAD` requests of this
   check are the only ones for these files. The dump is dated 2024-01-16;
   for the time in between there is no log. The shop under `/public/` answers
   500 with a page of 476 KB, which reads like a debug page: one more reason
   to switch the subdomain off.
2. **Six old copies of the shop are still served from the same system user as
   production**: `update.`, `before.`, `latest.`, `live.`, `new.3d-software.ch`
   (the last four answer 403 at `/`), and `wootest.3d-software.ch`, a
   WordPress that answers 200. Whoever takes over one of them reads
   production's `.env`: the apps are separated from other customers of the
   host, not from each other.
3. **Old dumps lie in the vhost's root**: eight `3d-software*.sql.zip` of 2021
   to 2024, `stand_live.zip` (3.8 GB) in `/httpdocs`, and
   `3d-software-update.sql` again in `/httpdocs/3d-software.ch`. Not on the
   web (that folder is no document root since the switch), but one mistake in
   Plesk away from it.
4. **The shell's PHP is 8.3.21 of May 2025**; 8.3.38 came out on 2026-12-17.
   The host updates it, not us. It is the command line's only: the website
   runs 8.4.29 (*Plesk*).
5. **Staging runs with `APP_DEBUG=true`**. In maintenance mode nothing shows
   it. To set to `false` before staging comes back.
6. `.env.bak-elis-20261218` in production's folder is a second copy of every
   secret (it differs from `.env` in `ELIS_KEY` only). Not on the web. To
   delete once the new eLIS key has settled.
7. Nine accounts hold the admin role; the `users` table has no last sign-in,
   so which of them are still used is a question for VIAK (the list went to
   Christoph, not into this repository).

**What could not be seen from the shell**: Plesk's backups (schedule,
retention, where they are kept, whether one restores), the crontab, whether
Plesk's own sign-in has a second factor, PHP's settings for the web (the shell
shows the command line's), and where the **old academy app** runs now: the
runbook keeps it "in the visualisierungs-akademie.ch subscription", which this
shell is not part of. `08-accounts.md` records that app's hole (a password set
without signing in), so whether any hostname still reaches it matters.

**The check itself locked us out.** About forty `HEAD` requests for scanner
paths on the old shop's subdomains within a minute, and the host's protection
(nginx `limit_req` zone `scanhard`, then the firewall) dropped every
connection from the office's address, SSH included. The site stayed up for
everyone else (five outside probes, 200). Next time: such paths one host at a
time and slowly, or ask the host first.

## Plesk (2026-12-19, read-only)

Read in the panel by a browser assistant in Christoph's signed-in session,
nothing changed; three of its points checked again from outside and from the
shell. One subscription holds everything: 22 domains, 7 subdomains, one alias,
all active, one system user.

**It corrects *The server* in three places.**

- **The website runs PHP 8.4.29**, not 8.3.21 (visualisierungs-akademie.ch and
  production.viak.ch, FPM behind Apache). 8.3.21 is what the jailed shell
  holds and what the crontab calls (`/opt/php83/bin/php`): the deploys, the
  scheduler and the queue, and so every mail. Staging's site is 8.3.38. So
  the pages parse with PHP's own HTML5 parser, as the tests do, and the
  measurement under *The output* was taken with the other one
  (masterminds/html5, the queue's): it holds for the mails as measured, and
  for the pages by the nine attack strings that came out alike from both and
  by the suite. The shell has no 8.4 to repeat it with.
- **The old academy app is not on the web.** There is no second subscription:
  it is the folder `httpdocs/visualisierungs-akademie.ch` (Laravel 11, its
  `.env` beside it), and no host has it as document root since the switch.
  Its database `viak` is still there (see 2).
- **nginx does not serve static files itself** (the option is off), so the
  rules in `public/.htaccess` will reach them. No field for nginx or Apache
  directives exists in this plan.

**What it found**

1. **Nothing backs up the files or the databases.** Plesk holds 17 backups of
   14.6 MB together, made by the host's administrator: configuration and
   mail. The subscription's own schedule (daily 08:30, incremental, weekly
   full, 35 kept, files and databases, stored on the server) exists and is
   **switched off**, and no remote storage is set up. No backup at all
   between 2026-11-01 and 2026-12-06. Whether Metanet keeps images of the
   server is not known. Production's database is 14 MB and its `storage/app`
   770 MB; `mysqldump` is in the shell.
2. **The database server answers the internet on port 3306** (checked from
   the office: MariaDB 10.6.18 greets), and **most database users may sign in
   from any host**: the old academy's `viak` (every customer up to the
   cutover, with password hashes), `viak_staging`, and four of the old
   shop's. `viak_production`'s user is local only, which the shell showed
   too. A password is all that stands between the internet and the others.
   **Closed 2026-12-19** for the five on this server (`viak`, `viak_staging`
   and three of the old shop's) to local connections in Plesk; checked from
   the shell that the old academy's and staging's accounts now match
   `localhost` only, and the site answered 200 after. The port itself stays
   open (MariaDB still greets); only the accounts refuse. Whoever needs a
   database from outside sets *allowed hosts* with their own address in
   Plesk rather than *any host*. Still open from anywhere: the three users
   on `db01.metanet.ch`, the host's separate MySQL 5.7 server, whose port
   3306 answers the internet too; they hold the old shop's orders and wait
   for the decision on the old shop.
3. **Removing a domain in Plesk deletes the databases assigned to it, and the
   old shop's are assigned crosswise**: `dsoftwa_live` belongs to
   `before.3d-software.ch`, and `3d-software` (on the host's separate MySQL
   5.7 server, the shop's orders of `05-licences.md`) to
   `live.3d-software.ch`. Removing staging takes `viak_staging` and its Git
   repository with it. **Deactivate, never remove**, until each database has
   been dumped or is known to be waste.
4. **Four FTP accounts**, three of them rooted at the top of the webspace:
   each can read production's `.env`. FTP signs in with a password.
5. **The Plesk sign-in belongs to the agency that set the hosting up in
   2020**, is the only one, and its profile offers no second factor.
6. **The live domain runs with `open_basedir` off** and 512 MB;
   production.viak.ch, the same code, has Plesk's defaults.
7. The old copies `before.`, `update.`, `latest.` and `wootest.` run PHP 8.2,
   whose security support ends 2026-12-31. `latest.3d-software.ch` is a domain
   of its own in Plesk, not a subdomain. `*.3d-software.ch` is a wildcard in
   the DNS, so a name keeps resolving after its site is off.
8. The DNS zones are kept here: SPF of visualisierungs-akademie.ch ends in
   `~all` and still includes a former mail host, a second MX points at
   `mail.visualisierungs-akademie.ch` beside Google's, DMARC is `p=none` on
   both domains, no CAA.

**Still not seen**: Metanet's customer centre (the contract, backups of the
host's own), whether SSH takes a password, the host's firewall and its list
of blocked addresses.

## The order to act in

1. **A dump of `viak_production` and a copy of `storage/app`, off the
   server**: **done 2026-12-19 about 09:50**, on Christoph's machine in
   `D:\Backups\viak-2026-12-19` (`mariadb-dump --single-transaction`, 75
   tables, 1.4 MB gzipped; a tar of `storage/app`, 2478 files and 589
   folders, 799 933 279 bytes of files, the same counts as on the server).
   Not in it: `.env` (no column is encrypted, so the dump restores without
   `APP_KEY`), the code (it is in git). Both encrypted with 7-Zip (AES-256,
   file names hidden; the password in Passbolt, nowhere else) and kept in the
   shared drive *VIAK Data*, `Website_general/Backups/2026-12-19 Produktion`,
   whose four members are admins of the site anyway. Unencrypted they go
   nowhere: the dump holds every customer with address and password hash. A copy in one place, one day old,
   by hand: it is no backup plan, only the floor until item 2 runs.
2. **Switch the Plesk backup schedule on**, with files and databases, and a
   remote storage for it; then restore one backup somewhere as a trial.
   **Switched on 2026-12-19**: daily at 03:30, incremental, a full one
   weekly, 2 full ones kept (the field counts full backups only, each with
   its days; 35 was the most and would not fit), files, databases,
   configuration and mail, on the server; excluded the two old shop folders
   (58 GB of the 66), `httpdocs/stand_live.zip` and
   `/moved-out-of-web-2026-12-19`; failures mailed to `hallo@viak.ch`. The
   only storage Plesk offers outside the host is FTP, not set up. **The
   backup made by hand the same morning failed** on the server side
   (`copy(/usr/local/psa/PMM/tmp/…): Failed to open stream: No such file or
   directory`), so there is still none: to be reported to Metanet. The nightly
   backup the app makes itself is to be the copy off the host (*The nightly
   backup*).
3. **Close the database to the internet**: each user to *local connections
   only* in Plesk (the apps all connect on `127.0.0.1` or from the host),
   and ask Metanet whether 3306 has to be open at all. Done for this
   server's users on 2026-12-19 (*Plesk*, 2), and the same day for the three
   on `db01`: the users of `3d-software` and `3d-software-update` accept
   connections from `80.74.152.40` alone, the web server, because their
   databases live on `db01` and the old shops reach them over the network;
   the user of the empty `3d-software-6421` is local only. With every user
   bound to the host, the open port refuses everybody else before a password
   is checked, so Metanet is asked about it only in a sentence of the
   support mail for the failed Plesk backup, if that mail is written
   (Christoph, 2026-12-19); not on its own.
4. **Deactivate, not remove**, the six old copies of the shop and staging:
   the steps, in order, are in `Deploy.md`, *Production*, *Tidying the old
   domains*.
5. FTP accounts nobody uses: remove; new passwords for the rest and for the
   database users that keep remote access.
6. Dump and then drop what is waste: the old databases, the moved dumps, the
   old archives (the same entry in `Deploy.md`, steps 2 and 7).
7. The Plesk sign-in: a second factor through Metanet, or an account of our
   own.
## What stage 2 builds (branch `hardening`)

### The output

`RichText` is the one gate every stored text passes on its way into a page,
the dashboard and a mail. It was `strip_tags` with a list of tags, which keeps
every attribute of a tag it keeps. It is Symfony's `HtmlSanitizer` now, with
the same fifteen tags, a link's `href`, `target`, `rel` and `title`, and
`http`, `https`, `mailto`, `tel` and relative addresses.

Measured before the change, on production's data with production's PHP, old
output against new, for every text column that holds a `<` (723 values in 14
columns: the course's copy, `courses.facts`, experts, software, licence
products, projects, pages, and 278 messages):

| | |
|---|---|
| Values whose text differs | 0 |
| Values whose sequence of tags differs | 0 |
| Values that lose an attribute | 12, all in `messages.body`: styles and classes pasted from another program (`p.style` 130 times, `p.class` 91, `strong.style` 16, `li.style` 11, `a.style` 7) |
| Values that lose a link's address | 4 messages of 2023 and 2024, one link each, which never worked (`%22https:/…`, `google:%22http://…`) |
| Values over Symfony's default limit of 20 000 bytes | 2 messages, hence no limit |

So the twelve messages read in the site's own type from here on, and nothing
else on the site changes.

Two things to know. A tag that is not on the list is removed and its text
stays (`Block`), as `strip_tags` did: a `<script>`'s source would show as
text, not run. And the two PHP versions parse differently: 8.4 with PHP's own
HTML5 parser, the server's 8.3 with masterminds/html5, which swallows a `<`
that opens no tag. Nine hand-made attack strings came out the same from both.

### The headers

`SecurityHeaders` is a global middleware and the outermost one, not a member
of the `web` and `api` groups: twelve routes are in neither, `/mcp` and the
OAuth routes among them. Every response Laravel sends carries

| Header | Value |
|---|---|
| `Strict-Transport-Security` | `max-age=31536000`, on https only. No `includeSubDomains`, no preload: the other names under the domain are not ours to promise for |
| `X-Content-Type-Options` | `nosniff` |
| `X-Frame-Options` | `SAMEORIGIN` (laravel/mcp's `DENY` on the OAuth consent screen stays) |
| `Referrer-Policy` | `strict-origin-when-cross-origin`, the browsers' default said out loud; it changes nothing for the attribution |
| `Permissions-Policy` | `camera=(), microphone=(), geolocation=(), payment=()` |

A header a response already has is left alone. HSTS goes out on every host
Laravel answers on, `3d-software.ch` included, so those hosts need their
certificate for a year after a visitor's last visit.

Static files never reach Laravel. `public/.htaccess` sets `nosniff` for all of
them, and `Content-Security-Policy: sandbox` for an SVG under `/storage/`: an
admin may upload an SVG logo, and opened by its own address an SVG is a
document that runs its script on our origin. On production (2026-12-19) the
rules reach static files, but a plain `Header set` sent `nosniff` twice on
pages from PHP, beside Laravel's: Apache keeps two lists of response headers
and PHP-FPM's copy was not in the one `set` changes. Now `Header unset` and
`Header always set`, one in each list, so it leaves once.

**The CSP is sent as `Content-Security-Policy-Report-Only` and blocks
nothing.** An enforcing one would break the site today: Tag Manager loads
tags we do not list in the code (Ads, the Meta pixel), Alpine needs
`'unsafe-eval'`, and the pages carry inline scripts and styles. The policy in
`config/security.php` is a first reading of what the code loads, and the hosts
Tag Manager and Maps bring were written from memory, not measured. What a
browser would have blocked is posted to `/csp-report` and written to
`storage/logs/csp-<date>.log`, one line per violation and nothing but the
directive, the blocked scheme and host, and the page's path (a uuid or a token
in the path becomes `*`). Thirty reports a minute per address, 16 KB a body,
fourteen days kept. `SECURITY_CSP_REPORT_ONLY=false` in `.env` takes the
header away without a deploy. It goes on pages only, not on JSON, PDFs or
images.

`/.well-known/security.txt` (RFC 9116) names `hallo@viak.ch`
(`site.security_contact`; Christoph, 2026-12-19: where the alarms go, not
the Kontakt page's `hallo@visualisierungs-akademie.ch`), and its `Expires`
is computed, the end of the next quarter.

### The limits

- `POST /api/basket/price` and `/api/basket/recommendations`: sixty a minute
  each, per account when signed in and per address otherwise, with a German
  sentence in the 429. A named limiter (`basket`), because the plain
  `throttle:60,1` counts every route that uses it in one counter per address:
  the two endpoints and the search would have spent each other's allowance.
- Registration: twenty accounts an hour from one address, generous because a
  class signs up from one network before a course. **Only an account that was
  made counts**, so typos lock nobody out. The 21st is told so on the form.
  `POST /de/registration` is the only public path that makes an account: the
  checkout sends a guest to the login, the invitation only sets a password on
  an account that exists, and an admin's *Neuer Kunde* is not counted.

### Passwords

One rule, `Password::defaults()`, in the five places a password is set
(registration, the reset link, the invitation, the portals' profile, the
dashboard's): **ten characters**, and in production **not one known from a
breach** (`uncompromised()`: the first five characters of the password's SHA-1
go to api.pwnedpasswords.com and the comparison happens here; if the service
does not answer within five seconds the password passes). Stored passwords are
never checked against it: an account with eight characters keeps signing in
and meets the rule when its password next changes.

### Noticed on the way, not changed

- `PUT /user/password` and `PUT /user/profile-information` answer 500 for a
  signed-in user: `config/fortify.php` switches the two features on and
  nothing binds their contracts. Nothing changes through them. Switching the
  features off makes them 404.
- `POST /password/email` has no limit per address of the sender, only the
  broker's sixty seconds per mail address.
- The registration form still tells anyone whether a mail address has an
  account (*schon vergeben*), as often as they ask.
- `/password/reset/{token}` carries the token in its path, on a page that
  loads Tag Manager.
- The registration, reset and invitation forms do not state the minimum
  length; a person learns it from the error.

## The nightly backup (2026-12-19, on production since `84b85453`)

The lasting copy off the server, the second of the two layers decided on
2026-12-19 for item 2 of *The order to act in*. The first is Plesk's own
backup on the same server, for a quick restore, set up in the panel. This one
is in the app: spatie/laravel-backup 10.3 (`config/backup.php`), the last
release that runs on the crontab's PHP 8.3; 10.4 asks for 8.4. How to switch
it on and how to restore is in `Deploy.md`, *Production*.

- **What**: every night at 02:30, a dump of the app's database
  (`mysqldump --single-transaction`, utf8mb4, gzipped) and `storage/app`, in
  one zip. Left out of `storage/app` is what is made again: `glide-cache`
  (the resized images), `app/dompdf` (dompdf's compiled fonts) and
  `backup-temp` (where the zip itself is written). About 800 MB (2478 files,
  799 933 279 bytes on 2026-12-19), almost all images and PDFs, so the zip
  stores them without compressing.
- **Where**: the folder `Backups/Nächtlich (Website, automatisch)` in the
  shared drive *VIAK Data*, beside the backups made by hand (Christoph,
  2026-12-19: a folder there, not a shared drive of its own). A Google service
  account reaches it because that folder alone is shared with it, as *Content
  manager*: not the rest of the drive, not the hand-made backups one level
  up. A shared drive because a service account has no storage of its own; a
  file it uploads belongs to the drive.
  Its key is `storage/google-backup-key.json` on the server: outside
  `storage/app`, so never inside a backup and never under the public link,
  gitignored, mode 600. The upload is resumable, in 100 MB pieces read from
  the file, so the CLI's 256 MB should be enough (read in the adapter's
  source, [[GoogleDriveDisk]]; not yet measured on the server). A deleted
  backup goes to the drive's trash, where Google keeps it 30 days.
  **Certificates**: production's jailed shell has no CA bundle of the
  system's (`/etc/pki/tls` missing, its libcurl is built on NSS and finds no
  database either), and Stripe's bundle, which Run My Accounts borrows, has
  twelve roots and not Google's. The first run by hand failed on that,
  2026-12-19, at the token request, which the adapter sends through a client
  of Google's own ([[DriveAdapter]]). So the disk carries Mozilla's list from
  composer/ca-bundle, and the token goes through the disk's client.
- **Locked**: AES-256 on every file in the zip, with the password in
  `BACKUP_ARCHIVE_PASSWORD`, which is in Passbolt with the hand-made
  backup's. Without a password, or on a PHP whose zip library cannot
  encrypt, the run stops before anything is copied and mails why
  ([[RefuseUnencryptedArchive]]): it checks the zip as written, not the
  setting. A zip hides the contents, not the file names, so the names of
  invoices and attachments are readable to whoever has the file. Checked
  locally with 7-Zip: `7z t` passes with the password and reports *Wrong
  password* for every file without it or with a wrong one.
- **Kept**: 7 daily, 4 weekly and 12 monthly backups, about 25, which at
  800 MB each comes close to 20 GB. The cleanup at 02:00 also deletes the
  oldest until less than 19 GB is left, so the night's zip still fits under
  the 20 GB the monitor allows. So, once the uploads grow, the oldest
  monthly backups go first.
- **Watched**: a failed backup or cleanup is mailed at once, to
  `BACKUP_NOTIFICATION_MAIL`; at 09:15 the monitor mails when the newest
  backup is older than two days or the drive holds more than 20 GB. A
  success sends nothing. Two days, not one: once a year, the night the
  clocks go forward, 02:30 does not exist and nothing runs.
- **The first run**, by hand on 2026-12-19 at 11:47: 2092 files and the
  dump in a zip of 664.28 MB (696 544 726 bytes), zipped and uploaded in 37
  seconds. Fetched back from the drive on the server and checked: every
  file AES-256, the dump refused without the password and with a wrong
  one, and with the right one 75 tables, as many as the database has.
  (spatie's dump leaves out mysqldump's comments, so it has no *Dump
  completed* line to look for.) The first try, at 11:25, had failed on the
  certificates (above).
- **Only production, only when switched on** (`BACKUP_ENABLED`). Staging is
  a copy of the app on the same host and never runs it.

**What it does not cover.** The code is in git. **`.env` is not in the
backup** and has to be kept separately: it holds `APP_KEY` and the secret
of every service, and the database restores without it. Not in it either:
the OAuth keys `storage/oauth-*.key` and the logs in `storage/logs`, which
`Deploy.md` says belong in a backup (*Every deploy*, the MCP server and
`passport:keys`). And two limits: whoever holds the server holds the key,
and can move every backup to the trash (30 days to notice); and the monitor
runs from the same crontab line as the backup, so if that line stops,
both stop without a word. Only Plesk's own backup, or someone looking into
the drive, would notice that.

## Who may call what (2026-12-19)

Every route the app registers was gone through once for what guards it: the
middleware on it, then the policy, form request or relation in its
controller. Telescope's 44 are not among them: it is registered only when the
app runs locally (`AppServiceProvider::registerTelescopeLocally`), and its
gate admits nobody even there. Read in the code, on branch
`security-route-review`, not on a server.

| Group | Routes | What guards it | Held |
|---|---:|---|---|
| The dashboard API, `api/admin/*` | 139 | `auth:sanctum` and `role:admin` on the whole group; an admin's own MCP tokens and connected apps are looked up through the admin's own relation | yes |
| Licence warehouse `software-ops`, `dokumente/firmenrechnung` | 4 | `auth` and `role:admin` | yes |
| The expert portal, `{locale}/experte/profil/*` | 10 | `role:admin,expert`, then every event through `EventPolicy::viewParticipants` (404 for a course the expert does not teach); message and upload through their form requests | yes |
| The customer's own: addresses, bookings, bookmarks, profile, documents, invoices, the course page, the checkout | ~35 | `auth` (plus `verified` on the site), then a policy (`UserAddressPolicy`, `BookingPolicy`, `UserDocumentPolicy`), the user's own relation, or `PaymentController::own` | yes |
| The course thread and its files, `api/events/{event}/messages`, `medien/{media}` | 4 | `MessagePolicy` and `MediaPolicy`: admins, the course's experts, students with a live seat; writing staff only | yes |
| MCP and OAuth | 12 | `POST /mcp`: a Sanctum token with the `mcp` ability or an OAuth token with `mcp:use`, of an active admin (`McpAccess`); either kind is refused on every other route | yes |
| Links that carry their own proof | 4 | the invitation (signed, single use by `AccountInvite::fingerprint`); the two public invoice links (03-invoices, decided 2026-12-15); `storage/{path}` (finding 2) | see 1 and 2 |
| Public | ~70 | the site, the search, the basket's price, the forms, redirects of old addresses; the API's courses and events give the unpublished ones to admins and the course's experts only | yes |

So no route lets a customer reach another customer's data with that
customer's uuid in hand, and no route lets an expert reach a course they do
not teach. Every uuid in a route is a v4, so none of this is reachable by
counting in the first place: the policies are the second line, for a uuid
that leaks in a forwarded mail or a screenshot.

**Two tests keep it so.** `tests/Feature/Security/RouteInventoryTest.php` has
one row per group of routes with the middleware it must carry, and fails for a
route that matches no row: a new route waits for someone to say what guards
it, and a guard taken off is caught. The public pages under `{locale}` are
named one by one for the same reason. `CrossUserAccessTest.php` asks every
route that takes the uuid of something a person owns, as somebody who does
not own it, and wants a refusal (24 cases).

**What it found**

1. **The old invoice link can be guessed for an expert.**
   `/storage/files/{user uuid}/{filename}` (03-invoices, *The invoice link*)
   serves an invoice to whoever names the user's uuid and the file's name, and
   counted on the uuid being secret. An expert's is not: it is the last part
   of their public page's address, `/de/experte/{slug}/{uuid}`, indexed by
   Google. The filename is `viak-rechnung-{dd-mm-yyyy}-{number}.pdf`, a date
   and a running number that go up together, so for one expert the guesses
   are thousands, not billions; at 60 a minute from one address that is
   hours, from several less. What it gives away: the invoices of experts who
   bought a course or a licence themselves, with their address. How many
   such invoices production holds is not counted yet.
   Not reachable for anyone else: no other page shows a customer's uuid.
   **Kept as it is, decided 2026-12-19 (Christoph)**: not serious enough to
   change a link the bookkeeping relies on.
2. `storage/{path}` is Laravel's route for temporary URLs on the `local` disk,
   on because `config/filesystems.php` says `'serve' => true`. It answers a
   valid signature only, and nothing in the app makes one (no
   `temporaryUrl()` anywhere), so it serves nothing. Switched off, so the
   route is gone.
3. `/dev/zahlung/{session}`, the fake Stripe page, is registered everywhere
   but production, staging included. It answers only when the fake gateway is
   bound, which staging with its Stripe test key is not. Nothing to change;
   it is one more reason staging stays closed.

## Two-factor for admins (TASK-9)

**Decided 2026-12-18 (Christoph)**: an authenticator app, a must for admins
from a day VIAK names. **Decided 2026-12-19 (Christoph)**, the shape:

- **A trusted browser for 30 days, signed in for as long.** After a correct
  code the browser gets a cookie of its own; a table keeps its hash, the
  browser, the last use and the expiry. Needed because a session ends after
  two idle hours (`SESSION_LIFETIME=120`): without it the admins who work in
  the dashboard all day would type a code several times a day. First built to
  spare only the code (the cookie alone opened nothing, the password was still
  asked); **changed the same day (Christoph, 2026-12-19) to keep the browser
  signed in** too, so a code and the password once a month per browser and
  nothing between. What that gives up: whoever takes both cookies off the
  computer is in until the trust ends or the browser is forgotten. What keeps
  it small: an account with a second factor is signed in *only* on a browser
  it trusts, checked on every request, so *Vergessen* on the profile signs
  that browser out at its next click; and switching the second factor off,
  new recovery codes and an MCP token still want a code from the app. The
  profile lists the trusted browsers and forgets one or all; a new password or
  a new or removed second factor forgets all.
- **No admin is sent to set it up with the password alone.** Whoever knows an
  unused admin's password would set up their own app, and on an account
  nobody uses nobody would notice. So from the day it is a must, an admin
  without it **keeps the role, but the role grants nothing** until it is set
  up, and setting it up then takes a link mailed to the account's address
  (password and mailbox). The rights come back the moment it is done; nobody
  has to give them back.
- **The admins who rarely sign in** (nine held the role; four since 2026-12-19, *To decide* 4):
  Christoph's first instinct was to take their role; the resting rights make
  that unnecessary for 2FA's sake, so *which stay* remains a question of who
  needs the backoffice, not of 2FA.

**Decided 2026-12-19 (Christoph)**, how the admins are asked:

- The switch is a date, not on/off: *2FA Pflicht ab …*.
- Until then every admin without it sees a banner in the dashboard with the
  date and a link to the profile, and the *Benutzer* list shows who has it.
- A mail to each admin without it when the date is set, a week before and the
  day before.
- A mail to the account's address whenever a second factor is set up or
  removed, so a setup nobody asked for is seen.

**Personal MCP tokens** do not pass the login, so 2FA alone would not cover
them (one exists, Marcel's, last used 2026-12-17), and they never expire
(`sanctum.expiration` is `null`). **Decided 2026-12-19 (Christoph)**: a token
is made only after a two-factor code and expires after 90 days; one made
before the switch date expires 90 days after it ([[17-mcp]]).

**The switch date: 2026-12-23** (Christoph, 2026-12-19),
`TWO_FACTOR_REQUIRED_FROM` (`Deploy.md`, *The pull with two-factor
sign-in*).

### How it is built (branch `two-factor`, 2026-12-19)

- **Fortify's two-factor feature stays off** ([[TwoFactor]],
  `config/fortify.php`). Turned on, it registers `/user/two-factor-*`, which
  set up, show and switch off a second factor behind the password alone: the
  door the switch date has to keep shut. Its trait, actions and challenge
  controller are used without it; a test asks those five routes for a 404.
- **The code at sign-in**: Fortify's login pipeline, given through
  `Fortify::authenticateThrough`, with [[ChallengeUnlessTrusted]] where its
  own two-factor step would be. `/login/code` is the challenge (Fortify's
  controller, the login page's look), five tries a minute and thirty an hour
  per account. A secret no code has confirmed asks for nothing.
- **The trusted browser** ([[TrustedBrowsers]]): a random token in an
  http-only cookie, its SHA-256 in `trusted_browsers` with the User-Agent and
  an end 30 days after the code (using it does not extend it). A new password
  or a second factor set up again or removed forgets them all ([[User]]'s
  `booted`). Listed on *Mein Profil*, forgotten one by one or all.
- **Signed in on it** ([[RequireTrustedBrowser]], in `web` and `api`, before
  `auth`): an account with a second factor is always remembered at sign-in
  (Laravel's remember cookie, its life set to the 30 days in `config/auth.php`),
  and a session of such an account, open or restored from that cookie, holds
  only while the trusted-browser cookie names a valid row; otherwise this
  device is signed out and the request goes on as a guest. *Abmelden* renews
  the account's remember token, so it ends the remembered sign-in on every
  browser at its next restore; the trust stays, the code is not asked again.
- **The resting role** ([[User::adminRightsRest]]): `hasRole(Admin)` answers
  false for an account holding Admin without a second factor from the date
  on, so `role:admin`, `isAdmin()`, the policies, [[Home]] and [[McpAccess]]
  all follow from one place. `holdsRole()` reads the pivot for the
  *Benutzer-Rollen* form and the lists. Such an admin lands on `/zwei-faktor`
  ([[TwoFactorSetupController]]), which mails a signed link valid an hour
  ([[TwoFactorSetupLink]]); the link opens only for the account signed in, and
  the first time per session makes a new secret, so nothing set up before by
  anyone counts. After the first code: the rights are back, the browser is
  trusted, the eight recovery codes are shown once.
- **On *Mein Profil*** ([[TwoFactorController]]): set up with a QR code and
  the first code; a new set of recovery codes and switching it off both want
  a current code, not the password. The customer list marks each admin with
  or without a second factor.
- **MCP**: the OAuth consent comes after `/login`; a personal token wants a
  code and ends after 90 days, an older one 90 days after the date
  ([[McpAccess::expiresAt]]).
- **The mails** (`10-mail.md`): the setup link; reminders when the date is
  set, a week and a day before (`two-factor:remind`, daily); a notice to the
  account's address whenever a second factor is set up or switched off.
- **Restoring a backup needs `APP_KEY`** now: the secrets are encrypted with
  it (`Deploy.md`, *To restore*).

## To decide

What becomes of the old domains and their databases, and in which order, is
in `Deploy.md`, *Production*, *Tidying the old domains*; rows 1 and 2 are the
decisions it waits for.

| | | Who |
|---|---|---|
| 1 | **The dump that was public** (moved out 2026-12-19): switch the six old subdomains off in Plesk, delete the moved files and the other old dumps once nobody needs them, and judge whether the shop's customers of January 2024 have to be told (nDSG): the logs cover seven weeks of almost three years | Christoph |
| 2 | The old academy app is off the web (*Plesk*); its folder and its database `viak`, reachable from the internet with a password: when do they go | Christoph, Marcel |
| 3 | **Backups: there are none of files and databases** (*Plesk*, 1). The schedule on, a remote storage, one restore tried | Christoph, Marcel |
| 4 | ~~The nine admins: which stay~~ **Decided and done 2026-12-19 (Christoph)**: four stay, Christoph Deiters, Güneş Direk, Marcel Stadelmann, Oliver Baumberger. The admin role taken on production from Oliver Schmid (keeps *Experte*), Adrianna Costamagna, Lutz Kögler, Benedikt Flüeler and Bettina Puorger; the accounts stay. None had an open session or a token | — |
| 5 | The shell's and the crontab's PHP 8.3.21: ask Metanet for a current 8.3 or for 8.4 in the shell, so the scheduler runs what the site runs. **The crontab part needs no Metanet** (2026-12-19): in Plesk's *Geplante Aufgaben* the production line becomes a task of the type *PHP-Skript ausführen* (`httpdocs/production.viak.ch/artisan`, argument `schedule:run`, PHP 8.4, every minute), tried with *Jetzt ausführen* and checked by the next nightly backup; staging's line deleted at the same time. The shell stays 8.3 until Metanet changes it. Low priority: it runs as it is | Christoph |
| 6 | ~~Two-factor for admins: build, then the day it becomes a must~~ Built; the day is 2026-12-23 (Christoph, 2026-12-19) | — |
| 7 | The CSP: read its reports for two weeks, then enforce it | Christoph |
| 8 | DMARC to `quarantine`, a CAA record. **Read again 2026-12-19** (public DNS): the site sends every mail through Mailgun (`smtp.eu.mailgun.org`) as `no-reply@visualisierungs-akademie.ch`, but that domain's SPF does not name Mailgun and no DKIM key answers under the usual selectors (`mx`, `smtp`, `k1`, `pic`, `krs`, `mailo`). The mails arrive and have caused no trouble (Christoph), which `p=none` allows either way. **Before `quarantine`**: one mail from the site, *Original anzeigen* in Gmail must say `DMARC: PASS`; if not, the domain is set up in Mailgun first (its DKIM and SPF records into the zone), or every shop mail goes to spam from then on. With it: the second MX (`mail.visualisierungs-akademie.ch`, the Plesk server, preference 10 beside two of Google's) removed; `include:_spf.sui-inter.net` (Metanet's former mail host) removed, `+a` covers the server; CAA after checking who issues the certificates. Low priority; the zones are in Plesk, *Hosting & DNS → DNS* | Christoph |
| 9 | Staging's SMTP account: its own, or none | Marcel |