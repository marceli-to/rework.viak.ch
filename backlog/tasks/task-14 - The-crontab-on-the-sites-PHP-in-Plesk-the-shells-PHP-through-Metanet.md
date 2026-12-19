---
id: TASK-14
title: The crontab on the site's PHP in Plesk; the shell's PHP through Metanet
status: To Do
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:36Z'
updated_date: '2026-12-19T12:25:24Z'
labels:
  - host
dependencies: []
documentation:
  - .rework/21-security.md
  - .rework/Deploy.md
priority: low
type: chore
ordinal: 14000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
The website runs PHP 8.4 in Plesk, but the shell and the crontab run PHP 8.3.21, so the scheduler runs on another PHP than the site. *To decide*, 5. The crontab part needs no Metanet (2026-12-19): in Plesk's Geplante Aufgaben the production line becomes a task of the type 'PHP-Skript ausführen' with PHP 8.4. Only the jailed shell's PHP (deploys, composer) waits on Metanet. Low priority: it runs as it is.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 The crontab line runs the same PHP version as the website
- [ ] #2 Deploy.md names the PHP binary the crontab uses
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
2026-12-19: taken over from Marcel by Christoph. The way in Plesk is in 21-security.md, To decide 5: type 'PHP-Skript ausführen', script httpdocs/production.viak.ch/artisan, argument schedule:run, PHP 8.4, every minute; try with 'Jetzt ausführen', check the next nightly backup. Staging's line goes with TASK-4.
<!-- SECTION:NOTES:END -->
