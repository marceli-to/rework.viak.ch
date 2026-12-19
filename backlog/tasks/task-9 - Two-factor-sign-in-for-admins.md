---
id: TASK-9
title: Two-factor sign-in for admins
status: Done
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:30Z'
updated_date: '2026-12-19T16:15:58Z'
labels:
  - security
  - dashboard
dependencies: []
documentation:
  - .rework/21-security.md
  - .rework/17-mcp.md
priority: high
type: feature
ordinal: 9000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Admins sign in with a password alone, and an admin account reaches every customer, invoice and order, and through the MCP server the same data from claude.ai. Decided 2026-12-18 (Christoph): build it with an authenticator app, enforced by a switch once the admins have set it up. It replaces the *no 2FA* of 2026-11-25 in 17-mcp.md. *To decide*, 6.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 An admin can set up an authenticator app from their profile and is asked for a code at sign-in
- [x] #2 Recovery codes are shown once at setup and work once each
- [x] #3 After a correct code the browser is trusted for 30 days: there the password alone signs in; the profile lists trusted browsers and forgets one or all; a new password or second factor forgets all
- [x] #4 A setting makes two-factor a must for admins from a date; from then an admin without it keeps the role but it grants nothing, and is never sent to set it up with the password alone
- [x] #5 An admin whose rights rest sets it up through a link mailed to the account's address, and has the rights back at once
- [x] #6 The MCP OAuth sign-in goes through the same two-factor step
- [x] #7 Tests cover setup, sign-in with and without a code, the trusted browser, recovery codes, the switch and the mailed setup link
- [x] #8 17-mcp.md and 21-security.md say what was built; VIAK has named the day it becomes a must
- [x] #9 Until the date every admin without two-factor sees a dashboard banner with the date and a link to the profile; the Benutzer list shows who has it
- [x] #10 Each admin without two-factor gets a mail when the date is set, a week before and the day before
- [x] #11 Setting up or removing a second factor sends a mail to the account's address
- [x] #12 A personal MCP token is made only after a two-factor code and expires after 90 days; a token made before the switch date expires 90 days after it
- [x] #13 An account with a second factor stays signed in on a trusted browser for as long as it is trusted, and is signed in nowhere else: forgetting a browser signs it out at its next request
<!-- AC:END -->

## Implementation Plan

