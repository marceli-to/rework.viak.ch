---
id: TASK-25
title: Search Console after the switch
status: To Do
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:49Z'
updated_date: '2026-12-19T11:06:42Z'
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
- [x] #1 3d-software.ch has no Search Console data before 2026-12-16 (Windsor, 2026-12-19), so Semrush's Position Tracking is its before; recorded in 18-seo.md and Deploy.md
- [x] #2 The sitemap of visualisierungs-akademie.ch is submitted
- [ ] #3 The address change from 3d-software.ch to visualisierungs-akademie.ch is filed, after `port:check-shop-urls` passes
- [ ] #4 The 404 reports of both properties are read in the weeks after, and what they find is in 18-seo.md
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
2026-12-19: 3d-software.ch pulled through Windsor (sc-domain:3d-software.ch). 2026-09-16 to 2026-12-15 is empty (per day, page, query); the property has data only from 2026-12-16 on. No CSVs to file; Semrush stays the before for 3d-software.ch. Recorded in 18-seo.md (Search Console baseline) and Deploy.md. AC #1 cannot be met as written.

2026-12-19: Semrush Rankings Overview of the 3D Software project for 2026-12-13 exported by Christoph, checked (54 keywords, 17 ranked, matches 18-seo.md) and filed as .rework/history/semrush-2026-12-13/3d-software.ch.csv.

2026-12-19: sitemap of visualisierungs-akademie.ch submitted by Oliver (per Christoph). port:check-shop-urls on production against https://visualisierungs-akademie.ch: 204 paths, 55 pages, 0 on a fallback, every old URL lands on a page in one hop; 3d-software.ch/ and /public/Produkte/Rhinoceros/ answer 301 to the new domain. The address change (#3) can be filed. 404 reports: a reminder every second Monday from 2026-12-28 to 2027-01-31 in NNI Todo.
<!-- SECTION:NOTES:END -->
