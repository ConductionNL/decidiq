---
status: done
---

# meeting-series Specification

## Purpose
Manages recurring meetings as a series, generating individual meeting instances from a recurrence pattern that share a common series identifier. Lets users edit a single instance without affecting others, edit the series template to regenerate future instances while preserving opened or closed ones, group meetings by series in the list view, and delete an entire series while keeping in-progress and completed instances.

## Requirements

### Requirement: REQ-MSR-001 — Create a recurring meeting series

The system SHALL allow users to create a meeting with a recurrence pattern. When a series is created, the system SHALL generate individual meeting instances as separate VEVENTs, each sharing the same X-DECIDESK-SERIES identifier. The series pattern SHALL be stored as a JSON object on the first (template) meeting.

**Series identity.** A new series id is the template's title and start year, made into a slug, followed by the first 8 characters of the template meeting's id (`mt-overleg-2027-3f2a9c1e`), so two templates never produce the same id. Series made before this rule were named by title and year only, so two bodies could share an id; everything that works on a whole series (the series list, a pattern change, cancelling the series, the Series tab and the upgrade repairs) SHALL treat a series as its id together with its governance body. A meeting that names no body belongs to the series with its id. On upgrade, an id that several bodies share SHALL be split: each body's meetings get `<id>-<first 8 characters of the body id>`; a meeting in such a series that names no body keeps the old id.

**Series pattern format:**
```json
{
  "frequency": "weekly|monthly|daily",
  "interval": 1,
  "until": "2026-12-31",
  "exceptions": ["2026-07-23"]
}
```

#### Scenario: REQ-MSR-001-S1 — Monthly series generation
@e2e exclude a series-generation contract, not a page; proven by tests/Unit/Service/MeetingSeriesServiceTest.php (testMonthlyExpansionProducesNineInstances: April 23 to December 31 expands to 9 dates; testGenerateSeriesCreatesInstancesWithSharedSlug: every instance is its own Meeting object carrying the same series identifier gemeenteraad-delft-2026-tpl1) (phpunit)
- **GIVEN** the user creates a meeting with title "Gemeenteraad Delft", scheduledDate "2026-04-23T19:30:00+02:00", and seriesPattern `{ frequency: "monthly", interval: 1, until: "2026-12-31" }`
- **WHEN** the meeting is saved
- **THEN** the system creates 9 individual meeting VEVENTs (April through December)
- **AND** each VEVENT has the same X-DECIDESK-SERIES identifier
- **AND** each instance has its own unique CalDAV UID and OpenRegister wrapper

#### Scenario: REQ-MSR-001-S2 — Series with exceptions
@e2e exclude a series-generation contract, not a page; proven by tests/Unit/Service/MeetingSeriesServiceTest.php (testWeeklyExpansionSkipsExceptions: no instance on 2026-07-23) (phpunit)
- **GIVEN** the user creates a weekly series with exception date "2026-07-23" (summer recess)
- **WHEN** the series is generated
- **THEN** no meeting instance is created for 2026-07-23

#### Scenario: REQ-MSR-001-S3 — Instance limit
@e2e exclude a series-generation contract, not a page; proven by tests/Unit/Service/MeetingSeriesServiceTest.php (testExpansionCapsAtFiftyTwoInstances, testExpansionPastTheCapLogsAWarning: at most 52 instances and a logged warning) (phpunit)
- **GIVEN** the user creates a series with until date more than 1 year from now
- **WHEN** the series is generated
- **THEN** the system generates at most 52 instances and logs a warning

#### Scenario: REQ-MSR-001-S4 — Two bodies with the same series title keep separate series
@e2e exclude a series-identity contract, not a page; proven by tests/Unit/Service/MeetingSeriesServiceTest.php::testTwoBodiesWithTheSameTitleGetTwoSeries and tests/Unit/Service/MeetingSeriesMaintenanceTest.php::testCancellingOneBodysSeriesLeavesTheOtherBodysSeries and ::testChangingOneBodysPatternLeavesTheOtherBodysMeetings (phpunit)
- **GIVEN** body A and body B each hold a weekly "MT-overleg" in 2027
- **WHEN** both secretaries generate a series, and later the secretary of A changes or cancels A's series
- **THEN** the two series have different ids
- **AND** B's meetings are never listed, replaced or cancelled with A's

