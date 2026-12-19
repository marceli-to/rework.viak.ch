---
id: TASK-17
title: Enhanced conversions on Kauf
status: To Do
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:39Z'
labels:
  - tracking
dependencies:
  - TASK-16
documentation:
  - .rework/19-conversion-tracking.md
priority: medium
type: task
ordinal: 17000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
The Tag Manager side is prepared in workspace 17 (variables 68 and 69, tag 37), not published, waiting for the policy's 11.11 to be online. The Ads side has to be done by hand: Windsor has no action for the customer data terms or the switch.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 The customer data terms are accepted in Ads and enhanced conversions are on for `Kauf`, method Google Tag Manager
- [ ] #2 Workspace 17 is published as a new container version, and the version number is in 19-conversion-tracking.md
- [ ] #3 A real purchase shows `Kauf` with user-provided data in Tag Assistant or the Ads diagnostics
<!-- AC:END -->
