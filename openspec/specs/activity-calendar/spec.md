# activity-calendar Specification

## Purpose
Lets staff filter the one calendar of all council activities by audience and by
body, and lets residents read a public calendar of the activities staff
publish. Closes the missing half of matrix row pla-16.

**Standards**: Schema.org `Event` and `audience`, ORI `Vergadering`.

## Requirements

### Requirement: REQ-ACAL-001 A kind of meeting declares its audiences

`MeetingType` SHALL carry `audiences`, a facetable array of `council`,
`executive`, `joint-arrangement`, `residents` and `staff`. An administrator SHALL
be able to set it on the meeting type page without supplier help.

#### Scenario: The administrator marks an information evening for residents
@e2e exclude partly covered by tests/Unit/Settings/MeetingTypeAudiencesRegisterTest.php::testAMeetingTypeHoldsResidentsAndCouncilAsAudiences and ::testNoAudiencesIsValidAndTheAudiencesAreTheCalendarsFive (phpunit: the meeting type schema accepts `residents` and `council` as audiences and offers exactly the calendar's five); not asserted: the settings page itself, ticking the boxes and saving, which needs a running Nextcloud

- GIVEN the meeting type "Informatieavond" without audiences
- WHEN an administrator opens it under meeting types in the settings, ticks "Residents" and "Council" and saves
- THEN the type's `audiences` hold `residents` and `council`

### Requirement: REQ-ACAL-002 The calendar filters by audience and by body

The meeting calendar SHALL offer an "Audience" filter and a "Body" filter. With
an audience chosen it SHALL show only meetings whose type lists that audience.
With a body chosen it SHALL show only meetings of that body. The filters SHALL
be kept in the page address. A meeting without a type SHALL appear under "No
audience set" and SHALL NOT disappear silently.

#### Scenario: A clerk looks at what is on for the executive

- GIVEN a "Collegevergadering" type with audience `executive` and a "Raadsvergadering" type with `council` and `residents`, each with a meeting in April
- WHEN the clerk opens the calendar for April and chooses "Executive" under "Audience"
- THEN only the collegevergadering is on the grid, and the address carries the filter

#### Scenario: A meeting without a type stays findable
@e2e exclude the calendar's filter rule, not a page state; proven by tests/vitest/meetingCalendarLoad.spec.js (keeps a meeting without a type findable under No audience set: a meeting with no type, or a type without audiences, stays on the grid) (vitest)

- GIVEN an April meeting that still uses the deprecated meeting type list
- WHEN the clerk chooses "No audience set" under "Audience"
- THEN that meeting is on the grid

### Requirement: REQ-ACAL-003 The calendar asks the server for the visible month

The calendar SHALL fetch only the meetings whose `scheduledDate` falls within
the visible grid, with the chosen filters, and SHALL NOT fetch a fixed first
page of all meetings.

#### Scenario: A register with many meetings shows the right month
@e2e exclude the request the calendar sends, not a page state; proven by tests/vitest/meetingCalendarLoad.spec.js (covers the six-week grid around April 2026 and nothing else; sends a scheduledDate range and no cap of 500 over all time; no longer loads 500 meetings of all time) (vitest)

- GIVEN 600 meetings over three years, 12 of them in April
- WHEN the clerk opens April
- THEN all 12 are on the grid and the request asked for April only

### Requirement: REQ-ACAL-004 Staff publish a public meeting to the residents' calendar

The chair or secretary SHALL be able to publish a meeting flagged `isPublic` to
the public calendar from the Publication widget on the meeting page, without a
formal agenda. The published entry SHALL be a `Vergadering` payload carrying
only title, body name, date, meeting type, location and audiences, and SHALL be
withdrawable like any publication.

#### Scenario: The clerk publishes an information evening
@e2e exclude partly covered by tests/Unit/Service/ActivityPublicationTest.php::testAPublicMeetingWithoutAnAgendaIsPublishedAsAnActivity (phpunit: the public meeting without an agenda is written as a `Vergadering` payload with its date, location and audiences, and the payload and record pass their schemas); not asserted: the Publication widget's button and its published state, which needs a running Nextcloud

- GIVEN the public meeting "Informatieavond windpark Noord" on 8 April, without an agenda
- WHEN the secretary presses "Publish to the public calendar" in the Publication widget
- THEN a `Vergadering` payload with its date, location and audiences is published and the widget shows it as published

### Requirement: REQ-ACAL-005 Residents read the calendar without an account

`PortalContributionProvider` SHALL contribute an anonymous `publicCalendar`
collection over `publication-payload`, narrowed by `filter` to `Vergadering`
and filtered by default to `Vergadering`, sorted by `meetingDate`, whose field
whitelist holds only `title`, `bodyName`, `meetingDate`, `meetingType`,
`location`, `audiences` and `oriType`.

#### Scenario: A resident finds the information evening
@e2e exclude partly covered by tests/Unit/Portal/PortalContributionProviderTest.php::testThePublicCalendarIsAnonymousWithCalendarFieldsOnly (phpunit: the anonymous `publicCalendar` collection reads `Vergadering` payloads with title, date, location and audiences only); not asserted: portaliq drawing the "Council calendar" page, which needs portaliq installed

- GIVEN the published entry for "Informatieavond windpark Noord" and portaliq installed
- WHEN a resident without an account opens the portal's "Council calendar" page
- THEN the evening is listed with its date, place and audiences

#### Scenario: The calendar whitelist holds calendar fields only

- GIVEN the provider constructed with portaliq absent
- WHEN the `publicCalendar` collection is read
- THEN it is `anonymous: true` and its `fields` hold only the seven calendar fields
- @e2e exclude declaration contract; covered by PHPUnit on PortalContributionProvider

#### Scenario: The calendar lists meetings, not decisions

- GIVEN published payloads of `oriType` "Vergadering" and "Besluit"
- WHEN portaliq reads `publicCalendar`
- THEN only the meetings are read, because the collection's `filter` narrows to `Vergadering`
- @e2e exclude declaration contract; covered by PHPUnit `PortalContributionProviderTest::testThePublicCalendarIsAnonymousWithCalendarFieldsOnly`

### Requirement: The council calendar reads in the reader's language

The `publicCalendar` collection SHALL declare a label for every field it shows in its columns and detail, through decidiq's catalogue, so the portal never heads it with the schema's English titles. It MUST show only whitelisted fields and SHALL leave the filter fields `audiences` and `oriType` out of its columns and detail.

#### Scenario: A Dutch resident opens the Vergaderkalender
- GIVEN a resident reads the portal in Dutch
- WHEN she opens the Vergaderkalender
- THEN the columns read Datum, Vergadering, Orgaan and Vergaderingstype
- @e2e exclude declaration contract; covered by PHPUnit `PortalContributionProviderTest::testTheCouncilCalendarHeadingsReadInTheReadersLanguage`

### Requirement: The council calendar names the meeting type in the reader's language

The `publicCalendar` collection SHALL declare `valueLabels` for `meetingType` and `oriType`, and the portal label translator SHALL put every label under a `valueLabels` map into the reader's language through decidiq's catalogue, leaving the stored values that key the map unchanged.

#### Scenario: A Dutch resident reads the meeting type
- GIVEN a published meeting with meeting type `regular`
- WHEN a resident who reads the portal in Dutch opens the Vergaderkalender
- THEN the Vergaderingstype column reads "Gewone vergadering"
- @e2e exclude declaration contract; covered by PHPUnit `PortalContributionProviderTest::testTheCouncilCalendarNamesTheMeetingTypeInTheReadersLanguage`

#### Scenario: An English reader reads the English word
- GIVEN the same meeting
- WHEN a reader without a Dutch catalogue opens the calendar
- THEN the column reads "Regular meeting"
- @e2e exclude declaration contract; covered by PHPUnit `PortalContributionProviderTest::testTheCouncilCalendarNamesTheMeetingTypeInTheReadersLanguage` (without a Dutch catalogue the regular meeting type reads "Regular meeting")
