# Deploy

The runbook: what every deploy runs, and what the cutover adds once. Started
2026-10-21 with the attachments step. Every entry points to the chunk doc
that holds the reasoning. Add a step here when you build something a
server has to do. A step that is only written in a chunk doc gets forgotten.

## Every deploy

In this order, from the release directory:

1. `composer install --no-dev --optimize-autoloader`
2. ~~`npm ci && npm run build`~~ Nothing: **`public/build` is committed**
   (2026-10-30). The staging host has no Node, so the bundles are built locally
   and come with `git pull`. Build before committing any CSS or JS change.
3. `php artisan migrate --force`
4. **`php artisan media:move-attachments`**: course documents and message
   attachments onto the private `attachments` disk (`08-accounts.md`,
   [[MoveAttachments]]). Run it **after anything that copies storage onto the
   server**, such as a legacy snapshot, an rsync from another copy, or a restored
   backup. Files copied that way land in the public `uploads/`, where anyone
   can open them without logging in. The migration of 2026-10-21 runs it once
   per database. This step covers every copy after that. It moves only what is
   in the old place and not yet in the new one, so it is safe on every
   deploy. It names any row whose file is in neither place. Three of the dev
   seed rows always show up there, because they never had a file.
5. **The `public/storage` link, relative** (first deploy only; the images
   are served from `storage/app/public`):
   `cd public && ln -s ../storage/app/public storage`.
   **Not `php artisan storage:link`** on a Plesk host: it writes an absolute
   target, and in the jailed shell that is the jail's path
   (`/httpdocs/staging.viak.ch/storage/app/public`), which nginx outside the
   jail cannot follow. Every `/storage/…` file then answers 403 (staging,
   found 2026-11-17: the logos and the Open Graph images). `--relative`
   needs `symfony/filesystem`, which the project does not have. Check with
   `ls -l public/storage`: it must read `-> ../storage/app/public`.
6. `php artisan config:cache && php artisan route:cache && php artisan view:cache`.
   Safe because `env()` is read only in `config/` (`00-foundation.md`).
7. **`php artisan search:rebuild`**: the site search's index from scratch
   (`15-search.md`, [[RebuildSearchIndex]]). Saving a record keeps its row
   current, but a deploy may change *what* is indexed, and a database
   import or the ports write rows without saving them through Eloquent. A
   second on a few hundred rows, safe at any time.

**The MCP server** (`17-mcp.md`) needs nothing at deploy, but these things on
the server: the web server must pass the `Authorization` header through
(`public/.htaccess` does it for Apache; nginx passes it by default), and
`storage/logs/mcp.log-*` is the record of every call, a year of files, so it
belongs in whatever backs up the server. `route:cache` picks up
`routes/ai.php`, which the package loads itself.

