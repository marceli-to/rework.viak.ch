---
id: TASK-13
title: Keep the packages current from here on
status: To Do
assignee:
  - '@christoph'
  - '@marcel'
created_date: '2026-12-19T09:26:35Z'
labels:
  - security
  - ops
dependencies: []
documentation:
  - .rework/21-security.md
  - .rework/Open-Questions.md
priority: medium
type: task
ordinal: 13000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Nothing checks the packages today: the lock file of 2026-11-26 was 130 advisories behind three weeks later. Options noted in Open-Questions #93: Dependabot on the GitHub repository (Marcel's), a weekly workflow with `composer audit` and `npm audit` that fails loudly, a scheduled `composer audit --locked` on the server that mails the office, or a fixed monthly update with a full test run.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Christoph and Marcel have chosen the way, and who merges, tests and deploys an update
- [ ] #2 The chosen check runs and has reported at least once
- [ ] #3 Open-Questions #93 is struck with the answer, and Deploy.md has the routine
<!-- AC:END -->