<!-- SECTION:PLAN:BEGIN -->
Branch two-factor, worktree D:/Documents/viak.ch-two-factor. Fortify's two-factor *feature* stays off, so none of its /user/two-factor-* management routes exist; its actions, trait and challenge controller are used directly.
1. Core (Claude): users columns + trusted_browsers table; TwoFactor support (required_from from config security.two_factor, Europe/Zurich); login pipeline via Fortify::authenticateThrough with a step that challenges unless the browser is trusted; challenge page /login/code (Fortify's controller, own responses: German error, trusted-browser cookie for 30 days); a User observer forgets trusted browsers on a new password or second factor.
2. Resting rights (Claude): hasRole(Admin) false while the role rests, holdsRole() for the raw pivot; LoginResponse and the dashboard send a resting admin to /zwei-faktor, which mails a signed setup link (60 min, needs the same signed-in user); setup page with QR, code, recovery codes once.
3. MCP (Claude): OAuth goes through /login (checked); token store needs a code, expires_at +90 days, tokens without expiry stop 90 days after the switch date (McpAccess).
4. Dashboard API (Claude) then Vue (Sonnet subagent, own worktree): profile section setup/confirm/disable/regenerate with code, trusted browser list, code field on the MCP token form, banner until the date, 2FA column in Benutzer.
5. Mails (Sonnet subagent, own worktree): reminders on setting the date, a week and a day before (daily command, sent-once table), a mail on setup and removal.
Then tests, RouteInventoryTest rows, 21-security/17-mcp/Deploy.md (TWO_FACTOR_REQUIRED_FROM=2026-12-23, migrate, scheduler).
<!-- SECTION:PLAN:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
2026-12-19: built on branch two-factor (worktree D:/Documents/viak.ch-two-factor), not merged, not deployed.
- Core (c66b6c3a): login pipeline with ChallengeUnlessTrusted, /login/code, trusted_browsers (30 days), resting admin role via User::hasRole/holdsRole, /zwei-faktor with the signed setup link, dashboard API, MCP tokens behind a code and 90 days. Fortify's two-factor feature stays off on purpose (its /user/two-factor-* routes would set up behind the password alone); a test asks them for 404.
- Vue (949808fe, Sonnet subagent, reviewed): profile section, banner in App.vue, code field on MCP tokens, 2FA badge in the customer list. Build only; not clicked through in a browser.
- Mails (e0f3f920, Sonnet subagent, reviewed): two-factor:remind daily 08:00 with two_factor_reminders (announce / week / day, deploy-on-21-for-23 tested), notice mail on confirm and disable via a discovered listener, previews.
- f59ce111: no Tag Manager on the pages showing the key or the codes (x-layout.site secret).
- Docs: 21-security *How it is built*, Deploy.md *The pull with two-factor sign-in* (TWO_FACTOR_REQUIRED_FROM=2026-12-23), restore note now says APP_KEY is needed for the secrets; 17-mcp's no-2FA struck.

Full suite on a2607bb2 + the test fix: all green (1892, 2 skipped; the one red was the new Tag Manager test's CSRF class, fixed). Open: #6 holds by construction (the consent comes after /login, which asks the code; McpOAuthTest covers the redirect to /login) but no test walks OAuth through the code; #9 is built and its data tested, the dashboard not yet clicked through in a browser.

2026-12-19: clicked through locally in Chrome (headless, playwright-core, dev-admin@viak.test, switch date 23.12.): banner before setup and gone after; setup with QR and key, wrong code refused, recovery codes once; trusted browser listed; MCP token needs a code and shows gültig bis 19.03.2027; customer list 2FA / ohne 2FA; same browser signs in with the password alone, a fresh one is sent to /login/code, refuses a wrong code and passes a right one. Found and fixed: the trusted browser was listed as its raw user agent.

2026-12-19, after the merge (Christoph asked whether the sign-in should not be remembered as well): an account with a second factor is always remembered at sign-in (remember cookie 30 days, config/auth.php) and RequireTrustedBrowser (web + api, before auth) keeps its session, open or restored, only while the trusted-browser cookie names a valid row; a remembered account without a second factor (switched off since) is signed out too. Abmelden renews the remember token: the remembered sign-in ends on every browser, the trust stays. Texts on /login/code and the profile changed. MCP tokens left as they are (fixed 90 days); the only one is Marcel's «Studio Mac», 1 real call (open invoices, 15.12.) in its log.

Verified 2026-12-19: suite 1910 passed, 2 skipped; in Chrome: remember cookie 30 days, a reopened browser without its session cookie is still signed in, Vergessen of this browser signs it out at the next click, signing in again asks the code and is remembered again.

Deployed 2026-12-19 (d3b0015d), TWO_FACTOR_REQUIRED_FROM=2026-12-23 in production's .env (backup .env.bak-two-factor-20261219), two-factor:remind run by hand: announcement queued and sent to Marcel Stadelmann, Güneş Direk, Christoph Deiters, Oliver Baumberger. First migrate failed on MariaDB's explicit_defaults_for_timestamp=0 (second timestamp NOT NULL); the three users columns it had added were empty and dropped, the migrations moved to dateTime (Deploy.md). Checks: 145 sitemap URLs 200, /login/code, /zwei-faktor, /dashboard redirect guests to /login, no new production.ERROR. Open: #6 (no test walks OAuth through the code).

2026-12-19: #6 tested and seen live. McpOAuthTest: an admin with a second factor goes authorize -> /login -> /login/code (password alone: no consent, wrong code: nothing) -> back to the consent -> token -> upcoming-events; an admin without a second factor after the switch date is sent to /zwei-faktor and sees Nicht verfügbar. Mcp + Accounts tests 126 passed, Pint clean. Live on production: Christoph's claude.ai org connector signed in with a code (trusted browser 17:01:32), connected 17:04, tools/call upcoming-events 200 at 17:07 (storage/logs/mcp-2026-12-19.log).
<!-- SECTION:NOTES:END -->

## Final Summary

<!-- SECTION:FINAL_SUMMARY:BEGIN -->
Admins sign in with an authenticator app (or a recovery code) after the password; a browser that gave a code is trusted for 30 days and stays signed in only while trusted. From the switch date, TWO_FACTOR_REQUIRED_FROM=2026-12-23 on production, an admin without a second factor keeps the role but it grants nothing until they set it up through a mailed link. The claude.ai connector's OAuth sign-in goes through the same code, personal MCP tokens need a code and last 90 days, and the four admins got the announcement, with reminders a day before. Deployed 2026-12-19 (d3b0015d). Verified: suite 1910 passed; clicked through in Chrome; the OAuth path through the code tested (McpOAuthTest) and seen on production with Christoph's connector. Follow-up, outside this task: by 2026-12-23 Marcel, Güneş and Oliver must have set up their second factor; Marcel's personal token «Studio Mac» ends 90 days after the switch date.
<!-- SECTION:FINAL_SUMMARY:END -->