**Once per server: `php artisan passport:keys`** (since 2026-11-26, the
claude.ai connector's OAuth). It writes `storage/oauth-private.key` and
`storage/oauth-public.key` (gitignored, mode 600). **Keep them across deploys
and back them up:** new keys end every claude.ai connection, and everyone has
to connect again. Never `--force` them on a running server. Check afterwards:
`curl -i -X POST https://<host>/mcp` answers 401 with
`WWW-Authenticate: Bearer realm="mcp", resource_metadata=…`, and
`curl https://<host>/.well-known/oauth-authorization-server` returns JSON
(the host must not keep `/.well-known` for itself; Plesk only claims
`/.well-known/acme-challenge`). At the cutover the production server needs its
own keys, and connections made on staging do not carry over.

**Once per server:** one crontab line, `* * * * * php artisan schedule:run`.
The schedule starts the queue worker every minute (`00-foundation.md`,
*Queue and schedule*). Without it no mail goes out.

## Environment

Beyond Laravel's own keys:

| key | what | doc |
|---|---|---|
| `APP_ENV=production` | GTM loads only here; Run My Accounts posts only here | `11-tracking.md`, `03-invoices.md` |
| `SITE_CANONICAL_HOST` | defaults to `visualisierungs-akademie.ch`, which is right | `config/site.php` |
| `GTM_ID` | `GTM-M3L7WVP`, unless #29 says otherwise | `11-tracking.md` |
| `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`, `TURNSTILE_HOSTNAMES` | the local pair; hostnames = the live one only, also registered on the widget | `Open-Questions.md`, *pending actions* |
| `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` | live key, and the webhook at `/stripe/webhook` registered with Stripe. Production without a key throws. **TWINT switched on** in VIAK's Stripe account (Settings → Payment methods): the payment page asks for card and TWINT, and Stripe refuses a method the account lacks | `13-checkout.md` |
| `RMA_API_*`, `RMA_INVOICE_PREFIX` | the client's live accounting. **Production only** | `03-invoices.md` |
| `MAIL_*`, `MAIL_ADMIN_ADDRESS` | real SMTP; the office address. `MAIL_CATCH_ALL` is ignored in production, and on any other server it is where every mail goes | `10-mail.md` |
| `DOCUMENTS_QR_IBAN`, `INVOICE_VAT_RATE` | the invoice's QR bill and rate | `03-invoices.md` |
| `GOOGLEMAPS_APIKEY` | the Kontakt map; the client's key, restricted to the live site | `config/services.php` |
| `TWO_FACTOR_REQUIRED_FROM` | `2026-12-23` (Christoph, 2026-12-19): from that day an admin without a second factor keeps the role, and it grants nothing. Empty, two-factor is offered and asked of nobody | `21-security.md`, *Two-factor for admins* |
| `MAILCHIMP_APIKEY`, `MAILCHIMP_LIST_ID`, `MAILCHIMP_TAGS` | the client's newsletter list: legacy's three values (list `c19300bbec`, tag `VA Newsletter`). **Production only**; elsewhere signups are logged | `08-accounts.md` |

PHP 8.3 (#11, Marcel 2026-11-25: 8.3 for the moment), as staging: set the
production domain to 8.3 in Plesk, and its crontab to
`/opt/plesk/php/8.3/bin/php`. 8.5 later, once the host has it installed
(`00-foundation.md`).

**Database host `127.0.0.1`, not `localhost`** (production setup,
2026-12-14): from the jailed shell `localhost` makes PHP look for MySQL's
socket, which the jail cannot see (`SQLSTATE[HY000] [2002] No such file or
directory`). The same for `LEGACY_DB_HOST` and `SHOP_DB_HOST`. Put passwords
in single quotes: in `.env` a `#` starts a comment and a `$` is expanded,
which shows as `[1045] Access denied`. **Paths are the jail's**:
`LEGACY_STORAGE_PATH=/httpdocs/viak-legacy-storage-<date>`, not
`/home/httpd/vhosts/3d-software.ch/httpdocs/…`, which does not exist inside the
jail (the ports then stop with *No legacy storage snapshot*). `pwd` in the
folder gives the right one. **Imagick cannot read JPEG in the jail**
(`NoDecodeDelegateForThisImageFormat 'JPEG'`, cutover 2026-12-14): the
extension loads but ImageMagick's delegates are outside the jail, so
[[NormalizeImage]] fails quietly from artisan and `port:media` reports 0
rescaled. Those images stay at source size with their crop in source pixels,
which is consistent; `/img/…` (Glide, the web PHP) resizes and orients them
on the way out. Image work from SSH does not happen on this host.

## Staging (since 2026-10-30)

`https://staging.viak.ch`, on the Plesk host that serves `3d-software.ch`:
app in `/httpdocs/staging.viak.ch` (absolute
`/home/httpd/vhosts/3d-software.ch/httpdocs/staging.viak.ch`), document root
its `public/`. Database `viak_rework_staging`; the old legacy staging's
`viak_staging` is left alone.

**In maintenance mode since 2026-12-18** (Christoph: not needed after the
relaunch, and it stood open with the dev accounts, whose password is in this
repository, beside production on one host). `php artisan down` there: every
page, the login, the API and `/mcp` answer 503 and the scheduler skips its
tasks; `/up` and the static files under `public/` still answer. **On again:
`php artisan up`**, then the update line below, because nothing was deleted.
It was updated to `323ddcf9` first (58 commits and seven migrations behind
since 2026-12-14). Two things this does not do, both in Plesk and both still
owed: deactivate the subdomain, and remove staging's crontab line. And **a
claude.ai connector was signed in to staging's `/mcp`** as `dev-admin@viak.test`
until that evening (`storage/logs/mcp-*.log`, daily calls): whoever uses it
connects to production instead.

- **Jailed SSH shell**, `$HOME` is `/` (the vhost root). The default `php` is
  7.4; `~/.bashrc` puts `/opt/plesk/php/8.3/bin` first and `~/.bash_profile`
  sources it. Cron and the domain's PHP setting are separate: the crontab line
  calls `/opt/plesk/php/8.3/bin/php artisan schedule:run`, and the domain is on
  8.3 in Plesk.
- **Not installed yet: 8.4 and 8.5** (`ls /opt/plesk/php/` on 2026-11-25:
  7.3 to 8.3). A pin of `^8.4` pulled onto 8.3 stops every request and every
  `artisan` in `vendor/composer/platform_check.php`; it was reverted the same
  day. Someone with admin rights on the host installs 8.5 (Plesk: Tools &
  Settings, Updates, Add/Remove Components) before anything below.
- **The move from 8.3 to 8.5**, once Plesk has 8.5, **before** pulling the
  commit that raises the pin (`composer install` on 8.3 refuses it). Four
  places, all needed: the domain's PHP version in Plesk (8.5, FPM); the path
  in `~/.bashrc`; the crontab line; then a new shell and `php -v` must say
  8.5. Plesk's 8.5 needs the extensions 8.3 had (`php -m` on both and
  compare; `intl`, `gd`, `zip`, `bcmath` at least), then the normal update
  line.
- **No Node**: `public/build` is committed and arrives with `git pull`.
- **Cache headers for `/build/assets/`** come from `public/.htaccess`
  (the plan allows no nginx directives). If a server serves static files from
  nginx directly, Apache never sees them: set a year's `Cache-Control` there.
- **`APP_ENV=staging`**: Run My Accounts and Mailchimp are fakes whatever the
  .env holds, GTM is off, robots say `Disallow: /`, and every mail goes to
  `MAIL_CATCH_ALL` (Marcel). Mailgun SMTP as legacy's staging had it.
- **Stripe on staging is the .env's choice**: no `STRIPE_SECRET` means the
  fake (its *Bezahlen* settles at once, no card page); a **test** key
  (`sk_test_…`) means Stripe's real test page, test cards only
  (`4242 4242 4242 4242`). A live key is refused outside production. For the
  webhook, register `https://staging.viak.ch/stripe/webhook` in the Stripe
  dashboard **in test mode** (event `checkout.session.completed`) and put its
  `whsec_…` in `STRIPE_WEBHOOK_SECRET`; without it the confirmation page still
  settles a payment when the customer comes back. Then `php artisan
  optimize:clear` (staging runs uncached).
- **Feedback widget**: Roxy (`roxy.kimiyu.ch`) loads on every page of the site
  and the dashboard on staging only (`components/layout/feedback.blade.php`).
  Nothing to remove at cutover.
- **Data**: the local database dumped 2026-10-30, Telescope, `jobs` and
  `failed_jobs` emptied (the first dump carried 35 queued dev jobs, and the
  first cron minute mailed them all to the catch-all). `storage/app/public`
  only; never `documents` or `attachments`, which hold real names.
- **Logins for the client**: the dev accounts (`Test-Users.md`), which came
  with the dump.

Update:

```
php artisan optimize:clear && git pull && composer install --no-dev -o \
  && php artisan migrate --force && php artisan search:rebuild && php artisan optimize:clear
```

**`optimize:clear` first, before the pull, on every update.** `composer
install` runs `package:discover`, which writes `bootstrap/cache/packages.php`,
so clearing after it is too late. Rebuilding the caches over the
old ones printed `tempnam(): file created in the system's temporary
directory` after every deploy (2026-11-17 to 2026-11-25), and clearing them
first is what makes it go away (Marcel). Laravel writes each cache file
through a temp file beside it in `bootstrap/cache` and PHP falls back to the
system temp dir when it cannot create one there. Ruled out 2026-11-25:
`open_basedir` (none set) and the folder's owner (all `dsoftwa:psacln`). The
exact cause is not proven; a likely one is the jailed shell, which sees the
app under a different path than the web server (as the `public/storage`
symlink showed), so a cache built in one view of the paths misleads the next
command.

**And `optimize:clear` last: staging runs uncached** (Marcel, 2026-11-25:
with the caches built, the site does not work after a deploy; clearing them
at the end is what does). Uncached is a little slower and changes nothing
else, which is fine for a prototype. `.env` edits then apply without
`config:cache`. Production is a different host: whether it can cache is
checked there, not assumed from staging.

**Once, after the pull that brings the website texts (2026-11-09):**
`php artisan catalogue:categories --sync` (`--dry-run` first). The client's
texts changed the tags of eight Angebote; `--sync` lets the file win over what
staging holds and gives courses their software's again. Not needed when the
next dump replaces the database (it already carries them), and **not at the
cutover**, where the plain run assigns from nothing.

**Then `php artisan catalogue:texts`** (`--dry-run` first, 2026-11-10): the
client's texts for 22 more Angebot pages and their *Was ist …?* pages
(`database/data/texts.json`). Fills empty fields only, so it is safe to rerun
and keeps what VIAK has typed; `--force` makes the file win.

**After the pull of 2026-11-12:** `php artisan migrate --force` (Maxwell
Render unpublished, the client's ask). The 3d-software.ch redirects need
nothing on staging: its domain does not point there.

The same update's second migration (the software list of 2026-11-12) puts in
Rhino 9, the Rhino 9 Upgrade promo with its Streichpreis, Drakon's demo,
hides EDU and deletes Maxwell. Nothing else to run: `search:rebuild` in the
update line indexes the new licences.

**Then, once:** `php artisan catalogue:offers`, `php artisan
catalogue:categories`, `php artisan catalogue:texts` (each `--dry-run`
first). The first adds ComfyUI, D5 Render and Figma Weave and five courses,
all unpublished (until 2026-12-14 it also took the DaVinci course off the
site; it no longer does); the second gives the three Angebote their
categories; the third their texts and Photoshop's. Photoshop's categories
changed in `categories.json` too, but only `--sync` applies that to a
database that has some, and it overwrites VIAK's choices: skip unless
Oliver asks.

The third migration of that update makes the plugins Angebote of their own
(Bongo, VisualARQ, Lands Design, Karamba3D, MatrixGold, Rhino.io; Drakon
takes its product), nothing to run for it. The `catalogue:texts` above then
also fills Bongo, Karamba3D and VisualARQ.

The fourth adds the licence page's fields (#71). The same `catalogue:texts`
fills their Einleitung and Zitatbox for 20 Angebote; if it already ran
before this pull, run it once more.

The fifth moves Maxon One into an Angebot of its own. **Then run
`catalogue:offers`, `catalogue:categories` and `catalogue:texts` once more**
(2026-11-12, step 6): the first now also makes the topic Angebote
Architekturvisualisierung, Architekturfotografie and KI-Video and moves their
courses off Photoshop, the second gives them categories, the third texts.

**After the pull of 2026-11-17 (logos):** `php artisan migrate --force`
(`software.logo`, and `logo` on the search's rows), **then `php artisan
catalogue:logos`** (`--dry-run` first): Oliver's 31 logos from
`database/data/logos/` onto the public disk (`storage/app/public/logos`),
served at `/storage/logos/…` through the `public/storage` link. That link
must be relative (step 5 of *Every deploy*): on staging it pointed into the
jail and nginx answered every `/storage/…` file with 403 until it was
remade on 2026-11-17. Rerunnable; an Angebot with a logo keeps it unless `--force`.
Then `search:rebuild` (update line) so the search rows carry them.

**After the pull of 2026-11-23:** `php artisan catalogue:logos` again
(`--dry-run` first): Lands Design and Rhino.io now have theirs; every Angebot
that already has a logo is skipped.

**The same pull brings the homepage news** (`news` table, in the migrate
above), **then `php artisan catalogue:news`** (`--dry-run` first): the two
first items in `database/data/news.json` (*Rhino 9 jetzt verfügbar* →
Rhinoceros, *Firmenschulung ab einem halben Tag* → Firmenschulung),
published, so the box beside *Nächste Kurstermine* shows. Rerunnable: an
item whose title is there already is left alone.

**After the pull of 2026-11-26 (MCP over OAuth):** the update line as usual
(`composer install` brings `laravel/passport`, `migrate` the four `oauth_*`
tables), **then once `php artisan passport:keys`** and the two `curl` checks
under *Every deploy*. Then the connector can be added in claude.ai
(`17-mcp.md`, *Connecting claude.ai*).

**After the pull of 2026-11-26 (Systemvoraussetzungen): `php artisan
catalogue:requirements`** (`--dry-run` first): Oliver's texts from
`database/data/requirements.csv` onto the 24 Angebote with licences
(`14-angebote.md`, *Systemvoraussetzungen*). Rerunnable; an Angebot that has
requirements keeps them unless `--force`.

**After the pull of 2026-11-30 (Google reviews): `php artisan
catalogue:testimonials`** (`--dry-run` first): the 79 Google reviews with a
text from `database/data/google-reviews.csv` as testimonials, each on the
Angebot its row names (`04-content.md`, *Google reviews*). Stops before
writing if an Angebot title is not found (VIAK may have renamed one: fix the
CSV's *Angebot* column). Rerunnable; a review already there is skipped.
Staging only: production gets them through `content:export`/`content:import`.

**Before that, on 2026-11-30, staging turned out to be missing the steps of
2026-11-12** (found by loading its dump locally): `catalogue:offers` had never
run (no ComfyUI, D5 Render, Figma Weave, no five new courses, no topic
Angebote Architekturvisualisierung / Architekturfotografie / KI-Video, which
is why `catalogue:testimonials` stopped), and `catalogue:texts` had not run
again after the licence-page fields (every Angebot's `licences_lead` and
`licences_quote` empty). Run once, in this order, each `--dry-run` first:

```
php artisan catalogue:offers        # 3 Angebote, 5 courses unpublished, 3 topics
php artisan catalogue:categories    # the 6 new Angebote; 6 software, nothing else
php artisan catalogue:texts         # empty fields only: Oliver's edits stay
php artisan catalogue:logos         # the 3 new Angebote
php artisan catalogue:testimonials  # 79 reviews
php artisan search:rebuild
```

Checked on a copy of staging's database (2026-11-30): exactly these
changes, nothing of Oliver's overwritten; `catalogue:news` and
`catalogue:requirements` have nothing left to do.

**After the pull of 2026-11-30, second (Kundenmeinungen as a slider):**
the update line as usual (the build is committed), then once, to take the
context *Google-Bewertung* off the imported reviews:

```
php artisan tinker --execute 'echo App\Models\Testimonial::where("context->de","Google-Bewertung")->get()->each(fn($t) => $t->forceFill(["context" => null])->save())->count();'
```

It prints 79. The same pull's `migrate` removes the eight sample
testimonials (`2026_11_30_000001_remove_sample_testimonials`); nothing to run
for it.

**Data flows down from staging, never up (since 2026-11-30).** Staging was
loaded from the local database on 2026-10-30; VIAK has edited there since.
A local dump onto staging would wipe those edits. To work on VIAK's data
locally: export on staging (phpMyAdmin is fine), copy `storage/app/public`
(never `documents` or `attachments`), put both in `.rework/import-staging/`
(gitignored), back up the local database, import, `migrate`,
`search:rebuild`.

## Production (since 2026-12-14)

The app lives in **`httpdocs/production.viak.ch`**, in the same vhost as
staging (the 3d-software.ch subscription, under `viak.ch`). Three hosts point
at its `public/`: `visualisierungs-akademie.ch`, `3d-software.ch` (every path
301s, [[ShopRedirects]]), and the subdomain `production.viak.ch`, which was the
app's own host before the switch.

- **Never delete the subdomain `production.viak.ch` in Plesk**: removing a
  subdomain can remove its document root folder, and that folder is the live
  site. The name is historical; moving the app to another folder means
  repointing both domains' document roots, the crontab line, `storage:link`
  (the symlink is absolute) and `optimize`.
- **production.viak.ch redirects**, so the site is not indexed twice (robots
  allow crawling in production): a host rule at the top of `public/.htaccess`
  sends every path to `https://visualisierungs-akademie.ch`, path and query
  kept. Nothing to set in Plesk; the subdomain keeps the app's `public/` as
  its document root. Check: `curl -sI https://production.viak.ch/de` answers
  301 to `https://visualisierungs-akademie.ch/de`.
- **The old WordPress site's paths skip it too** (2026-12-16,
  [[OldSiteRedirects]], `18-seo.md` *Old WordPress URLs*): Google Ads
  sends people to `/category/bildung/`. Nothing to set in Plesk; the deploy
  is a pull. Check: `curl -sI "https://visualisierungs-akademie.ch/category/bildung/?gclid=x"`
  answers 301 straight to `https://visualisierungs-akademie.ch/de/angebote/kurse?gclid=x`,
  and that answers 200.
- **3d-software.ch skips Laravel's trailing-slash rule** in `public/.htaccess`
  (2026-12-15): with it, the 96 old shop URLs ending in `/` took two 301s,
  the first to the same path without its slash on 3d-software.ch. Checked on
  all 232 rows of `3d-software_alle_URLs_neu.xlsx`: every one lands on a 200.
  Check: `curl -sI https://www.3d-software.ch/public/Kontakt/` answers 301
  straight to `https://visualisierungs-akademie.ch/de/kontakt`.
- **Invoice PDFs are public by link** (2026-12-15, `03-invoices.md`): the
  links VIAK's bookkeeping holds in Run My Accounts. Legacy's address,
  `/storage/files/{user uuid}/{filename}`, is a route now, not a folder: the
  request has to reach Laravel, so **`storage/app/public` must hold no
  `files` folder**. Check after the deploy that brings it:
  `curl -sI https://visualisierungs-akademie.ch/storage/files/<a link from Run My Accounts>`
  answers 200 with `content-type: application/pdf`. The entries Run My
  Accounts receives depend on `APP_URL` being the live domain: the link in
  each entry is built from it.
- **An artisan command that talks to Run My Accounts needs a CA bundle from
  the jailed shell** (2026-12-17): the jail has no `/etc/pki/tls`, so PHP's
  certificate check fails (`SSL operation failed … certificate verify
  failed`) and nothing is sent. The web PHP is outside the jail and not
  affected (the checkout posted 000618 to 000621); the crontab's
  `invoices:sync` logged no error at 09:00 that day, which is all that was
  checked of it. Stripe's bundle in `vendor/` does it, with the
  check still on:
  `CA=/httpdocs/production.viak.ch/vendor/stripe/stripe-php/data/ca-certificates.crt; php -d openssl.cafile=$CA -d curl.cainfo=$CA artisan invoices:repost <numbers>`.
  Used for `invoices:repost 000616 000617` (`03-invoices.md`); `invoices:sync`
  by hand needs the same.
- **Logs are daily** (`LOG_STACK=daily`): `storage/logs/laravel-<date>.log`,
  written in Swiss time, and there is no `laravel.log`. A day without a file
  is a day without an error. `grep "production.ERROR" storage/logs/laravel-*.log`.
  The server's own clock (`ls -l`) is UTC.
- **The crontab is in Plesk**, *Geplante Aufgaben* of the 3d-software.ch
  subscription; the jailed shell has no `crontab` command. From the shell the
  scheduler shows only indirectly: `php artisan queue:failed` empty and the
  `jobs` table at 0.
- **Software Ops** (`app/Swops`, merged 2026-12-15, Güneş's module; its own
  `README.md` is the reference) is **off** until its `.env` values are set.
  The deploy that brings it only needs the usual `migrate --force`, which
  creates the `swops_*` tables; from then on `/software-ops` answers for
  admins, empty. To switch on the shadow run (it records, it sends nothing),
  in this order:
  1. `.env`: `SWOPS_GMAIL_MAILBOX`, `SWOPS_MANAGED_SINCE` (`YYYY-MM-DD
     HH:MM:SS`, Swiss time; only orders and mails from then on count),
     `SWOPS_GMAIL_CLIENT_ID`, `SWOPS_GMAIL_CLIENT_SECRET`,
     `SWOPS_GMAIL_REFRESH_TOKEN` (a token of that mailbox, scope
     `gmail.modify` only).
  2. `php artisan swops:import-articles <path to comline_articles.json>`,
     once. The file is not in the repo.
  3. `.env`: `SWOPS_ENABLED=true`. Where the configuration is cached,
     `php artisan config:cache` after this and after every other `.env`
     change, or the change has no effect.
  4. `php artisan swops:fetch-mail` by hand: it proves the Gmail sign-in, and
     nothing is processed before a fetch has succeeded.

  The scheduler then runs `swops:process` every minute, `swops:fetch-mail`
  every five and `swops:daily` at 08:00, through the existing crontab line.
  Check: `php artisan swops:report` (prints customer mail texts, so over SSH
  only). Off again: `SWOPS_ENABLED=false`, and the cache as in step 3. Still
  owed by Güneş on 2026-12-15: the articles file, the Gmail values, the
  mailbox and the cutoff.
- **Software Ops' eLIS path** (`20-elis.md`, built 2026-12-17, **deployed and switched on
  2026-12-18**, `approve`) is **off** until `ELIS_KEY` is set. It has no
  mode of its own (Günes, 2026-12-18): with Software Ops enabled and in
  shadow, as in production, a key makes it `approve`, every delivery by the
  button; Software Ops' later live mode makes it `alone`. The deploy that
  brings it needs the usual `migrate --force` (five columns on
  `swops_orders`, the table `swops_elis_stock`). To switch it on in
  production (the sandbox is skipped, Günes 2026-12-18):
  1. A **new** API key in the eLIS app (*Warehouse Settings*); the key of
     2026-12-17 was printed into a session and must not be used.
  2. `.env`: `ELIS_KEY`; `ELIS_GROUP` only if the warehouse is not
     `0-4-26`. Then `php artisan config:cache` where the configuration is
     cached (production's was not, on 2026-12-15).
  3. Prove the key by opening an eLIS order on `/software-ops`: its
     *Freigabe* shows the stock. **Not** with `swops:elis-stock` over SSH:
     the jailed shell has no CA certificates, so every HTTPS call from it
     fails; the scheduled run at 08:10 is not jailed. Whatever fails prints
     only an error code, never eLIS's answer (a wrong key is repeated in it).
  The queue worker must run (it does, for the mails): in `alone` the delivery
  is a queued job. Off again, eLIS alone: an empty `ELIS_KEY=` and the cache;
  the rest of Software Ops keeps running.
- **The pull with the SEO titles** (2026-12-17, `18-seo.md` *Titles and
  descriptions of the licence pages*; **pulled the same day**, both checks
  below pass and the Rich Results Test finds no error) needs only the usual: `migrate --force`
  adds three columns to `software`, `view:cache` brings the layout's fixed
  JSON-LD. Check:
  `curl -s https://visualisierungs-akademie.ch/de/angebote/software/rhinoceros | grep -o '<title>.*</title>'`
  reads *Rhinoceros kaufen: Lizenzen &amp; Preise • …*, and the page's
  `<script type="application/ld+json">` begins `{"@context":"https://schema.org"`
  (until then: `{"\u003C?php $__contextArgs…`). Then a course and a licence
  page through Google's Rich Results Test.
- **The pull with the invoice's quantity columns** (2026-12-17,
  `03-invoices.md` *Quantity on the line, and the VAT number*; **pulled the
  same day**, both counts below as expected) needs only the usual: `migrate --force` adds `quantity` and `unit_price` to
  `invoice_items` and moves the licence lines already issued over (`3 × `
  out of the description, into the quantity). Check in `php artisan tinker`:
  `DB::table('invoice_items')->where('quantity', '>', 1)->count()` is the
  number of such lines, and
  `DB::table('invoice_items')->where('description', 'like', '% × %')->count()`
  is 0. A PDF already sent still opens by its link and is unchanged. The
  same pull names an account's company as the customer in Run My Accounts:
  see *The customer's name in the books* there for what the first such entry
  wants looked at.
- **The pull with the attribution** (2026-12-18, `11-tracking.md` *Step 3 as
  built*; **pulled the same day**: both redirects keep the click, the three
  columns exist, sessions hold `attribution`, the lifetime is 120) needs only
  the usual: `migrate --force` adds a nullable
  `attribution` to `checkouts`, `licence_orders` and `users`. Check, each
  answering 301:
  `curl -sI 'https://visualisierungs-akademie.ch/?gclid=TEST' | grep -i '^location'`
  reads `…/de?gclid=TEST`, and
  `curl -sI 'https://3d-software.ch/?gclid=TEST&sort=1' | grep -i '^location'`
  reads `https://visualisierungs-akademie.ch/de/angebote/software?gclid=TEST`.
  Then, in `php artisan tinker` after the first order placed on the site:
  `App\Models\Checkout::latest('id')->value('attribution')` (or
  `LicenceOrder`) holds at least `landing` and `at`. And
  `config('session.lifetime')`: 120 is what the doc assumes.
- **The pull with the footer's links and the map on a click** (branch
  `footer-privacy`, 2026-12-18, `19-conversion-tracking.md` *The banner and
  the Datenschutzerklärung*; merged the same day, and pulled with the
  tracking events below, in one go, at `f7d5f186`) needs only
  the usual: no migration, no new setting, and the bundle is committed.
  Check:
  `curl -s https://visualisierungs-akademie.ch/de/kontakt | grep -c '<script[^>]*src="https://maps.googleapis.com'`
  reads 0, and
  `curl -s https://visualisierungs-akademie.ch/de | grep -c 'kontakt#datenschutz'`
  reads 1. Then in a browser, once each: *Karte laden* on Kontakt draws the
  map (the first time the real key is used this way), and the cookie banner's
  *Datenschutzerklärung*, in a private window, opens *Impressum und
  Datenschutz* at the policy. The bar reads *«Cookies für Analyse und Werbung
  setzen wir nur mit deiner Zustimmung.»*
