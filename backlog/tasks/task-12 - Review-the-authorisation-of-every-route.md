---
id: TASK-12
title: Review the authorisation of every route
status: Done
assignee:
  - '-a'
created_date: '2026-12-19T09:26:33Z'
updated_date: '2026-12-19T10:42:49Z'
labels:
  - security
dependencies: []
documentation:
  - .rework/21-security.md
priority: medium
type: task
ordinal: 12000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
The spot check of 2026-12-18 looked at limits and one message path, not at who may call what. A pass over every web, API and MCP route for its gate, policy or middleware is still owed (Open-Questions #92).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Every route of `php artisan route:list` is listed with what guards it
- [x] #2 Every route that lets a user reach another user's data has a test that refuses it
- [x] #3 The findings and their fixes are in 21-security.md
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
2026-12-19: started in worktree D:\Documents\viak.ch-route-review, branch security-route-review (parallel to the deploy/host session). 330 routes: 139 api/admin, 44 telescope, ~70 public, ~35 customer area, MCP/OAuth.

Finding 1 (legacy invoice link guessable for experts via their public uuid): kept as it is, Christoph 2026-12-19.

Verified: full suite 1811/1814 passed before the last change (the 2 failures were the new inventory test's own pattern, fixed); after it Security 66/66, Documents+Site+Media+Angebote 564/564. The main checkout's vendor/ is behind composer.lock (laravel/mcp 1.1.1 vs 1.4.0): SecurityHeadersTest's framing test fails there only; the worktree ran composer install.

Merged into master as 05ae1568 (conflict in 21-security.md with the backups section resolved by keeping both); Security tests 66/66 on the merged master.
<!-- SECTION:NOTES:END -->

## Final Summary

<!-- SECTION:FINAL_SUMMARY:BEGIN -->
Every route reviewed for what guards it (21-security.md, *Who may call what*). Nothing lets one customer reach another's data or an expert a course they do not teach. Two tests keep it so: tests/Feature/Security/RouteInventoryTest.php (one row per group of routes with its required middleware; an unclassified route fails the suite) and CrossUserAccessTest.php (24 cross-user refusals). Findings: (1) the legacy invoice link /storage/files/{user uuid}/{filename} is guessable for experts, whose uuid is in their public page's address: kept as it is (Christoph, 2026-12-19); (2) the local disk's inert storage/{path} route switched off ('serve' => false); (3) the fake Stripe page exists on staging but answers nothing there. On branch security-route-review, not merged yet.
<!-- SECTION:FINAL_SUMMARY:END -->
