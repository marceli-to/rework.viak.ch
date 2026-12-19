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
updated_date: '2026-12-19T11:41:47Z'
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

2026-12-19 afternoon: the webspace root still holds the unencrypted Plesk exports of today (3d-db-old, 3d-software-6421, dsoftwa_before, dsoftwa_live, viak, viak_staging, wootest, wptest; about 25 MB, not served on the web) and older zips of the shop's databases (3d-software 2021-02 to 2022-01, six files of 19 to 31 MB; 3d-software-update 2022-01 and 2024-01). Today's are kept encrypted in the drive and can go; the older ones are not yet copied anywhere. Still to export: 3d-software and 3d-software-update on db01 (their users to allowed host 80.74.152.40 first).

2026-12-19: the eight older shop database zips of the webspace root (3d-software 2021-02 to 2022-01, 3d-software-update 2022-01 and 2024-01) encrypted (7z AES-256, hidden names, the backup password), each checked against the original and against a wrong password, and kept in the shared drive, Backups/2026-12-19 Alte Datenbanken (sizes compared to the byte). Then all 16 unencrypted .sql.zip in the webspace root deleted (Christoph's yes): the eight Plesk exports of today and these eight. No archive is left in the root. The encrypted copies are also on Christoph's machine, D:\Backups\viak-2026-12-19\alte-datenbanken.

2026-12-19 afternoon: 3d-software (225 tables, 83 235 264 bytes) and 3d-software-update (265 tables, 8 393 232 bytes) exported from db01 through Plesk, both with mysqldump's completion line and the table count Plesk shows; encrypted like the others and checked, the unencrypted local copies deleted. Their encrypted copies are on Christoph's machine, D:\Backups\viak-2026-12-19\alte-datenbanken; to go into the drive by hand (over the connector's size), then the two unencrypted exports in the webspace root can be deleted.

2026-12-19: both db01 exports are in the shared drive (sizes compared to the byte), and the two unencrypted ones in the webspace root deleted (Christoph's yes). The root holds no database export any more.
<!-- SECTION:NOTES:END -->
