# The planned agenda report is a template on the report engine

Story: ConductionNL/decidiq#3264 (epic ConductionNL/.github#1208).

## Why

The long-term agenda ("termijnagenda") report is rendered by decidiq's own code:
`PlannedAgendaReportService` (filters the list, groups rows, saves the file),
`PlannedAgendaReportRenderer` (HTML), `PlannedAgendaReportController` (route
`POST /api/planned-agenda/report`), `PlannedAgendaReportException` and the frontend helper
`src/utils/plannedAgendaReport.js`. OpenRegister's report engine now computes, exports and
schedules reports in one place (conditional counts and row lists since
ConductionNL/openregister#17163), so the app should carry a template, not report code.

## What changes

- A report template `planned-agenda` in decidiq's register configuration, owned by decidiq,
  that produces the same rows, grouping and filter description as the current report
  (REQ-LTAT-004 in `openspec/specs/termijnagenda-register/spec.md`).
- A parity test that renders the template and the old service on one fixture and compares the
  figures; any deliberate difference is named in the spec delta.
- The list page's download reads the engine render (json, csv, xlsx, ods, html, pdf writers);
  exports and schedules are the engine's, and the reader's rights limit what is counted.
- The classes above, their route and their tests are removed.

## Impact

- Capability: `termijnagenda-register` (REQ-LTAT-004 is amended, not replaced: the report still
  never shows a row the list would hide).
- No data migration: the report stored files in the user's reports folder; the engine's
  exports replace that.
