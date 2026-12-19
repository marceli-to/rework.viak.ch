---
id: TASK-2
title: >-
  Plesk backups of files and databases, with a remote storage and one restore
  tried
status: To Do
assignee:
  - '@christoph'
  - '@marcel'
created_date: '2026-12-19T09:26:22Z'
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
- [ ] #1 The Plesk backup schedule is on and covers files and databases
- [ ] #2 Backups go to a storage outside the host
- [ ] #3 One backup has been restored somewhere as a trial, and the result is written in 21-security.md
- [ ] #4 Deploy.md says where the backups are and how to restore one
<!-- AC:END -->
