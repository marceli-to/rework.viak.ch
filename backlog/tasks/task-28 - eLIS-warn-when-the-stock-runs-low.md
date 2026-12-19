---
id: TASK-28
title: 'eLIS: warn when the stock runs low'
status: To Do
assignee:
  - '@guenes'
created_date: '2026-12-19T09:26:52Z'
updated_date: '2026-12-19T13:24:42Z'
labels:
  - elis
dependencies: []
documentation:
  - .rework/20-elis.md
priority: medium
type: feature
ordinal: 28000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Stock cannot be bought through the eLIS API; a pack is ordered from McNeel by a person. Software Ops should warn before a delivery fails for lack of stock. The threshold per product, who is told and how a pack is ordered today are VIAK's to say (20-elis.md question 5).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 VIAK has given the threshold per product and who is told
- [ ] #2 A stock below its threshold produces one warning to that person, not one per order
- [ ] #3 Tests run against the fake warehouse
<!-- AC:END -->