- **The pull with the tracking events** (branch `tracking-events`,
  2026-12-18, `19-conversion-tracking.md` *As built*, phase 1; **pulled the
  same day**, `f7d5f186`: by `curl`, Kontakt makes no request to Maps, the
  homepage links `kontakt#datenschutz`, the served bundle holds the bar's
  new sentence, the head carries the consent update, a course page and
  Rhinoceros's push `view_item`, all 145 sitemap URLs 200, no error logged;
  the steps in a browser below still to look at) needs only the
  usual: no migration, no new setting. Nothing counts differently until the
  container reads the new events. Check in a browser on the live site, the
  banner accepted, with `dataLayer.filter(e => e.event)` in the console after
  each: a course page holds `view_item`; *In den Warenkorb* adds
  `add_to_cart`; the address step `begin_checkout`, once per tab. And in the page's
  source, a returning visitor's `gtag('consent', 'update', …)` stands right
  after the defaults, before any push. `generate_lead` (it mails VIAK),
  `sign_up`, `newsletter_signup` and `purchase` with `user_data` are seen
  with the first real ones, not made up for the check.
- **The pull with the package update** (branch `security`, 2026-12-18,
  `Open-Questions.md` 92; **on staging and on production the same day**,
  production at `4831656c`: Laravel 13.48.0, `composer audit` clean on the
  server, all 145 sitemap URLs 200, the 98 built files served, `/mcp`
  and the messages API 401 without a sign-in, no error logged, the scheduler
  lists its tasks; **not seen yet: a real payment, a mail, Run My Accounts'
  09:00 run and an eLIS delivery on the new HTTP client and mailer**) needs
  only the usual: no migration of its own, no new setting, and
  the bundle is committed (new script hashes, the stylesheets byte for byte
  the same). `composer install` changes 94 packages. Check after it:
  `php artisan --version` reads 13.48 or later and
  `composer audit --locked --no-dev` finds nothing. One thing behaves
  differently: a failed login takes 200 ms whatever the reason (Fortify 1.45).
