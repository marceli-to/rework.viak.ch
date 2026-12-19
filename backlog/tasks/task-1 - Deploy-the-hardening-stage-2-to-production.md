---
id: TASK-1
title: Deploy the hardening (stage 2) to production
status: To Do
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:21Z'
labels:
  - security
  - deploy
dependencies: []
documentation:
  - .rework/21-security.md
  - .rework/Deploy.md
priority: high
type: task
ordinal: 1000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Stage 2 of the hardening (output filter of RichText, security headers with a CSP as Report-Only, limits on the basket and on registration, one password rule, security.txt) was merged on 2026-12-19 as `ccf7be87` and runs on no server yet. Deploy.md, *The pull with the hardening*, has the checks; it needs no migration, no new package and no rebuilt script.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Production runs a master that contains `ccf7be87`
- [ ] #2 Every check under *The pull with the hardening* in Deploy.md passes: each header exactly once, nosniff on a built asset, security.txt with a Contact and an Expires in the future, the CSP log filling
- [ ] #3 The contact address in security.txt is confirmed
- [ ] #4 The browser walk (homepage, Kontakt with map and Turnstile, a course video, the basket, the dashboard) shows nothing blocked and nothing changed
<!-- AC:END -->
