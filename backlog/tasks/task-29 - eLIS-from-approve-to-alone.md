---
id: TASK-29
title: 'eLIS: from approve to alone'
status: To Do
assignee:
  - '@guenes'
created_date: '2026-12-19T09:26:53Z'
updated_date: '2026-12-19T13:24:23Z'
labels:
  - elis
dependencies:
  - TASK-27
  - TASK-28
documentation:
  - .rework/20-elis.md
  - app/Swops/README.md
priority: medium
type: task
ordinal: 29000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Live since 2026-12-18 in mode `approve`: every delivery by the button. Decided (Günes, 2026-12-17): automatic on payment up to 10 licences once the approvals have a good record, the button for more, Lab, EDU and unpaid. Whether an EDU line is ever delivered without a person looking is VIAK's call (question 7).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 The approvals so far are reviewed and the record is written in 20-elis.md
- [ ] #2 VIAK has answered question 7 (EDU)
- [ ] #3 A person has switched the mode to `alone`, and the first automatic delivery is checked
<!-- AC:END -->
