---
id: TASK-11
title: Enforce the CSP after two weeks of reports
status: To Do
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:32Z'
labels:
  - security
dependencies:
  - TASK-1
documentation:
  - .rework/21-security.md
priority: medium
type: task
ordinal: 11000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Stage 2 sends the Content-Security-Policy as Report-Only and logs the reports to storage/logs/csp-<date>.log. The policy in config/security.php is a first guess; the reports show what it still gets wrong (Tag Manager, Meta, Maps, Turnstile, videos). *To decide*, 7.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Two weeks of reports from production are read and the policy corrected
- [ ] #2 The CSP is sent as enforcing, and the browser walk of Deploy.md shows nothing blocked
- [ ] #3 21-security.md records the day and the final policy's exceptions
<!-- AC:END -->
