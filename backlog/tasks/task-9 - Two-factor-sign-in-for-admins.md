---
id: TASK-9
title: Two-factor sign-in for admins
status: To Do
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:30Z'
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
- [ ] #3 A setting makes two-factor a must for admins; an admin without it is sent to set it up before anything else
- [ ] #4 The MCP OAuth sign-in goes through the same two-factor step
- [ ] #5 Tests cover setup, sign-in with and without a code, recovery codes and the switch
- [ ] #6 17-mcp.md and 21-security.md say what was built; VIAK has named the day it becomes a must
<!-- AC:END -->
