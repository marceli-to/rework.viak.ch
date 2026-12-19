---
id: TASK-12
title: Review the authorisation of every route
status: To Do
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:33Z'
labels:
  - security
dependencies: []
documentation:
  - .rework/21-security.md
priority: medium
type: task
ordinal: 12000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
The spot check of 2026-12-18 looked at limits and one message path, not at who may call what. A pass over every web, API and MCP route for its gate, policy or middleware is still owed (Open-Questions #92).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Every route of `php artisan route:list` is listed with what guards it
- [ ] #2 Every route that lets a user reach another user's data has a test that refuses it
- [ ] #3 The findings and their fixes are in 21-security.md
<!-- AC:END -->
