---
id: TASK-15
title: 'DNS: DMARC to quarantine, a stricter SPF, a CAA record'
status: To Do
assignee: []
created_date: '2026-12-19T09:26:37Z'
labels:
  - security
  - dns
dependencies: []
documentation:
  - .rework/21-security.md
priority: low
type: chore
ordinal: 15000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
DMARC is `p=none` on both domains, SPF ends in `~all`, and there is no CAA record (spot check 2026-12-18, finding 8). Whoever holds the DNS. *To decide*, 8.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 DMARC reports have been read for both domains before the policy changes
- [ ] #2 DMARC is `quarantine` on both domains and the site's mails (orders, invoices, Kontakt) still arrive
- [ ] #3 A CAA record names the certificate authority in use
<!-- AC:END -->