- **The pull with the hardening** (branch `hardening`, 2026-12-18,
  `21-security.md` *What stage 2 builds*; merged 2026-12-19, `ccf7be87`, **on no server yet**)
  needs only the usual: no migration, no new package, no script rebuilt.
  One optional `.env` line, `SECURITY_CSP_REPORT_ONLY=false`, takes the CSP
  header away; without it the header is sent, as Report-Only, and blocks
  nothing. Check after it, each by `curl -sI`:
  - `https://visualisierungs-akademie.ch/de` carries
    `strict-transport-security`, `x-content-type-options`, `x-frame-options`,
    `referrer-policy`, `permissions-policy` and
    `content-security-policy-report-only`, **each exactly once**, and no
    `content-security-policy` without `-report-only`. No HSTS there means PHP
    does not know the request came by https (`isSecure()`).
  - a file under `/build/assets/` carries `x-content-type-options: nosniff`
    once (Plesk's nginx does not serve static files itself, read
    2026-12-19, so the rules in `public/.htaccess` should reach them).
  - `https://visualisierungs-akademie.ch/.well-known/security.txt` answers
    200 with a `Contact` and an `Expires` in the future.
  - `storage/logs/csp-<date>.log` fills with lines as people visit. They are
    what the policy in `config/security.php` still gets wrong, not errors:
    read them after a few days and correct the list.
  - in a browser: the homepage with Tag Manager, Kontakt with *Karte laden*
    and the Turnstile box, a course page with its video, the basket priced,
    the dashboard. Nothing may look or behave differently; the console shows
    `[Report Only]` lines and no blocked resource.
  Twelve old messages lose pasted inline styles (`21-security.md`, *The
  output*); nothing else reads differently.
