---
id: TASK-25
title: Search Console after the switch
status: To Do
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:49Z'
labels:
  - seo
dependencies: []
documentation:
  - .rework/Deploy.md
  - .rework/18-seo.md
priority: medium
type: task
ordinal: 25000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Deploy.md, *Search Console, around the switch*. The baseline of visualisierungs-akademie.ch was exported on 2026-12-17; the one of 3d-software.ch was still to do then. Search Console keeps 16 months, so the export can still be pulled, but not forever. Check which of the steps below were already done before starting.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 The *Leistung* export of 3d-software.ch (3 months before the switch) is in .rework/history/ beside the other
- [ ] #2 The sitemap of visualisierungs-akademie.ch is submitted
- [ ] #3 The address change from 3d-software.ch to visualisierungs-akademie.ch is filed, after `port:check-shop-urls` passes
- [ ] #4 The 404 reports of both properties are read in the weeks after, and what they find is in 18-seo.md
<!-- AC:END -->
