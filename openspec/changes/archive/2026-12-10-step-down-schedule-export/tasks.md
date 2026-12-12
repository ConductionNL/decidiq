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
- [x] 4.2 Live: export a Zuiddrecht body's schedule on NC34 + OR main and check the header dates and the line order against the widget. (10 Dec, NC34.0.6 sqlite, OR main, filinq + decidiq development, Zuiddrecht set; Gemeenteraad Zuiddrecht with three terms ending in 2027 and one in 2029: the widget (Actions > Step-down schedule, Next 12 months) and the PDF both list Bram Hoekstra/Griffier 2027-03-31, Gerard Lammers 2027-03-31, Ingrid Tuinman 2027-06-30; the PDF header shows publication 2027-01-15 and depublication 2027-12-31; 2027-01-01 before 2027-01-15 refused in the dialog and with 400 by the API; an unreadable body 404.)