- **The pull with the nightly backup** (branch `backups`, 2026-12-19,
  `21-security.md` *The nightly backup*; **on production and switched on
  since 2026-12-19**, `84b85453`; the steps below were done that day). `composer
  install` brings spatie/laravel-backup 10.3 and Google's Drive client (eight
  packages; a composer script deletes every Google API but Drive's, 337 of
  them, on each install). No migration. It does nothing until switched on,
  and then only in production. To switch it on, in this order:
  1. **Google**, in VIAK's Workspace: a Cloud project with the Drive API
     enabled, a service account in it, and a JSON key for that account. The
     folder `Backups/Nächtlich (Website, automatisch)` in the shared drive
     *VIAK Data* (made 2026-12-19) shared with the service account alone,
     role *Content manager* (it uploads and moves to the trash). Not the
     drive, not `Backups`: the account is to reach nothing else, the
     hand-made backups included. If Google refuses the account as outside
     the organisation, the drive's setting for access from outside has to
     allow it.
  2. **The key** to `storage/google-backup-key.json` (scp, never by mail),
     then `chmod 600 storage/google-backup-key.json`. It is gitignored and
     outside `storage/app`, so never in a backup. Leave
     `GOOGLE_BACKUP_KEY_PATH` unset: the jailed shell and the crontab see the
     app under different absolute paths, and the default is right in both.
  3. **`.env`**: `BACKUP_ARCHIVE_PASSWORD` (from Passbolt),
     `BACKUP_NOTIFICATION_MAIL` (a malformed or missing address falls back
     to one that reaches nobody, rather than stopping artisan),
     `GOOGLE_BACKUP_SHARED_DRIVE_ID` (*VIAK Data*'s, `0AH1qwMyANtuKUk9PVA`),
     `GOOGLE_BACKUP_FOLDER_ID` (the folder's, `1JwsVHeqnGqx49gXegz4iaRFCWqkCrqL5`;
     with it the listings search by parent across drives, since the account
     is no member of the drive, [[GoogleDriveDisk]]), and last
     `BACKUP_ENABLED=true`. `BACKUP_DUMP_BINARY_PATH` is not needed: unset
     means `/usr/bin`. Then `php artisan config:cache` where the
     configuration is cached.
  4. **The first run by hand**, `php artisan backup:run`, **without** the
     `-d openssl.cafile` flags Run My Accounts needs (above). The disk brings
     its own CA bundle (composer/ca-bundle, [[GoogleDriveDisk]]); a flag would
     replace it with Stripe's, which lacks Google's root, and the run fails
     with *certificate verify failed*, as the first try did, 2026-12-19.
     It prints each step: the dump, the number of files, the zip's size
     (expect about 800 MB), the copy. The upload takes minutes. A failure
     prints its reason and mails it.
  5. **Check**: `php artisan backup:list` (also without flags) shows
     one backup on `backup-drive`, healthy, with its size; the shared drive
     holds `visualisierungs-akademie/<date>.zip` of that size; downloaded and
     opened with 7-Zip and the password, it lists `db-dumps/` and
     `storage/app/`, and without the password it opens nothing. `php artisan
     schedule:list` shows `backup:clean` at 02:00, `backup:run` at 02:30,
     `backup:monitor` at 09:15.
  6. **The next morning**: no mail is the good news (a success sends none);
     `backup:list` shows two backups.

  **To restore**, from the newest zip in *VIAK Data*, `Backups/Nächtlich (Website, automatisch)`
  (`visualisierungs-akademie/YYYY-MM-DD-HH-MM-SS.zip`, Swiss time), downloaded
  in the browser by a member of the drive. To fetch it from the server's
  shell through the app instead (`Storage::disk('backup-drive')->readStream`),
  run PHP with `-d openssl.cafile=vendor/composer/ca-bundle/res/cacert.pem`:
  the adapter downloads over a socket of its own, which sees neither the
  disk's CA bundle nor a system one, and fails with *Connection to
  www.googleapis.com failed* (read 2026-12-19).
  1. Open it with 7-Zip and the password from Passbolt:
     `7z x -p backup.zip` (it asks for the password). Out come
     `db-dumps/mysql-viak_production.sql.gz` and `storage/app/…`.
  2. The database: `gunzip db-dumps/mysql-viak_production.sql.gz`, then
     `mysql -h 127.0.0.1 -u <user> -p <database> < db-dumps/mysql-viak_production.sql`.
     Into a new, empty database first when the point is to compare, not to
     replace. **The two-factor secrets are encrypted with `APP_KEY`**
     (`users.two_factor_secret`, `two_factor_recovery_codes`, since TASK-9):
     restored under another key, every admin's second factor is unreadable,
     sign-in with it fails, and each has to switch it off and set it up again
     (an admin of the database clears the three columns). Keep `APP_KEY` with
     the backup password in Passbolt.
  3. The files: the zip's `storage/app` over the app's `storage/app`, owned
     `dsoftwa:psacln` like the rest. Then step 4 of *Every deploy*
     (`media:move-attachments`), `search:rebuild` and `optimize:clear`.
  4. What the zip does not hold, and so must come from elsewhere: `.env`, the
     OAuth keys `storage/oauth-*.key` (without them every claude.ai
     connection is made again), the logs. The resized images come back by
     themselves.
- **The pull that stops `booked_at` moving** (2026-12-19, found at the
  two-factor deploy). `bookings.booked_at` and `checkouts.completed_at` were
  production's only `timestamp NOT NULL` columns without a default, and
  MariaDB's `explicit_defaults_for_timestamp=0` had given both `ON UPDATE
  current_timestamp()`: marking an attendance on 2026-12-16 rewrote three
  bookings' dates (689, 706, 733; all 758 ported bookings compared against
  legacy's database `viak`, only these differed; no checkout had moved).
  `migrate` turns both into `dateTime` (values unchanged: the session runs in
  UTC and holds the strings the app wrote); then the three put back from
  legacy, as `port:users` converts them (`LegacyTime::local`): 689
  `2026-08-07 14:33:14`, 706 `2026-08-26 10:00:31`, 733 `2026-11-03 13:37:16`.
  `TimestampColumnsTest` now refuses such a column in any table.

- **The pull with two-factor sign-in** (TASK-9, `21-security.md` *Two-factor
  for admins*; **deployed 2026-12-19** at d3b0015d: the switch date set, the
  announcement mailed to the four admins, all 145 sitemap URLs 200). **The
  first `migrate` failed** on production's MariaDB 10.6
  (`explicit_defaults_for_timestamp=0`: a second `timestamp NOT NULL` in a
  table is refused) after adding the three `users` columns; those were empty
  and dropped by hand, the migrations changed to `dateTime`, and the second
  run went through. **A new migration on this server uses `dateTime`, or a
  nullable `timestamp`, never a `timestamp NOT NULL`.** No new
  package (Fortify's QR and TOTP libraries were installed already). In this
  order:
  1. The pull as in *Every deploy*; `migrate` adds three columns to `users`
     and the tables `trusted_browsers` and `two_factor_reminders`.
  2. **`.env`**: `TWO_FACTOR_REQUIRED_FROM=2026-12-23`, then
     `php artisan config:cache` where the configuration is cached. From that
     moment the dashboard shows the date to every admin without a second
     factor, and `two-factor:remind` (daily, through the existing crontab
     line) mails them.
  3. **Run the reminder once by hand**, so the announcement does not wait for
     the next morning: `php artisan two-factor:remind`. It prints whom it
     mailed.
  4. **Check**: signed in as an admin with a second factor in a private
     window, `/login` asks for the code at `/login/code`; after it, the same
     window signs in with the password alone. `php artisan schedule:list`
     shows `two-factor:remind`.
  5. **On the day**: an admin without a second factor who signs in lands on
     `/zwei-faktor` and gets the setup link by mail. Marcel's personal MCP
     token (*Studio Mac*, made 2026-12-14, without an end) stops 90 days after the date,
     on 2027-03-23, unless he makes a new one sooner.

  **To undo the switch** (an admin locked out with no app and no recovery
  code): empty `TWO_FACTOR_REQUIRED_FROM` and `config:cache`; every admin's
  rights hold again at once. For one account only: clear its three
  `two_factor_*` columns, and it is mailed the setup link at its next
  sign-in.

- **Tidying the old domains** (*Die alten Domains aufräumen*, 2026-12-19,
  `21-security.md` *Plesk*; nothing below is done unless a step says so).
  One subscription holds the live site and what is left of the three sites
  before it. **Removing a domain or subdomain in Plesk deletes its folder and
  the databases assigned to it**, and the old shop's assignments are crossed:
  `dsoftwa_live` hangs on `before.3d-software.ch`, `3d-software` (on
  `db01.metanet.ch`) on `live.3d-software.ch`, and `dsoftwa_before`, the
  shop itself, on `3d-software.ch`, which serves this app now. In this order:
  1. **Never touch**: the domains `visualisierungs-akademie.ch` and
     `3d-software.ch` and the subdomain `production.viak.ch`; the databases
     `viak_production` and `dsoftwa_before`; the mailbox
     `info@3d-software.ch`; production's crontab line. `3d-software.ch` stays
     even once nothing of the shop is left: the mailbox, the shop's database
     and the 301s ([[ShopRedirects]]) hang on it.
  2. **Dump every old database first**, encrypted and kept like the backup of
     2026-12-19 (`21-security.md`, *The order to act in*, 1: 7-Zip, AES-256,
     file names hidden, the same password from Passbolt, the same folder in
     the shared drive): on this server `dsoftwa_before` (the shop's orders
     from 2020-04 to the cutover, which fall under the ten years'
     retention), `dsoftwa_live`, `3d-db-old`, `viak` (the old academy, with a
     zip of its folder's `storage`), `viak_staging`, `wootest` and `wptest`;
     on `db01.metanet.ch` `3d-software`, `3d-software-update` and
     `3d-software-6421`. Plesk's *Datenbanken → Dump exportieren* makes them
     without the credentials leaving the panel. Open each dump before anything
     it holds goes: its table count, and for a shop database
     `SELECT MAX(order_date_time) FROM \`order\``.
  3. **The old shop's backend stays reachable for Oliver** as long as he
     needs it (`Open-Questions.md` 94). If today's way in no longer works: a
     subdomain of its own (`*.3d-software.ch` is a wildcard in the DNS, so any
     name resolves) with the shop's folder `httpdocs/3d-software.ch/public` as
     document root; a PHP version its Shopware 6.5 supports (8.2 only until
     2026-12-31, when its security support ends); the new address as
     `APP_URL` in the shop's `.env`, and as a domain of its sales channel only
     if the storefront is wanted too; and a lock in front, Plesk's
     password-protected directories or access from Oliver's address alone. Its
     database stays `dsoftwa_before`, local: it needs neither db01 nor remote
     access.
  4. **Deactivate, never remove**: the status menu of each to *Deaktiviert*,
     which keeps folder and databases and is undone by setting it back.
     `before.`, `update.`, `latest.` (a domain of its own in Plesk), `live.`,
     `new.` and `wootest.3d-software.ch`, and `staging.viak.ch`, whose line in
     *Geplante Aufgaben* is deleted first (it runs `schedule:run` every minute
     for a site in maintenance mode). Then a few weeks of watching: Oliver's
     work in the backend, the mailbox, production's log, the product domains.
  5. **Every product domain one 301 straight to the new site, over https.**
     First check which do that today (the loop under *The cutover*, *The
     product domains*, once with `https://` and once with `http://`): Plesk
     shows some of them without a certificate. `vray.ch` (and
     `hdrlightstudio.ch`) still forward by way of 3d-software.ch's old
     address: if their folders are in this Plesk they take the same
     `RedirectMatch` line, otherwise their forward is changed at Hoststar.
  6. **The three database users on db01 to local connections** once the old
     shop no longer needs them. The shop's own database is `dsoftwa_before`
     on this server, so nothing Oliver works with should hang on db01.
     **Done 2026-12-19 for two of the three** (`3d-software` and
     `3d-software-update`; `3d-software-6421` left as it was, the panel
     failed). Since then `update.3d-software.ch/public/` answers 500 with
     *Access denied* for its database, as expected; it answered 500 before
     too. `live.3d-software.ch` answers Apache's test page, 403.
  7. **Remove for good** only after Oliver is done with the shop and every
     dump of step 2 is checked and kept: the deactivated domains with their
     folders and databases, the old academy's folder
     (`httpdocs/visualisierungs-akademie.ch`), the old dumps
     (`/moved-out-of-web-2026-12-19`, the `*.sql.zip` at the top of the
     webspace, `httpdocs/stand_live.zip`). The product domains' folders stay:
     they are those domains' document roots.

## The cutover (once)

1. **A fresh production dump and storage snapshot**, taken at the same
   moment (the local copy is from 2026-09-11). Point `LEGACY_DB_*` and
   `LEGACY_STORAGE_PATH` at them.
2. The ports, in dependency order: `port:users`, `port:courses`,
   **`port:users` again**, `port:invoices`, `port:documents`, `port:media`,
   `port:messages` (`01-schema.md`, *Order*: the first `port:users` brings
   the people so each event finds its Kursleitung, the second the bookings).
   Each has `--dry-run`. Each one reports findings, and every finding is a
   decision. `port:messages` writes attachments to the private disk itself.
   Every ported row keeps **legacy's id** (`01-schema.md`, *Ids*), which Run
   My Accounts' customer numbers depend on. **Run them on an empty database.**
   **Then `php artisan catalogue:offers`** (`--dry-run` first): the new
   courses (ComfyUI and the others), unpublished, so the content below finds
   them by slug.
   **Then the content from staging** (`01-schema.md`, *Content from
   staging*): on staging `php artisan content:export` (it prints the folder,
   `storage/app/private/content/<date>`), copy that folder to production,
   there `php artisan content:import <folder> --dry-run`, read the dropped
   links, then without `--dry-run`. The Angebote, licences, categories,
   testimonials, news, Vorhaben, team and pages are then staging's, with
   their images and logos. **This replaces the `catalogue:*` steps below**
   (`categories`, `texts`, `logos`, `news`, `requirements`): staging already
   holds their result and everything VIAK edited after. They stay described
   for a fresh setup without staging.
   **The `catalogue:*` steps, only without a staging export:** `php artisan catalogue:offers` (`--dry-run` first, 2026-11-12):
   the Angebote and courses the client is still working on, unpublished
   (`database/data/offers.json`). *DaVinci Resolve Einführungskurs* stays
   as the live site has it (2026-12-14). Before
   `catalogue:categories`, which gives the new Angebote their categories.
   **Then `php artisan catalogue:categories`** (`--dry-run` first):
   `port:courses` brings legacy's three categories back, and this puts the
   client's five in their place with a first assignment to software, licence
   products and courses (`database/data/categories.json`, `14-angebote.md`).
   It lists what is on the site with no category; VIAK sets those in the
   dashboard. Rerunnable: what has a category is left alone.
   **Then `php artisan catalogue:texts`** (`--dry-run` first): the client's
   website texts onto the Angebot pages (`database/data/texts.json`). Empty
   fields only; it reports what it kept and any Angebot it did not find.
   **Then `php artisan catalogue:logos`** (`--dry-run` first, 2026-11-17):
   the Angebote' logos (`database/data/logos/{slug}.png`), after the port
   has made the software records they belong to.
   **Then `php artisan catalogue:news`** (`--dry-run` first): the homepage's
   first two news items (`database/data/news.json`), their links by slug,
   unless VIAK has written its own on staging and wants those instead.
   **Then `php artisan port:shop`** (`--dry-run` first, 2026-11-25): the
   orders and customers of 3d-software.ch (`05-licences.md`, *The old
   shop's orders*). Take the shop's database dump **the same day**, as close
   to switching its domain as possible: orders placed after the dump are lost.
   It is `dsoftwa_before` on the shop's own server (phpMyAdmin in Plesk; the
   `3d-software` database on db01 is a 2024 leftover). Check
   `SELECT MAX(order_date_time) FROM \`order\`` is that day, load it into a
   database of its own with `SET FOREIGN_KEY_CHECKS=0;` in front, point
   `SHOP_DB_*` at it. After `port:users`, so customers merge onto the VIAK
   accounts by email. Hand VIAK the list it writes
   (`storage/app/private/port/shop-orders.csv`): orders it counted as sent or
   paid, payments left open, the orders now in *Offene Bestellungen*. Drop
   the shop database afterwards.
3. **Step 4 of *Every deploy* again** (`media:move-attachments`), in case
   the storage was copied rather than ported.
   And step 7 (`search:rebuild`): the ports insert without Eloquent's
   events, so until it runs the search finds nothing.
4. **`php artisan port:verify`**: every polymorphic row has an existing
   class and owner, and the relation that reads it is named. Fails on a row
   that points at nothing ([[VerifyPort]]).
5. **`php artisan port:check-rentals`**: upcoming Veranstaltungen with more
   laptops rented than the room has, and the bookings holding them. Settle
   each with VIAK before its rental is invoiced: raise the count, or drop a
   laptop ([[CheckRentals]]). On the 2026-09-11 copy: one, event `eac2d8b5…`
   on 15.12.2026.
   Invoice 000419 at CHF −149.00 comes across as it stands (Marcel,
   2026-11-17: ignore it).
6. **`php artisan port:check-urls --base=https://<the new app's own host>`**,
   before the switch. **There is no DNS change** (Marcel, 2026-12-14): the
   domain stays on the Metanet host, and going live is pointing
   visualisierungs-akademie.ch's document root at the production app's
   `public/` in Plesk, as for 3d-software.ch below. **Plesk's PHP settings
   belong to the domain, not the folder**: in the same go set
   visualisierungs-akademie.ch to PHP 8.3, `upload_max_filesize` 32M and
   `post_max_size` 330M, as on the new app's own host, and its crontab line
   in, the old app's out (before the switch the new scheduler would double
   reminders and call Run My Accounts at 09:00). A rollback sets the PHP
   version back with the document root. Every URL legacy answers, followed on the rework. It fails
   when one does not land on a page, or needs more than one redirect to get
   there (the courses live under `/de/angebote` since 2026-10-29) ([[CheckLegacyUrls]], `Todo.md`, *The
   redirect map*). Under Herd, `/robots.txt` and `/favicon.ico` fail falsely.
   **And `php artisan port:check-shop-urls --base=https://<the new server>`**
   (2026-11-12): the old shop's 204 paths (`database/data/shop-redirects.json`,
   from the client's page tree), each resolved and its target asked for. It
   fails when a target is not a page; it lists the paths whose product is
   missing and that land on their Angebot instead ([[CheckShopUrls]]).
   **3d-software.ch switches with it.** Today its vhost serves the old
   Shopware from its own document root. Production starts on the same
   Metanet host (Marcel, 2026-11-12), so: in Plesk, set the document root of
   `3d-software.ch` (and `www.`) to the production app's `public/`, keeping
   the certificate. The app then answers those hosts, and `routes/web.php`
   sends every path on them to its page on visualisierungs-akademie.ch, one
   301 ([[ShopRedirects]]). Staging is not touched: it only lives in that
   vhost's folder, with a document root of its own. Check after:
   `curl -sI https://www.3d-software.ch/public/Bongo-2/RHN-1121` must answer
   301 to `https://visualisierungs-akademie.ch/de/angebote/software/bongo#bongo-2`
   (a licence product is a section of its software's licence page, [[SiteUrl]]).
   Plesk takes a minute after a document root change: the first requests
   answered Apache's 500 with `AH00124` (internal redirect loop), then it worked
   untouched (cutover 2026-12-14).
   **The product domains, right after that switch** (2026-12-14, the
   client's SEO check of 3d-software.ch's redirects). Each has a folder of
   its own in the same vhost, `httpdocs/<domain>/`, whose `.htaccess` holds
   `Redirect 301 / https://3d-software.ch/public/Shop/Produkte/…/`: after
   the switch that is two hops (domain, 3d-software.ch, the new page), and
   `Redirect` appends the path (`3dsoftware.ch` and `sketch-up.ch` even
   build `https://3d-software.chpublic/…`). Replace the one line in each with
   a `RedirectMatch`, which sends every path to one page and appends
   nothing. **Not before the switch**: the targets only exist on the new
   site. **Keep these folders** when `httpdocs` is tidied: they are the
   domains' document roots.

   | Folder in `httpdocs/` | `.htaccess` |
   |---|---|
   | `3dsoftware.ch` | `RedirectMatch 301 ^ https://visualisierungs-akademie.ch/de/angebote/software` |
   | `v-ray.ch` | `RedirectMatch 301 ^ https://visualisierungs-akademie.ch/de/angebote/v-ray` |
   | `rhino-3d.ch` | `RedirectMatch 301 ^ https://visualisierungs-akademie.ch/de/angebote/rhinoceros` |
   | `cinema-4d.ch` | `RedirectMatch 301 ^ https://visualisierungs-akademie.ch/de/angebote/cinema-4d` |
   | `zbrush.ch` | `RedirectMatch 301 ^ https://visualisierungs-akademie.ch/de/angebote/zbrush` |
   | `z-brush.ch` | `RedirectMatch 301 ^ https://visualisierungs-akademie.ch/de/angebote/zbrush` |
   | `formz.ch` | `RedirectMatch 301 ^ https://visualisierungs-akademie.ch/de/angebote/formz` |
   | `sketch-up.ch` | `RedirectMatch 301 ^ https://visualisierungs-akademie.ch/de/angebote/sketchup-pro` |
   | `maxwell-render.ch` | `RedirectMatch 301 ^ https://visualisierungs-akademie.ch/de/angebote/software` |

   The folder names follow `v-ray.ch`'s; a domain's document root in Plesk
   (Hosting-Einstellungen) says where its file is. sketch-up.ch went to the
   shop's start page; it now gets SketchUp's Angebot. Maxwell has no page,
   so its domain gets the software list.
   **Left out: `vray.ch` and `hdrlightstudio.ch`**, whose DNS is at Hoststar
   (no access, Marcel). Their A records point at this host and they forward
   to 3d-software.ch the same way, so they keep working with two hops. If
   their folders turn up in this Plesk, the same line applies
   (`…/de/angebote/v-ray`, `…/de/angebote/hdr-light-studio`); DNS need not
   change. Not on the list at all: `keyshot.ch` and `form-z.ch`, which are
   not registered (whois, 2026-12-14).
   Check after, each must answer one 301 to visualisierungs-akademie.ch:

   ```sh
   for d in 3dsoftware.ch v-ray.ch rhino-3d.ch cinema-4d.ch zbrush.ch z-brush.ch formz.ch sketch-up.ch maxwell-render.ch; do
     echo "$d: $(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' https://www.$d/irgendwas)"
   done
   ```

   **When visualisierungs-akademie.ch moves to cyon** (planned, no date):
   either 3d-software.ch's DNS goes with it and the domain becomes an alias
   there (nothing else changes), or it stays on Metanet and its document
   root gets an `.htaccess` with the map's 204 rules written out, each a 301
   to the new host. That file is frozen at writing: a product added later
   only catches its old URL once the file is written again, and a path the
   map does not name loses the article-number fallback (2026-12-15). Not
   built; a command that writes it from `ShopRedirects` is a small job.

   **Search Console, around the switch** (`18-seo.md`, *SEO and
   GEO*). Whoever holds VIAK's Google account; the steps are Google's:
   - **Export *Leistung*** (queries and pages, the 3 months before the
     switch) for both properties, visualisierungs-akademie.ch and
     3d-software.ch: the baseline for "not worse than before". Search Console
     keeps 16 months, so it can still be pulled after the switch, but not
     forever. **visualisierungs-akademie.ch done 2026-12-17**
     (`history/search-console-2026-12-17/`, `18-seo.md`, *Search Console
     baseline*); **3d-software.ch has none**: its domain property was
     created for the switch and holds data only from 2026-12-16 (Windsor,
     2026-12-19), so its before is Semrush's (`18-seo.md`, *Watching the
     rankings*).
   - **After**: in the visualisierungs-akademie.ch property, submit
     `https://visualisierungs-akademie.ch/sitemap.xml`. In the 3d-software.ch
     property, *Einstellungen → Adressänderung* to visualisierungs-akademie.ch:
     the whole domain moves, which is what the tool is for. It checks the
     301s itself, so only after `port:check-shop-urls` passes. **Sitemap
     submitted (Oliver); the check passed on production 2026-12-19; the
     address change is Oliver's** (TASK-35).
   - **The weeks after**: *Seiten* → *Nicht gefunden (404)* in both, and the
     rankings for *rhino*, *rhinoceros*, *zbrush*, *cinema 4d*, *enscape*,
     *twinmotion*. A few weeks of movement is the 301s settling; a page that
     stays down is a content question (`Open-Questions.md` #84).
   - **Semrush, weekly until the end of January 2027** (Christoph;
     `18-seo.md`, *Watching the rankings*): Position Tracking has
     both domains on the same 54 keywords, daily, so the shop's positions
     before the switch are on record (project *3D Software*) beside ours
     (*VisAk - Software*). What the set missed of the shop's keywords
     (*cinema 4d*, *enscape*, *lumion* …) is tracked since 2026-12-17.
   - **Core Web Vitals**: PageSpeed Insights on `/de`, a course and an
     Angebot, mobile, once production answers; not measured before
     (staging is another server).
   - **Links in the copy, once `seo-geo` is deployed**
     (`18-seo.md`, *The audit after the switch*): `php artisan
     content:relink` on production, read the list, then `php artisan
     content:relink --write`. It rewrites links that reach their page through
     a redirect (legacy's `/de/kurs/…/{uuid}`, the relative `../../de/…`) to
     the page itself, and lists the ones ending in a 404 for an editor. It
     asks the app itself, so it opens a session per link it checks; a rerun
     finds nothing to do.
   - **Alt texts, same moment**: `php artisan media:import-alts`, then with
     `--write`. Fills the 73 public pictures' empty alt texts from
     `database/data/media-alts.json`, never one set in the dashboard. Files
     it names but cannot find are listed: a picture replaced since
     2026-12-16, harmless.
7. The new GTM container version, published together with the document-root switch
   (`11-tracking.md`, step 5). If the `purchase` event is built by then
   (`11-tracking.md`, *Step 2 worked out, 2026-11-02*): take the *form
   submit* trigger off the old Ads conversion and set that action to
   secondary. If it is not built, leave the trigger: every form, a booking
   among them, keeps counting as CHF 100.
   **After the switch**, Tag Assistant on the live domain: accept the banner,
   and `ad_storage` and `analytics_storage` must read *Gewährt* under
   *Aktueller Status* on the next *Container geladen* (`11-tracking.md`, *Step
   2 worked out, 2026-11-02*; on staging only `window.dataLayer` can show it).
8. **Before the first Firmenkurs is invoiced in production**: confirm with
   VIAK that Run My Accounts takes the Firmenkurs customer numbers
   (`VIAK_F{Firmenkurs id}`, beside the accounts' `VIAK_{user id}`) the way it
   takes a new student's, and that the `F` suits their bookkeeping
   (`16-firmenkurse.md`).
9. **Stripe, in the account's live mode** (`13-checkout.md`, *TWINT beside
   the card*). Marcel has dashboard access; nothing is needed from VIAK. It is
   the account the live site already uses, and the same steps that were done
   in test mode for staging (2026-11-25):
   - **TWINT on**: Settings → Payment methods. The payment page asks for card
     and TWINT, and Stripe refuses a method the account lacks.
   - **The webhook**, new (the live site has none): Entwickler/innen →
     Webhooks (*Ereignisziel erstellen*): *Ihr Konto*, *Momentaufnahme*, the
     newest API version, the one event `checkout.session.completed`, type
     *Webhook-Endpunkt*, URL `https://visualisierungs-akademie.ch/stripe/webhook`.
   - **Production's `.env`**: `STRIPE_SECRET=sk_live_…` (the live site's
     secret key) and `STRIPE_WEBHOOK_SECRET=whsec_…` (the new endpoint's
     signing secret), then rebuild the config cache.
   - **Check**: the first real payment after the switch. In the dashboard
     the webhook's delivery must read `200`, and the invoice must be paid in
     the Backoffice. Not a test payment of our own: in production it would
     post to Run My Accounts too, and a Stripe refund does not undo that.
