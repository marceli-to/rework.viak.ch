---
id: TASK-30
title: Confirm the package update in real use
status: To Do
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:55Z'
labels:
  - deploy
  - ops
dependencies: []
documentation:
  - .rework/Deploy.md
priority: medium
type: task
ordinal: 30000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
The package update went to production on 2026-12-18 (Laravel 13.48, 94 packages, a new HTTP client and mailer). Its checks passed, but some paths only a real event shows: Deploy.md, *The pull with the package update*, *not seen yet*.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 A real card payment since the update is recorded correctly
- [ ] #2 A mail sent since the update arrived
- [ ] #3 Run My Accounts' 09:00 run since the update finished without an error
- [ ] #4 An eLIS delivery since the update went through
<!-- AC:END -->
