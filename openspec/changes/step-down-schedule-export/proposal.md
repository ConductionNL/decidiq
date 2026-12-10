---
kind: code
---

# Proposal: step-down-schedule-export

## Summary

The step-down schedule (rooster van aftreden) is computed on read and never stored (REQ-TOS-002). The two fields of the retired `RoosterVanAftreden` that were not derived, `publicationDate` and `depublicationDate`, were to move onto an export artifact (`configurable-types-domain-model` design D3, task 3.4). No such artifact exists, so 3.4 has nowhere to go. This change adds it: the griffier exports a body's schedule as a PDF that states when it is published and until when, and the export is what carries those two dates.

Ruben, 10 Dec 2026 (decision 7): build it now.

## Motivation

A municipality publishes its rooster van aftreden (Gemeentewet, art. 3 Regeling rooster van aftreden for advisory bodies; most bodies' own reglement). A published schedule has a publication date and, often, a date it is withdrawn. Those are facts about the publication, not about any membership, so they belong on the exported document and not on a stored schedule.

## Affected Projects

- [x] Project: `decidiq`. One export endpoint, a PDF rendered through filinq's PDF service (`FilinqPdf`), as the other generated decidiq documents are, the Export action on the schedule widget, l10n.

## Scope

### In scope

- `GET /api/governance-bodies/{bodyId}/step-down-schedule/export` with `window`, `publicationDate` and optional `depublicationDate`; returns a PDF of exactly the lines the widget shows for that window.
- The PDF header names the body, the window, the publication date and, when given, the depublication date. A depublication date before the publication date is refused (400).
- Nothing is stored: no schedule object, no export object (REQ-TOS-002 stays true).
- Export action in `StepDownScheduleWidget` with a small dialog for the two dates (publication date defaults to today).
- Ticks `configurable-types-domain-model` 3.4.

### Out of scope

- Publishing the PDF to a website or Woo index (opencatalogi does that from the file).
- Any change to how the schedule lines are computed.
