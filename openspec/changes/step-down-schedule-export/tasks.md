# Tasks: step-down-schedule-export

## 1. Schedule computation on the server

- [x] 1.1 `StepDownSchedule` (PHP) computes the lines for a body and window exactly as `src/utils/stepDownSchedule.js` does; shared parity fixture `tests/fixtures/step-down-schedule.json` read by a PHPUnit test and a Vitest spec.

## 2. Export

- [x] 2.1 `GET /api/governance-bodies/{bodyId}/step-down-schedule/export?window=&publicationDate=&depublicationDate=` returns the PDF; 400 on a missing or unreadable `publicationDate` or a `depublicationDate` before it; 503 when PDF rendering is unavailable; body read check in the method.
- [x] 2.2 The PDF header names the body, the window, the publication date and the depublication date when given; the body lists the lines in schedule order.
- [x] 2.3 Nothing is stored: a test asserts no object is created by an export.

## 3. UI

- [x] 3.1 Export action on `StepDownScheduleWidget` opening a dialog (own file under `src/dialogs/`) with the two dates; publication date defaults to today; l10n en + nl (and every other required locale, parity).

## 4. Follow-through

- [x] 4.1 Tick `configurable-types-domain-model` 3.4 citing this change.
- [ ] 4.2 Live: export a Zuiddrecht body's schedule on NC34 + OR main and check the header dates and the line order against the widget.
