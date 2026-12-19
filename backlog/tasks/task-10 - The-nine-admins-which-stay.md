---
id: TASK-10
title: 'The nine admins: which stay'
status: Done
assignee:
  - '@oliver'
created_date: '2026-12-19T09:26:31Z'
updated_date: '2026-12-19T12:09:24Z'
labels:
  - security
  - client
dependencies: []
documentation:
  - .rework/21-security.md
priority: medium
type: task
ordinal: 10000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Production has nine admin accounts. Each one reaches all customer data and, through the MCP server, can hand it to an AI client. VIAK says which stay. *To decide*, 4.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 VIAK has named the admins that stay
- [x] #2 The others are deactivated or lose the admin role
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
2026-12-19: decided by Christoph for VIAK; four stay (Christoph Deiters, Güneş Direk, Marcel Stadelmann, Oliver Baumberger). The admin role was taken on production from Oliver Schmid (keeps Experte), Adrianna Costamagna, Lutz Kögler, Benedikt Flüeler and Bettina Puorger; the accounts stay, none had an open session or a token (21-security.md, To decide 4; commit cdd28829). Re-read on production the same day: exactly those four accounts hold the admin role.
<!-- SECTION:NOTES:END -->

## Final Summary

<!-- SECTION:FINAL_SUMMARY:BEGIN -->
Four admins remain on production: Christoph Deiters, Güneş Direk, Marcel Stadelmann and Oliver Baumberger. The other five lost the role and keep their accounts (Oliver Schmid stays Experte). Checked on production: exactly these four accounts are admins. Recorded in 21-security.md, To decide 4. Two-factor for the four is TASK-9.
<!-- SECTION:FINAL_SUMMARY:END -->
