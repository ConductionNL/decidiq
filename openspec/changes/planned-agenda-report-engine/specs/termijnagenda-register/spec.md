## MODIFIED Requirements

### Requirement: REQ-LTAT-004 The filtered list downloads as a formatted report

The long-term agenda page SHALL offer "Download report". The report SHALL be the report
template `planned-agenda`, shipped in decidiq's register configuration and rendered by
OpenRegister's report engine. It SHALL hold exactly the rows the active filters select that the
user may read, tracks grouped under their topic and ordered by period, headed with the filters in
plain words and the date. Its formats, exports and schedules SHALL be the engine's. A filter that
selects nothing SHALL be refused with "No items match these filters". decidiq SHALL carry no
report code of its own for it.

#### Scenario: The template gives the same figures

- GIVEN a fixture of planned agenda items and the rows, groups and filter heading the former
  PlannedAgendaReportService produced for it
- WHEN the template `planned-agenda` renders through the engine for the same filters
- THEN every row, group and count equals the former output, or this change names each
  deliberate difference

#### Scenario: The griffier takes the list into a committee

- GIVEN the filters "Portfolio holder: De Boer" and "Status: planned"
- WHEN the griffier presses "Download report" on the long-term agenda
- THEN the engine renders the template as a PDF that lists De Boer's planned items grouped by
  topic, headed "Portfolio holder: De Boer, status: planned" and today's date

#### Scenario: The report never shows a row the list would hide

- GIVEN an item the user may not read
- WHEN the user downloads a report with no filters
- THEN that item is not in the report, because the engine counts only what the reader may read

#### Scenario: The app's own report code is gone

- GIVEN decidiq main after this change
- WHEN the tree is searched for PlannedAgendaReportService, PlannedAgendaReportRenderer,
  PlannedAgendaReportController, PlannedAgendaReportException and src/utils/plannedAgendaReport.js
- THEN none of them exists, the route `POST /api/planned-agenda/report` is removed or answers from
  the engine render, and gate-119's count for the app is not higher

## REMOVED Requirements

### Scenario: Without filinq the source is saved with a note

Removed from REQ-LTAT-004: the engine's writers decide the formats, and its html writer replaces
the HTML fallback.
