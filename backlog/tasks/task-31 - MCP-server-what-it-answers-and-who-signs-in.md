---
id: TASK-31
title: 'MCP server: what it answers, and who signs in'
status: To Do
assignee:
  - '@guenes'
created_date: '2026-12-19T09:26:56Z'
labels:
  - mcp
  - client
dependencies: []
documentation:
  - .rework/17-mcp.md
  - .rework/Open-Questions.md
priority: medium
type: task
ordinal: 31000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
The plumbing, OAuth for claude.ai and four read-only tools are built. Which questions it should answer, and whether anything may be changed through it, is to be defined with VIAK; on 2026-12-03 VIAK said the answer comes from Günes (Open-Questions #64). Who may sign in is built as admins only; VIAK to confirm the circle (#65).
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 VIAK has given everyday examples from the office, and the list of tools is agreed
- [ ] #2 VIAK has confirmed who may sign in
- [ ] #3 17-mcp.md has the agreed tools; their build is its own task
<!-- AC:END -->
