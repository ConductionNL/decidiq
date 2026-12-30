## MODIFIED Requirements

### Requirement: REQ-MSR-003 — Edit the series template

The system SHALL allow the chair or secretary of the template meeting to change the series pattern through `PUT /api/meetings/{id}/series`, with `{id}` the template meeting (the one carrying `seriesPattern`). The change SHALL replace the instances that have not started (lifecycle "draft" or "scheduled") with instances on the new pattern, and SHALL preserve every instance in any other state ("opened", "paused", "adjourned", "closed", "cancelled") and the template itself. A new date on the day of a preserved instance SHALL NOT get a second meeting. An invalid pattern SHALL change nothing.

#### Scenario: REQ-MSR-003-S1 — Change series frequency
@e2e exclude a series-maintenance contract, not a page; proven by tests/Unit/Service/MeetingSeriesMaintenanceTest.php (testChangingTheFrequencyKeepsClosedInstancesAndReplacesTheRest: the closed instances stay, the seven scheduled ones are removed and 18 bi-weekly instances are created) (phpunit)
- **GIVEN** a monthly series has 9 instances, 2 already "closed"
- **WHEN** the user changes the template from monthly to bi-weekly
- **THEN** the 2 closed instances are preserved
- **AND** remaining draft/scheduled instances are replaced with bi-weekly instances

#### Scenario: REQ-MSR-003-S2 — A kept day is not doubled
@e2e exclude a series-maintenance contract, not a page; proven by tests/Unit/Service/MeetingSeriesMaintenanceTest.php (testAKeptDayIsNotDoubledAndABadPatternChangesNothing) (phpunit)
- **GIVEN** a monthly series whose June instance is "opened"
- **WHEN** the pattern is saved again as monthly
- **THEN** there is still one meeting on the June date
- **AND** an invalid pattern removes and creates nothing

### Requirement: REQ-MSR-004 — List meetings grouped by series

The system SHALL list the meetings the caller can read grouped by series identifier through `GET /api/meeting-series`, answering `{ results: [{ series, count, meetings }] }` with one entry per series, its instance count and its meetings ordered by date. Meetings without a series SHALL NOT be listed. A separate route is used instead of `groupBy=series` on `/api/meetings`, because meeting CRUD is OpenRegister's own object API and decidiq has no `/api/meetings` list route to add a parameter to.

#### Scenario: REQ-MSR-004-S1 — Series grouping in list
@e2e exclude a list contract, not a page; proven by tests/Unit/Service/MeetingSeriesMaintenanceTest.php (testMeetingsAreGroupedBySeriesWithInstanceCounts) and tests/Unit/Controller/MeetingSeriesControllerTest.php (testTheGroupedListNeedsAUser) (phpunit)
- **GIVEN** 9 meetings belong to series "gemeenteraad-delft-2026" and 6 to "ab-delfland-2026"
- **WHEN** the user requests GET `/api/meeting-series`
- **THEN** the response groups meetings by series with instance counts

### Requirement: REQ-MSR-005 — Delete a meeting series

The system SHALL allow the chair or secretary of a meeting of a series to cancel the whole series through `DELETE /api/meetings/{id}/series`. Every instance in "draft" or "scheduled" SHALL move to lifecycle "cancelled" through the meeting's own lifecycle transition; instances in any other state SHALL NOT change. Deleting a single instance stays the meeting's own delete.

#### Scenario: REQ-MSR-005-S1 — Delete entire series
@e2e exclude a series-maintenance contract, not a page; proven by tests/Unit/Service/MeetingSeriesMaintenanceTest.php (testDeletingTheSeriesCancelsDraftAndScheduledAndKeepsClosed) (phpunit)
- **GIVEN** a series has 9 instances: 3 closed, 2 scheduled, 4 draft
- **WHEN** the user deletes the entire series
- **THEN** the 6 draft/scheduled instances are set to lifecycle "cancelled"
- **AND** the 3 closed instances are preserved

#### Scenario: REQ-MSR-005-S2 — Only the chair or secretary changes a series
@e2e exclude an authorization contract, not a page; proven by tests/Unit/Controller/MeetingSeriesControllerTest.php (testOnlyTheChairOrSecretaryChangesOrCancelsASeries) (phpunit)
- **GIVEN** a signed-in member who is not chair or secretary of the meeting
- **WHEN** they change the pattern or cancel the series
- **THEN** the answer is 403 and nothing changes