#### Scenario: REQ-MSR-001-S5 — Old series that share an id are split per body
@e2e exclude upgrade repair step; proven by tests/Unit/Service/SeriesIdentityRepairTest.php (phpunit)
- **GIVEN** meetings of body A and body B share the old series id `mt-overleg-2027`
- **WHEN** the upgrade repair runs
- **THEN** A's meetings get `mt-overleg-2027-<first 8 characters of A's id>` and B's get the same with B's id
- **AND** a series used by one body keeps its id, so a second run changes nothing

### Requirement: REQ-MSR-002 — Edit a single series instance

The system SHALL allow users to edit an individual meeting instance without affecting other instances in the series. Editing a single instance SHALL NOT modify the series template or other instances.

#### Scenario: REQ-MSR-002-S1 — Reschedule one instance
@e2e exclude a series-instance contract, not a page; proven by tests/Unit/Service/MeetingSeriesServiceTest.php (testReschedulingOneInstanceLeavesTheOthersOnTheirDate: every instance is its own object with no link to the template or a sibling, so moving the May instance to May 28 leaves the others on the 23rd) (phpunit)
- **GIVEN** a monthly series has instances on the 23rd of each month
- **WHEN** the user moves the May instance to May 28
- **THEN** only the May instance is updated; all other instances remain on the 23rd

### Requirement: REQ-MSR-003 — Edit the series template

The system SHALL allow users to update the series template, which regenerates future instances while preserving instances that are already "opened" or "closed". Past instances and instances with modified lifecycle states SHALL NOT be regenerated.

#### Scenario: REQ-MSR-003-S1 — Change series frequency
- **GIVEN** a monthly series has 9 instances, 2 already "closed"
- **WHEN** the user changes the template from monthly to bi-weekly
- **THEN** the 2 closed instances are preserved
- **AND** remaining draft/scheduled instances are replaced with bi-weekly instances

### Requirement: REQ-MSR-004 — List meetings grouped by series

The system SHALL support grouping meetings by series identifier in the list view. When grouping is active, the list SHALL show one row per series with a count of instances, expandable to show individual meetings.

#### Scenario: REQ-MSR-004-S1 — Series grouping in list
- **GIVEN** 9 meetings belong to series "gemeenteraad-delft-2026" and 6 to "ab-delfland-2026"
- **WHEN** the user requests GET `/api/meetings?groupBy=series`
- **THEN** the response groups meetings by series with instance counts

#### Scenario: REQ-MSR-004-S2 — Two bodies that share an old series id are two groups
@e2e exclude a grouping contract, not a page; proven by tests/Unit/Service/MeetingSeriesMaintenanceTest.php::testTwoBodiesWithTheSameSeriesNameAreListedApart (phpunit) and tests/vitest/seriesIdentityAndCopyLabel.spec.js (the Series tab lists only its own body's meetings)
- **GIVEN** 4 meetings of body A and 3 of body B carry the old series id "mt-overleg-2027"
- **WHEN** the meetings are grouped by series, or the Series tab of one of A's meetings is opened
- **THEN** A and B are two groups of 4 and 3, each naming its `governanceBody`
- **AND** the Series tab of A's meeting lists A's 4 meetings only

### Requirement: REQ-MSR-005 — Delete a meeting series

The system SHALL allow users to delete an entire series or a single instance. Deleting a series SHALL cancel all future draft/scheduled instances. Instances in "opened", "closed", or "adjourned" state SHALL NOT be cancelled.

#### Scenario: REQ-MSR-005-S1 — Delete entire series
- **GIVEN** a series has 9 instances: 3 closed, 2 scheduled, 4 draft
- **WHEN** the user deletes the entire series
- **THEN** the 6 draft/scheduled instances are set to lifecycle "cancelled"
- **AND** the 3 closed instances are preserved

### Requirement: REQ-MSR-006 — A series starts every meeting with its standing agenda

The series template meeting MAY name a standing agenda (`standingAgenda`, an agenda template). Every meeting generated for the series SHALL start with that template's items, in the template's order, each flagged `isRecurring`. One-off items on the first meeting SHALL NOT be copied. A series that names no standing agenda copies the first meeting's agenda as before.

#### Scenario: REQ-MSR-006-S1 — A new series names its standing agenda
- **GIVEN** agenda template "Weekly" lists Opening, Action list, Decisions by mail since last meeting, Any other business
- **WHEN** the secretary creates a weekly series on Monday 11:00 for the body and picks "Weekly" as its standing agenda
- **THEN** every generated meeting has those four items, in that order, as its first agenda items
@e2e exclude covered by tests/Unit/Service/MeetingSeriesStandingAgendaTest.php::testEveryMeetingStartsWithTheStandingItemsAndNotTheOneOffItem (phpunit); the create form that picks the agenda is proven by tests/e2e/meeting-create-recurrence.spec.ts (the New meeting dialog makes a weekly series with its standing agenda)

#### Scenario: REQ-MSR-006-S2 — One-off items on the first meeting do not recur
- **GIVEN** the first meeting of the series also has the one-off item "Budget 2027"
- **WHEN** the series is generated
- **THEN** the other meetings have the four standing items and not "Budget 2027"
@e2e exclude covered by tests/Unit/Service/MeetingSeriesStandingAgendaTest.php::testEveryMeetingStartsWithTheStandingItemsAndNotTheOneOffItem (phpunit)

#### Scenario: REQ-MSR-006-S3 — Copied standing items keep their recurring flag
- **GIVEN** the standing agenda's items are marked recurring
- **WHEN** a meeting of the series gets them
- **THEN** each copied item still has `isRecurring` set, as REQ-BLD-005 requires
@e2e exclude covered by tests/Unit/Service/MeetingSeriesStandingAgendaTest.php::testCopiedStandingItemsAreFlaggedRecurring (phpunit)

#### Scenario: REQ-MSR-006-S4 — Meetings added later get the standing agenda too
- **GIVEN** the series runs without an end date and the maintenance job adds the next meetings
- **WHEN** a new meeting is added to the series
- **THEN** it has the standing items
@e2e exclude covered by tests/Unit/Service/MeetingSeriesStandingAgendaTest.php::testEveryMeetingStartsWithTheStandingItemsAndNotTheOneOffItem (phpunit); a pattern change generates through the same writer

#### Scenario: REQ-MSR-006-S5 — A changed standing agenda reaches the meetings that have not started
- **GIVEN** the secretary adds "HR update" to the agenda template that is the series' standing agenda
- **WHEN** the secretary saves the series' standing agenda again on the series tab
- **THEN** every draft or scheduled meeting of the series gets "HR update" once, and opened, closed and adjourned meetings are unchanged
@e2e exclude covered by tests/Unit/Service/MeetingSeriesStandingAgendaChangeTest.php::testAChangedStandingAgendaReachesOnlyMeetingsThatHaveNotStarted and ::testSavingTheSameStandingAgendaTwiceAddsNothingTwice (phpunit); the series tab sends it with its Save standing agenda button

#### Scenario: REQ-MSR-006-S6 — A standing agenda id that names no template is refused
- **GIVEN** the secretary creates a series and the request names a standing agenda id that no agenda template has
- **WHEN** the series is created
- **THEN** it is refused with "No agenda template has that id." and no meeting or agenda item is saved
@e2e exclude covered by tests/Unit/Service/MeetingSeriesStandingAgendaTest.php::testAnUnknownStandingAgendaIsRefusedBeforeAnythingIsSaved (phpunit); the create dialog offers only existing templates

#### Scenario: REQ-MSR-006-S7 — A series can give up its standing agenda
- **GIVEN** a series with a standing agenda
- **WHEN** the secretary removes the standing agenda on the series tab
- **THEN** the series no longer names one, and the agenda items its meetings already have stay as they are
@e2e exclude covered by tests/Unit/Service/MeetingSeriesStandingAgendaChangeTest.php::testClearingTheStandingAgendaLeavesTheMeetingsItemsAlone and tests/Unit/Controller/MeetingSeriesControllerTest.php::testClearingTheStandingAgendaTakesItOff (phpunit); the series tab sends it with its Remove standing agenda button

### Requirement: REQ-MSR-007 — A series keeps its local start time all year

The system SHALL generate every meeting of a series, at creation and when the maintenance job adds more, at the same wall-clock time in the series' timezone, so a Monday 11:00 meeting stays at 11:00 local after the clocks change. The series' timezone is stored on its template meeting as an IANA name. When the template has none, a new series takes its governance body's `timezone`, else the creator's Nextcloud timezone; a name that is not a known IANA timezone is skipped. An unknown timezone in the recurrence pattern SHALL be refused.

#### Scenario: A series keeps its local wall-clock time across a daylight saving change

@e2e exclude date arithmetic, proven by tests/Unit/Service/MeetingSeriesLocalStartTimeTest.php (testAWeeklySeriesKeepsItsLocalTimeAcrossTheMarchChange and testAWeeklySeriesKeepsItsLocalTimeAcrossTheOctoberChange) (phpunit)

- GIVEN a weekly series made in winter for Monday 11:00 in Europe/Amsterdam
- WHEN the meetings after 29 March 2027 are generated
- THEN each starts at 11:00 Europe/Amsterdam (09:00 UTC) and shows 11:00 in the app

#### Scenario: The timezone comes from the body, then from the creator

@e2e exclude server-side default, proven by tests/Unit/Service/SeriesTimezoneResolverTest.php and tests/Unit/Service/MeetingSeriesTimezoneOnCreateTest.php (phpunit); the Newman run for the series route is tracked in ConductionNL/decidiq#3644

- GIVEN a body without a timezone setting
- WHEN a member whose Nextcloud timezone is Europe/Amsterdam creates a series
- THEN the series stores Europe/Amsterdam as its timezone and generates its meetings in it

#### Scenario: Existing series are repaired for meetings that have not started

@e2e exclude upgrade repair step, proven by tests/Unit/Service/SeriesTimezoneRepairTest.php (phpunit); the Newman run for the series route is tracked in ConductionNL/decidiq#3644

- GIVEN a series stored before this fix, whose future meetings sit at a fixed UTC time
- WHEN the repair step runs
- THEN its draft and scheduled meetings move to the series' local start time, and opened, closed and adjourned meetings are unchanged
- AND two bodies that share an old series id are repaired as two series, each from its own template

#### Scenario: A series with no timezone anywhere falls back to the instance, then Europe/Amsterdam

@e2e exclude server-side default, proven by tests/Unit/Service/SeriesTimezoneResolverTest.php, tests/Unit/Service/SeriesTimezoneSettlerTest.php and tests/Unit/Service/SeriesTimezoneRepairTest.php::testAnOldSeriesWithoutAnyTimezoneFallsBackToEuropeAmsterdam (phpunit)

The full order, for a new series and for the repair alike, is: the template's own timezone, the governance body's `timezone`, the creator's Nextcloud timezone (for the repair: the template owner's), the instance's `default_timezone` system setting, and Europe/Amsterdam. An instance default of UTC is skipped, because it is what an unconfigured server reports, not a choice for a body's meetings.

- GIVEN an old weekly series with its template on Monday 4 January 2027 at 10:00 UTC (11:00 in Amsterdam), and no timezone on the template, its body, its owner or the instance
- WHEN the repair step runs
- THEN the series gets Europe/Amsterdam and its meeting of 29 March 2027, stored at 10:00 UTC (12:00 CEST), moves to 09:00 UTC (11:00 local)
