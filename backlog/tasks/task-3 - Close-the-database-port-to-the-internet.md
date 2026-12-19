---
id: TASK-3
title: Close the database port to the internet
status: In Progress
assignee:
  - '@christoph'
  - '@marcel'
created_date: '2026-12-19T09:26:23Z'
updated_date: '2026-12-19T09:41:35Z'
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
- [ ] #1 Every database user is limited to local connections, or keeps remote access with a new password and a written reason
- [ ] #2 The three users on db01 are settled
- [ ] #3 Metanet has answered whether port 3306 has to be open at all, and the answer is in 21-security.md
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
2026-12-19: the database users on the host set to local connections; the three on db01 still open (commit 9de76e48).

2026-12-19: on db01, 3d-software and 3d-software-update set to local connections; 3d-software-6421 not (the panel failed). update.3d-software.ch/public/ now answers 500 with Access denied, as expected. Deploy.md, Tidying the old domains, 6.
<!-- SECTION:NOTES:END -->
