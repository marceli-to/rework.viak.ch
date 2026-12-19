---
id: TASK-15
title: 'DNS: DMARC to quarantine, a stricter SPF, a CAA record'
status: To Do
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:37Z'
updated_date: '2026-12-19T12:25:24Z'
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
DMARC is `p=none` on both domains, SPF ends in `~all`, and there is no CAA record (spot check 2026-12-18, finding 8). *To decide*, 8. Read again 2026-12-19: the site sends through Mailgun as no-reply@visualisierungs-akademie.ch, but that domain's SPF does not name Mailgun and no DKIM key answers under the usual selectors. The mails arrive (Christoph), which p=none allows either way; under quarantine they would not, unless they pass DMARC. The zones are in Plesk, Hosting & DNS, DNS. Low priority.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 DMARC reports have been read for both domains before the policy changes
- [ ] #2 DMARC is `quarantine` on both domains and the site's mails (orders, invoices, Kontakt) still arrive
- [ ] #3 A CAA record names the certificate authority in use
- [ ] #4 A mail from the site shows DMARC: PASS in Gmail (Original anzeigen) before the policy changes; if not, the domain is set up in Mailgun first
- [ ] #5 The second MX (mail.visualisierungs-akademie.ch) and the include of _spf.sui-inter.net are removed
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
2026-12-19: taken over by Christoph. Findings and order in 21-security.md, To decide 8.
<!-- SECTION:NOTES:END -->
