---
id: TASK-2
title: >-
  Plesk backups of files and databases, with a remote storage and one restore
  tried
status: In Progress
assignee:
  - '@christoph'
  - '@marcel'
created_date: '2026-12-19T09:26:22Z'
updated_date: '2026-12-19T10:54:19Z'
labels:
  - security
  - host
dependencies: []
documentation:
  - .rework/21-security.md
priority: high
type: task
ordinal: 2000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Plesk, read on 2026-12-19, keeps no backup of files or databases: the schedule is switched off. The hand-made dump and storage copy of 2026-12-19 (encrypted, in the VIAK shared drive) is only the floor until this runs. *The order to act in*, item 2; *To decide*, 3.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 The Plesk backup schedule is on and covers files and databases
- [x] #2 Backups go to a storage outside the host
- [ ] #3 One backup has been restored somewhere as a trial, and the result is written in 21-security.md
- [ ] #4 Deploy.md says where the backups are and how to restore one
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
2026-12-19: the Plesk schedule switched on (daily 03:30, incremental, weekly full, 2 full kept, files and databases, four exclusions, failures to hallo@viak.ch). The backup by hand failed on the server (PMM tmp file missing): reported to Metanet. Remote storage: Plesk offers FTP only; the app's own nightly backup to the shared drive is being built (branch backups). 21-security.md, The order to act in, 2.

2026-12-19: the second layer is live: the app's nightly backup (database and storage/app, AES-256, in VIAK Data, Backups/Nächtlich) switched on in production (84b85453). The first run by hand at 11:47: 664 MB, 37 s; fetched back on the server, every file AES-256, refused without and with a wrong password, with the right one 75 tables. Schedule: clean 02:00, run 02:30, monitor 09:15, failures to hallo@viak.ch. This meets criterion 2 for the app's data (database and storage/app); Plesk's own backup still stays on the host and its hand run failed (Metanet). .env and the OAuth keys are in neither, 21-security.md, The nightly backup.
<!-- SECTION:NOTES:END -->
