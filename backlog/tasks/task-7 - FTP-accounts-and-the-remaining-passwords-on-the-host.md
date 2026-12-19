---
id: TASK-7
title: FTP accounts and the remaining passwords on the host
status: To Do
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:28Z'
labels:
  - security
  - host
dependencies: []
documentation:
  - .rework/21-security.md
priority: medium
type: chore
ordinal: 7000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Plesk lists FTP accounts nobody uses. *The order to act in*, item 5.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Unused FTP accounts are removed
- [ ] #2 The FTP accounts that stay, and the database users that keep remote access, have new passwords, kept in Passbolt
<!-- AC:END -->
