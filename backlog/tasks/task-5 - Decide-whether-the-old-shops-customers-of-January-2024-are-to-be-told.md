---
id: TASK-5
title: Decide whether the old shop's customers of January 2024 are to be told
status: To Do
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:25Z'
labels:
  - security
dependencies: []
documentation:
  - .rework/21-security.md
priority: high
type: task
ordinal: 5000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
A dump of the Shopware shop of January 2024 (by name and date: customers, addresses, password hashes) was public at update.3d-software.ch until 2026-12-19. The access logs reach back only to 2026-10-31 and show no other request for it; for the time before there is no log. Whether this is a breach to report or to tell the people concerned under the nDSG has to be judged. *To decide*, 1.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 The judgement (tell or not, report or not) is written in 21-security.md with who made it and why
- [ ] #2 If the customers are to be told: the notice is sent and its date recorded
<!-- AC:END -->
