---
id: TASK-4
title: Deactivate the six old shop copies and staging in Plesk
status: To Do
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:24Z'
updated_date: '2026-12-19T14:57:47Z'
labels:
  - security
  - host
dependencies: []
documentation:
  - .rework/21-security.md
  - .rework/Deploy.md
priority: high
type: task
ordinal: 4000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Six old copies of the 3d-software.ch shop are still served from production's system user; one of them (update.3d-software.ch) served a public database dump until 2026-12-19 and answers 500 with what reads like a debug page. Staging is in maintenance mode since 2026-12-18 but its subdomain and crontab line are still on. Removing a domain in Plesk deletes its databases, so they are deactivated, never removed. *The order to act in*, item 4; *To decide*, 1 and 9.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 The six old shop subdomains are deactivated, not removed, and answer nothing
- [ ] #2 Staging's crontab line is off first, then its subdomain is deactivated
- [ ] #3 The claude.ai connector that was signed in to staging's /mcp points at production
- [ ] #4 Staging's SMTP account is decided: its own, or none (Marcel)
- [ ] #5 Deploy.md, *Staging*, says what is off and how to bring it back
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
2026-12-19: the steps, in order, are in Deploy.md, Production, *Tidying the old domains* (step 4 here; the never-touch list in step 1). Before deactivating: Open-Questions 94, through which address Oliver works in the old shop's backend; if it hangs on one of these copies, step 3 gives it a way of its own first.

2026-12-19 afternoon: with db01 reachable again, live.3d-software.ch answers 403 with Apache's test page (as before the changes) and update.3d-software.ch/public/ answers 500 with a public PHP notice naming a server path (config/jwt/public.pem permissions). Both are to be deactivated here anyway; the notice is one more reason not to wait long.

2026-12-19: Oliver asked about Open-Questions 94 (Christoph). Planned in the Station for 2026-12-29, before PHP 8.2's security support ends on 2026-12-31.
<!-- SECTION:NOTES:END -->
