---
id: TASK-9
title: Two-factor sign-in for admins
status: To Do
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:30Z'
updated_date: '2026-12-19T12:00:05Z'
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
