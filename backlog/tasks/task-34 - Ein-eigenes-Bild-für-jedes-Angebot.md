---
id: TASK-34
title: Ein eigenes Bild für jedes Angebot
status: To Do
assignee:
  - '@oliver'
created_date: '2026-12-19T11:13:44Z'
updated_date: '2026-12-19T11:16:38Z'
labels:
  - content client
dependencies: []
documentation:
  - .rework/14-angebote.md
priority: medium
ordinal: 34000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Von 33 Angebotsseiten hat nur Rhinoceros ein eigenes Bild (Stand 2026-12-19). Bis dahin zeigten die anderen 32 oben eine leere graue Fläche, auf der Angebotsseite, auf «Was ist …?» und auf «Lizenzen». Seit 2026-12-19 springt das Bild des ersten Kurses ein, und ein Angebot ohne Kursbild zeigt gar keines. Ein Kursbild passt aber oft nicht zum Angebot, etwa ein Kursraum statt der Software. Das Bild wird im Dashboard beim Angebot hochgeladen, im Format 16:9, besser 1600 Pixel breit oder mehr, mit Alt-Text.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [ ] #1 Jedes Angebot unter Alle Angebote hat im Dashboard ein eigenes Bild im Format 16:9, mit Alt-Text
- [ ] #2 Die Angebotsseiten zeigen oben das eigene Bild statt eines Kursbilds oder keines
<!-- AC:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
2026-12-19, nach dem Deploy (25c0181f): 14 Angebote zeigen jetzt das Bild ihres ersten Kurses (z. B. SketchUp Pro, Blender, Photoshop), Rhinoceros sein eigenes. Gar kein Bild haben 18, weil auch kein Kurs eines hat, die zuerst: Cinema 4D, Corona Renderer, Drakon, Unreal Engine, Veras, FormZ, KeyShot, Anima, RealFlow, HDR Light Studio, myArchitectAI, Bongo, VisualARQ, Lands Design, Karamba3D, Rhino.Inside/RhinoIO, Maxon One.
<!-- SECTION:NOTES:END -->
