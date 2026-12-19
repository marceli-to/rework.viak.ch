---
id: TASK-37
title: 'Software Ops: Firma des Kunden zeigen, auch ohne eigene Rechnungsadresse'
status: Done
assignee:
  - '@christoph'
created_date: '2026-12-19T12:17:18Z'
updated_date: '2026-12-19T12:30:24Z'
labels:
  - swops
dependencies: []
documentation:
  - app/Swops/README.md
priority: low
type: task
ordinal: 37000
---

## Description

<!-- SECTION:DESCRIPTION:BEGIN -->
Bei Bestellung 013173 steht in der Liste von Software Ops nur «Armand Fuerst» mit seinem Ort. Der Kunde ist aber die Firma Fürst Laffranchi, Armand Fuerst ist nur der Besteller (Ansprechpartner). Die Firma steht im Moment nirgends. Grund im Code: OrderView::customerName() nimmt nur die Firma der Rechnungsadresse (orders.invoice_address.company). Wer beim Checkout keine eigene Rechnungsadresse wählt, bestellt mit seiner Profiladresse, dann ist invoice_address leer (CheckoutSession::invoiceAddress() gibt null), und es bleibt der Personenname (user->name). Die Firma im Profil (users.company) wird nie gelesen. Ob sie bei 013173 dort steht, ist nicht nachgesehen. Christoph wünscht sich (2026-12-19) in der Spalte Kunde oben den Namen und darunter die Firma statt des Orts. Dieselbe Herkunft haben der Kopf der Bestellseite (order.blade.php, «Kunde, Ort»), die Suche (Platzhalter «Nummer, Kunde, Ort, Produkt») und die Sortierung Kunde A–Z.
<!-- SECTION:DESCRIPTION:END -->

## Acceptance Criteria
<!-- AC:BEGIN -->
- [x] #1 Die Firma kommt aus der Rechnungsadresse, ohne eigene Rechnungsadresse aus dem Profil des Bestellers (users.company); 013173 zeigt Fürst Laffranchi, sofern die Firma dort steht
- [x] #2 In der Liste steht in der Spalte Kunde oben der Name des Bestellers und darunter die Firma, statt des Orts; ohne Firma nur der Name
- [x] #3 Kopf der Bestellseite, Suche und Sortierung Kunde A–Z kennen die Firma ebenso
<!-- AC:END -->

## Implementation Plan

<!-- SECTION:PLAN:BEGIN -->
1. OrderView: company() aus Rechnungsadresse, sonst users.company; buyerName() = Name des Kontos; customerName() = Firma, sonst Name (Sortierung, Platzhalter, eLIS-Dialog, Fakten «Kunde»)
2. Liste: oben buyerName(), darunter company() statt Ort
3. Bestellseite: Kopf «Name, Firma, Ort»
4. Suche findet auch Firma und Name; Platzhalter angepasst
5. Tests in OrderViewTest und ListTest
<!-- SECTION:PLAN:END -->

## Implementation Notes

<!-- SECTION:NOTES:BEGIN -->
2026-12-19 umgesetzt (noch nicht committet, nicht deployt): OrderView::company() nimmt die Firma der Rechnungsadresse, sonst users.company; buyerName() den Namen des Kontos; customerName() = Firma, sonst Name (Sortierung Kunde A–Z, Fakten «Kunde», eLIS-Dialog, Platzhalter in Vorlagen). Liste: oben Name, darunter Firma statt Ort. Kopf der Bestellseite: «Name, Firma, Ort». Suche findet Name, Firma und weiterhin den Ort; Platzhalter «Nummer, Name, Firma, Ort, Produkt». Tests: OrderViewTest (Firma aus dem Konto) und ListTest (Anzeige, Suche, Bestellseite); tests/Feature/Swops 404 bestanden, 1 übersprungen; Pint sauber. AC #1 ist erst nach dem Deploy an 013173 zu prüfen.

2026-12-19 deployt (59e2a8c0): Pull, composer, migrate (nichts), search:rebuild, optimize:clear; Startseite 200, kein neuer Fehler im Log. Offen: AC #1 an 013173 in Software Ops ansehen.

2026-12-19: Christoph hat 013173 auf Production angesehen: sieht gut aus.
<!-- SECTION:NOTES:END -->

## Final Summary

<!-- SECTION:FINAL_SUMMARY:BEGIN -->
Software Ops zeigt die Firma des Kunden jetzt auch bei Bestellungen ohne eigene Rechnungsadresse: OrderView::company() nimmt die Firma der Rechnungsadresse, sonst die aus dem Profil des Bestellers (users.company). Die Liste zeigt oben den Namen des Bestellers und darunter die Firma statt des Orts; der Kopf der Bestellseite «Name, Firma, Ort»; die Suche findet Name, Firma und Ort; Kunde A–Z ordnet nach Firma, sonst Name. Auch Mail-Platzhalter und eLIS-Dialog nennen nun die Firma aus dem Profil. Tests in OrderViewTest und ListTest, tests/Feature/Swops grün; deployt 2026-12-19 (59e2a8c0), an 013173 von Christoph bestätigt.
<!-- SECTION:FINAL_SUMMARY:END -->
