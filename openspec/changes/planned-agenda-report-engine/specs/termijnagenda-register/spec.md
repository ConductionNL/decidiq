## MODIFIED Requirements

### Requirement: REQ-LTAT-004 The filtered list downloads as a formatted report

The long-term agenda page SHALL offer "Download report". The report SHALL be the report
template `planned-agenda`, shipped in decidiq's register configuration and rendered by
OpenRegister's report engine. It SHALL hold exactly the rows the active filters select that the
user may read, in one table with a Topic column, ordered by period. Its formats, exports and
schedules SHALL be the engine's. decidiq SHALL carry no report code of its own for it.

#### Scenario: The template gives the same figures

- GIVEN a fixture of planned agenda items and the rows the former PlannedAgendaReportService
  produced for it
- WHEN the template `planned-agenda` renders through the engine for the same filters
- THEN every row and count equals the former output, or this change names each deliberate
  difference (see "Deliberate differences" below)

#### Scenario: The griffier takes the list into a committee

- GIVEN the filters "Portfolio holder: De Boer" and "Status: planned"
- WHEN the griffier presses "Download report" on the long-term agenda
- THEN the engine renders the template as a PDF that lists De Boer's planned items in one table,
  ordered by planned period, with the topic of each item in its own column

#### Scenario: The report never shows a row the list would hide

- GIVEN an item the user may not read
- WHEN the user downloads a report with no filters
- THEN that item is not in the report, because the engine counts only what the reader may read

#### Scenario: The app's own report code is gone

- GIVEN decidiq main after this change
- WHEN the tree is searched for PlannedAgendaReportService, PlannedAgendaReportRenderer,
  PlannedAgendaReportController and PlannedAgendaReportException
- THEN none of them exists, the route `POST /api/planned-agenda/report` is removed or answers from
  the engine render, and gate-119's count for the app is not higher

## REMOVED Requirements

### Scenario: Without filinq the source is saved with a note

Removed from REQ-LTAT-004: the engine's writers decide the formats, and its html writer replaces
the HTML fallback.

## Deliberate differences from the former report

- One table with a Topic column replaces a heading per topic.
- The report no longer prints a line describing the active filters, and the list's search text
  is not a template parameter, so it no longer narrows the report.
- A template parameter holds one string. A filter with several values (for example two
  lifecycles) is refused by the engine with a message that names the parameter, where the old
  report accepted a list.
- `src/utils/plannedAgendaReport.js` stays as a small caller of the engine (the request body and
  the refusal message), not as report logic.
- A filter that selects nothing no longer ends in "No items match these filters"; the engine
  renders a table with no rows.

## Read in the engine's source (OpenRegister main, 2 Jan 2027)

Measured once on a running engine (2 Jan 2027, OpenRegister dev 20270102, four fixture items: two topics, one track, one more topic).

- An optional parameter left out drops its filter (`ReportParameters::resolve()` binds only the
  parameters that have a value, and `isUnsetMarker()` removes the filters that name the others), so
  an unfiltered list downloads every readable item.
- A parameter value must be a string or a whole number (`ReportParameters::isText()`), which is why
  a filter with several values is refused.
- The list's "Topics only" view filters `parentItem` with the string `IS NULL`. The list's own
  filter code (`ColumnFiltersTrait`) reads that string as a null check, and the report's rows
  section hands its filters unchanged to the same object search: `ReportRowReader::results()`
  calls `ReportRowFields::searchParams()`, which passes a string value through, and the search
  reads `IS NULL` in `MagicMapper/NullFilter`. So the template's `parentItem` parameter takes
  `IS NULL` as the list does. This is read from the source; the parity test on a running engine
  still has to show it on a fixture.
- The rows section orders and cuts its list itself: `ReportRowList` reads the section's `sort` and
  `limit`, so the template's `plannedPeriod` order and limit of 500 apply after the rows are read in
  uuid order.

## Measured on a running engine (2 Jan 2027)

Fixture: a topic, one track under it, and two more topics, all `planned`, rendered with `format: json`.

- The request must name a period. `POST /api/reports/generate` answers 400 ("`dateRange`, `from` and `to`, or `year` is required") without one, also for this template, which filters on no date. The Download report request now sends `year` (the current year), and the report title carries it ("Long-term agenda 2027").
- No parameters lists every item, ordered by planned period: the same rows as the list without filters.
- `governanceBody`, `plannedPeriod` and `parentItem` (a topic's id) narrow the rows as the list does. `parentItem: "IS NOT NULL"` lists only the track.
- A filter with several values is refused (`Parameter owner MUST be of type string`), as named above.
- `parentItem: "IS NULL"` (the list's "Topics only" view) lists the same topics as the list, alone and with other filters. The first renders on a freshly started stack returned no rows at all, also without filters; the same calls later returned the rows. A report asked for right after the app is enabled can therefore be empty; this was not traced further.
- The `owner` filter matched nothing on both the list and the report for the fixture's values, so it shows no difference; it was not investigated further.
