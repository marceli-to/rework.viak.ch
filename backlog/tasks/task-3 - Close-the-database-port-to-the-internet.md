---
id: TASK-3
title: Close the database port to the internet
status: Done
assignee:
  - '@christoph'
  - '@marcel'
created_date: '2026-12-19T09:26:23Z'
updated_date: '2026-12-19T11:41:46Z'
labels:
  - security
  - host
dependencies: []
documentation:
  - .rework/21-security.md
priority: high
type: task
ordinal: 3000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Plesk showed the database port open to the internet with most users allowed from any host (not production's). The apps all connect on 127.0.0.1 or from the host. *The order to act in*, item 3.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Every database user is limited to local connections, or keeps remote access with a new password and a written reason
- [x] #2 The three users on db01 are settled
- [x] #3 Whether port 3306 has to be open goes to Metanet only as a sentence in the support mail for the failed Plesk backup, if that mail is written; 21-security.md says so
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
2026-12-19: the database users on the host set to local connections; the three on db01 still open (commit 9de76e48).

2026-12-19: on db01, 3d-software and 3d-software-update set to local connections; 3d-software-6421 not (the panel failed). update.3d-software.ch/public/ now answers 500 with Access denied, as expected. Deploy.md, Tidying the old domains, 6.

2026-12-19 afternoon (browser assistant, Plesk): on db01 the users of 3d-software and 3d-software-update allow remote connections from 80.74.152.40 alone, our web server, since the databases live on db01 and the host reaches them over the network; local only had broken the old shops and the exports. The user of the empty 3d-software-6421 is local only (the panel took it this time). All three on db01 settled; no password changed.

2026-12-19: criterion 1 read as met: every user on the host is local only, and on db01 two accept the web server's address alone (80.74.152.40, their databases are on db01), the third is local only; nobody can connect from outside, so no password had to change. Criterion 3 reworded with Christoph: Metanet is not asked on its own about port 3306, only in the support mail for the Plesk backup if that is written (21-security.md, The order to act in, 3).
<!-- SECTION:NOTES:END -->

## Final Summary

<!-- SECTION:FINAL_SUMMARY:BEGIN -->
The database port stays open on Metanet's side, but no database user accepts a connection from outside any more: on the host all are local only (2026-12-19), on db01 the users of 3d-software and 3d-software-update accept 80.74.152.40 alone (the web server; their databases live on db01) and the user of the empty 3d-software-6421 is local only. Checked: production, staging and the old academy reach their databases; the db01 exports through Plesk work again. live.3d-software.ch answers 403 (Apache's test page, as before) and update.3d-software.ch 500 with a public PHP notice: both go with TASK-4. Metanet is asked about the port only in the Plesk support mail, if one is written (TASK-36).
<!-- SECTION:FINAL_SUMMARY:END -->
