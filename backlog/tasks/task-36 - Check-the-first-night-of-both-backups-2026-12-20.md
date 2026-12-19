---
id: TASK-36
title: Check the first night of both backups (2026-12-20)
status: To Do
assignee:
  - '@christoph'
created_date: '2026-12-19T11:37:38Z'
due_date: '2026-12-20'
labels:
  - security
  - host
  - backup
dependencies:
  - TASK-2
documentation:
  - .rework/21-security.md
  - .rework/Deploy.md
priority: high
type: task
ordinal: 36000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
The night of 2026-12-19 to 20 both backups run on their own for the first time. The app's nightly backup (database and storage/app, AES-256, to VIAK Data, Backups/Nächtlich (Website, automatisch)) cleans at 02:00, runs at 02:30 and is checked at 09:15; it was switched on 2026-12-19 and one run by hand passed (664 MB, 37 s). Plesk's own backup (daily 03:30, incremental, weekly full) was switched on the same day, but its run by hand failed on the server: copy(/usr/local/psa/PMM/tmp/…): Failed to open stream. Both mail only on failure, to hallo@viak.ch: no mail is the good news. Check on the server: ssh viak-metanet, cd /httpdocs/production.viak.ch, /opt/php83/bin/php artisan backup:list (no -d openssl flags, Deploy.md, The pull with the nightly backup). Plesk: Websites & Domains, Backup Manager. The mail to Metanet's support for a failed Plesk run was drafted on 2026-12-19 in the conversation; it names the error text and asks them to fix the PMM tmp folder.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 hallo@viak.ch has no failure mail from the app's backup or cleanup of the night, and backup:list shows two backups on backup-drive, the newest from 2026-12-20 around 02:30, healthy
- [ ] #2 The 09:15 monitor mailed nothing (no unhealthy backup)
- [ ] #3 Plesk's 03:30 run is read in the Backup Manager, and its result (done, or the error text word for word) is in TASK-2's notes
- [ ] #4 If Plesk's run failed: the mail to Metanet's support is sent with the error text, and the day it went is in TASK-2's notes
<!-- AC:END -->
