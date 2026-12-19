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
updated_date: '2026-12-19T09:49:45Z'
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

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
2026-12-19: Deploy.md, Production, *Tidying the old domains*, steps 2 and 7, replaces the old app's 'rollback for a few weeks' point. dsoftwa_before, the shop itself, is on the never-touch list (Oliver's backend, the ten years' retention of its orders): criterion 3's 'the old shop database' means the copies (dsoftwa_live, 3d-db-old, the three on db01), not it. Removing for good waits for Open-Questions 94.

2026-12-19: Plesk exports of 3d-db-old and 3d-software-6421 are empty (no table in either); both kept encrypted in the shared drive, Backups/2026-12-19 Alte Datenbanken, and can go without more ado. The open db01 user of 3d-software-6421 guards an empty database.

2026-12-19: Plesk exports of dsoftwa_before (265 tables), dsoftwa_live (265), viak (44), viak_staging (78), wptest (57) and wootest (empty) checked complete (table count as Plesk shows, the dump's completion line) and kept encrypted beside the other two, in D:\Backups\viak-2026-12-19\alte-datenbanken and in the shared drive (dsoftwa_before by hand, 16 MB). wptest, assigned to no site, holds the WordPress of wootest.3d-software.ch; wootest is empty. Not exported: 3d-software and 3d-software-update on db01, refused since their users were set to local connections. Plesk keeps each export in the webspace root (24 MB, unencrypted, not served).
<!-- SECTION:NOTES:END -->
