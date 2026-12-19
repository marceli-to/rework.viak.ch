---
id: TASK-1
title: Deploy the hardening (stage 2) to production
status: Done
assignee:
  - '@christoph'
created_date: '2026-12-19T09:26:21Z'
updated_date: '2026-12-19T11:08:58Z'
labels:
  - security
  - deploy
dependencies: []
documentation:
  - .rework/21-security.md
  - .rework/Deploy.md
priority: high
type: task
ordinal: 1000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Stage 2 of the hardening (output filter of RichText, security headers with a CSP as Report-Only, limits on the basket and on registration, one password rule, security.txt) was merged on 2026-12-19 as `ccf7be87` and runs on no server yet. Deploy.md, *The pull with the hardening*, has the checks; it needs no migration, no new package and no rebuilt script.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Production runs a master that contains `ccf7be87`
- [x] #2 Every check under *The pull with the hardening* in Deploy.md passes: each header exactly once, nosniff on a built asset, security.txt with a Contact and an Expires in the future, the CSP log filling
- [x] #3 The contact address in security.txt is confirmed
- [x] #4 The browser walk (homepage, Kontakt with map and Turnstile, a course video, the basket, the dashboard) shows nothing blocked and nothing changed
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
2026-12-19: deployed to production with the nightly backup (c5f1c929, then 84b85453 with the route review). Checked by curl after it: all 145 sitemap URLs 200; HSTS, X-Frame-Options, Referrer-Policy, Permissions-Policy and the Report-Only CSP once each, no enforcing CSP; a built asset carries nosniff once; security.txt 200 with Contact hallo@visualisierungs-akademie.ch and Expires 2027-03-31; csp-2026-12-19.log has its first line. Not met: on pages from PHP X-Content-Type-Options comes twice (Laravel's and public/.htaccess's Header set, which does not replace it behind Plesk's FPM proxy). Same value, so harmless as the .htaccess comment says, but criterion 2 asks for once. Open: the contact address (3), the browser walk (4).

2026-12-19: contact address confirmed by Christoph: VIAK's address is hallo@viak.ch, and hallo@visualisierungs-akademie.ch, the one security.txt names, works too, so it stays (the site names it everywhere).

2026-12-19, later: Christoph, asked again: the address is hallo@viak.ch. security.txt now names it (site.security_contact), the Kontakt page and the structured data keep hallo@visualisierungs-akademie.ch. The double nosniff fixed in public/.htaccess (Header unset, then Header always set).

2026-12-19, e8438923 on production: every header on /de, /de/kontakt, /up and /login exactly once (nosniff too, the .htaccess fix works), a built asset carries nosniff once, security.txt names mailto:hallo@viak.ch with Expires 2027-03-31, csp-2026-12-19.log has 6 lines. Left: the browser walk (4).

2026-12-19: Christoph walked the site in the browser (homepage, Kontakt with map and Turnstile, a course video on blender-einfuhrungskurs, the basket, the dashboard): everything worked.
<!-- SECTION:NOTES:END -->

## Final Summary

<!-- SECTION:FINAL_SUMMARY:BEGIN -->
Stage 2 of the hardening runs on production since 2026-12-19 (c5f1c929, with the nightly backup; e8438923 with two corrections). Corrections after the first deploy: security.txt names hallo@viak.ch (site.security_contact, Christoph), the Kontakt page keeps hallo@visualisierungs-akademie.ch; public/.htaccess sends nosniff once on pages from PHP (Header unset plus Header always set; a plain set left Laravel's copy beside Apache's behind Plesk's PHP-FPM). Verified by curl: every security header once on /de, /de/kontakt, /up, /login, nosniff once on a built asset, CSP only as Report-Only, security.txt with Contact and Expires 2027-03-31, all 145 sitemap URLs 200, the CSP log filling. Browser walk by Christoph without findings. Follow-up: TASK-11 reads the CSP reports and enforces the policy after two weeks.
<!-- SECTION:FINAL_SUMMARY:END -->
