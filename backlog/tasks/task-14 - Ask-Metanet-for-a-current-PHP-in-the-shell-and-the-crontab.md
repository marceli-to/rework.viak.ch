---
id: TASK-14
title: Ask Metanet for a current PHP in the shell and the crontab
status: To Do
assignee:
  - '@marcel'
created_date: '2026-12-19T09:26:36Z'
labels:
  - host
dependencies: []
documentation:
  - .rework/21-security.md
  - .rework/Deploy.md
priority: low
type: chore
ordinal: 14000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
The website runs PHP 8.4 in Plesk, but the shell and the crontab run PHP 8.3.21, so the scheduler runs on another PHP than the site. *To decide*, 5.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 The crontab line runs the same PHP version as the website
- [ ] #2 Deploy.md names the PHP binary the crontab uses
<!-- AC:END -->
