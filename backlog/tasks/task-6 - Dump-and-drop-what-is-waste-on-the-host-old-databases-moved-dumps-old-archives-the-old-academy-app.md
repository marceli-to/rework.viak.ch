---
id: TASK-6
title: >-
  Dump and drop what is waste on the host: old databases, moved dumps, old
  archives, the old academy app
status: To Do
assignee:
  - '@christoph'
  - '@marcel'
created_date: '2026-12-19T09:26:26Z'
labels:
  - security
  - host
dependencies:
  - TASK-2
  - TASK-4
  - TASK-5
documentation:
  - .rework/21-security.md
  - .rework/Deploy.md
priority: medium
type: chore
ordinal: 6000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
The host still holds the old databases, the dumps moved out of the web folder on 2026-12-19, old archives, and the old academy app with its database `viak`, which is reachable from the internet with a password. Deploy.md keeps the old app as the rollback for a few weeks after the switch of 2026-12-14. *The order to act in*, item 6; *To decide*, 2.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 A dump of each database and a zip of the old app's storage are kept, encrypted, before anything is dropped
- [ ] #2 The old academy app's folder and its database `viak` are gone
- [ ] #3 The old shop database, `viak_staging`, the moved dumps and the old archives are gone
- [ ] #4 21-security.md lists what was removed, on which day, and where its copy is
<!-- AC:END -->
