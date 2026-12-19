---
id: TASK-16
title: Deploy the Datenschutzerklärung's round of changes for the tracking
status: Done
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:38Z'
updated_date: '2026-12-19T11:53:47Z'
labels:
  - tracking
  - privacy
  - deploy
dependencies: []
documentation:
  - .rework/19-conversion-tracking.md
  - .rework/Deploy.md
priority: high
type: task
ordinal: 16000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
The policy's changes decided on 2026-12-19 (enhanced conversions in 11.11, where a visit came from in 8.4, LinkedIn Ads struck, 8.1, one *Meta-Werbung* entry, 11.6 and the banner's *Notwendig* and *Marketing*) are built and not deployed. Enhanced conversions may only be switched on once this text is online.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 The policy and banner texts as built are live on production
- [x] #2 The Datenschutzerklärung on the live site shows 8.4 and 11.11 as decided
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
2026-12-19: live on production at 84b85453 (19-conversion-tracking.md, status table). Re-read on visualisierungs-akademie.ch/de/kontakt the same day: the served page has 8.4 Herkunft von Besuchen and 11.11 Werbung with the sentence on erweiterte Conversions.
<!-- SECTION:NOTES:END -->

## Final Summary

<!-- SECTION:FINAL_SUMMARY:BEGIN -->
The policy's round of changes for the tracking (8.1, the new 8.4 on where a visit came from, 11.6, 11.11 with enhanced conversions, one Meta-Werbung entry, LinkedIn Ads struck) and the banner's Notwendig and Marketing are live on production since 84b85453 (2026-12-19). Checked in the served /de/kontakt. This cleared the way for TASK-17, whose Tag Manager side went out as container version 16 the same day.
<!-- SECTION:FINAL_SUMMARY:END -->
