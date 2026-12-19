---
id: TASK-35
title: >-
  File the address change from 3d-software.ch to visualisierungs-akademie.ch in
  Search Console
status: To Do
assignee:
  - '@oliver'
created_date: '2026-12-19T11:18:47Z'
labels:
  - seo
dependencies: []
documentation:
  - .rework/18-seo.md
  - .rework/Deploy.md
priority: medium
ordinal: 35000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
The shop 3d-software.ch moved to visualisierungs-akademie.ch on 2026-12-14 and answers with 301s. The address change tells Google the whole domain moved, so it swaps the shop's URLs in its results for the new ones sooner and carries the rankings over as a move. 3d-software.ch brings about five times the organic traffic, and on 2026-12-16 Google still showed the shop's URLs for rhino, rhinoceros, zbrush and twinmotion. The precondition holds: `port:check-shop-urls` passed on production on 2026-12-19 (204 paths, one hop each). Steps: Search Console, property 3d-software.ch (domain) → Einstellungen → Adressänderung → new site visualisierungs-akademie.ch → Bestätigen und aktualisieren. Needs owner rights on both properties. Split out of TASK-25 #3.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 The address change is filed and Search Console shows it as confirmed
- [ ] #2 The date is noted in 18-seo.md, Search Console baseline
<!-- AC:END -->
