---
id: TASK-9
title: Two-factor sign-in for admins
status: In Progress
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:30Z'
updated_date: '2026-12-19T12:13:57Z'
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
- [ ] #1 An admin can set up an authenticator app from their profile and is asked for a code at sign-in
- [ ] #2 Recovery codes are shown once at setup and work once each
- [ ] #3 After a correct code the browser is trusted for 30 days: there the password alone signs in; the profile lists trusted browsers and forgets one or all; a new password or second factor forgets all
- [ ] #4 A setting makes two-factor a must for admins from a date; from then an admin without it keeps the role but it grants nothing, and is never sent to set it up with the password alone
- [ ] #5 An admin whose rights rest sets it up through a link mailed to the account's address, and has the rights back at once
- [ ] #6 The MCP OAuth sign-in goes through the same two-factor step
- [ ] #7 Tests cover setup, sign-in with and without a code, the trusted browser, recovery codes, the switch and the mailed setup link
- [ ] #8 17-mcp.md and 21-security.md say what was built; VIAK has named the day it becomes a must
- [ ] #9 Until the date every admin without two-factor sees a dashboard banner with the date and a link to the profile; the Benutzer list shows who has it
- [ ] #10 Each admin without two-factor gets a mail when the date is set, a week before and the day before
- [ ] #11 Setting up or removing a second factor sends a mail to the account's address
- [ ] #12 A personal MCP token is made only after a two-factor code and expires after 90 days; a token made before the switch date expires 90 days after it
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
