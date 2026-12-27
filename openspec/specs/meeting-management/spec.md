---
status: in-progress
status-note: 2026-06-12 — the three audit gaps (recurring-meeting generation UI, per-recipient convocation delivery tracking, Schema.org eventAttendanceMode/virtualLocation mapping) closed by meeting-agenda-gaps-v1 (MeetingSeriesService + Series tab, BoardMeetingService noticeDeliveries + deadline warnings + delivery table, additive Meeting schema annotations). Earlier requirements built via meeting-core/-crud/-workflow/-series/-attendees/-quorum/-list-view/-detail-view + digital-meetings-and-recurrence capabilities. In progress 2026-06-14 via retire-board-portal (parallel BoardMeeting/BoardMaterial schemas + views + CalDAV bridge retired per ADR-006; corporate board meetings fold onto the universal meeting schema with mode=corp labels).
openspec-changes:
  - retire-board-portal
  - urgent-decision-procedure
---

# Meeting Management Specification

## Purpose

Meeting management covers the full lifecycle of governance meetings: creation, scheduling, attendance tracking, quorum verification, and meeting conduct. Meetings are the primary container for agenda items, decisions, and minutes. The system supports physical, digital, and hybrid meeting formats for governance bodies, associations (ALV/ledenraad), corporate boards, and operational teams.

**Standards**: Schema.org (`Event`, `EventAttendanceModeEnumeration`), Akoma Ntoso (`debate`, `session`), OpenRaadsinformatie (`Vergadering`, `Zitting`)
**Feature tier**: MVP
**Legal reference**: BW 2:38 (association ALV), Gemeentewet 17-20 (council meetings), BW 2:227 (BV shareholder meeting)

## Data Model

See [ARCHITECTURE.md](../../docs/ARCHITECTURE.md) for the full Meeting entity definition including property tables, Schema.org mappings, and OpenRaadsinformatie alignment.

## Requirements

---

### Requirement: Meeting Creation and Scheduling

The system MUST support creating meetings with a title, date/time, location (physical/digital/hybrid), governing body, and meeting type. Meetings MUST be stored as OpenRegister objects in the `decidesk` register using the `meeting` schema. The system MUST support scheduling recurring meetings: a recurrence pattern (`frequency`, `interval`, `until`, `exceptions` — per meeting-series REQ-MSR-001) on a template meeting MUST be expandable into individual meeting instances sharing a series identifier, capped at 52 instances. The Meeting schema MUST expose Schema.org `eventAttendanceMode` and `virtualLocation` properties with property-level `x-openregister` schemaType annotations.

**Feature tier**: MVP

#### Scenario: Create a board meeting with physical location

- GIVEN a user with meeting management access
- WHEN they create a meeting with title "Board Meeting Q1 2026", date "2026-04-15 14:00", location "Boardroom A", body "Board of Directors", type "regular"
- THEN the system MUST create an OpenRegister object with `@type` set to `schema:Event`
- AND the `eventAttendanceMode` MUST be set to `schema:OfflineEventAttendanceMode`
- AND the meeting MUST appear in the meeting list

#### Scenario: Create a hybrid ALV meeting

- GIVEN a user with meeting management access
- WHEN they create a meeting with title "ALV 2026", type "general_assembly", and attendance mode "hybrid" with both physical address and video conference link
- THEN the `eventAttendanceMode` MUST be set to `schema:MixedEventAttendanceMode`
- AND both `location` (physical) and `virtualLocation` (video link) MUST be stored

#### Scenario: Schedule a recurring monthly meeting

@e2e exclude proven in part by tests/Unit/Service/MeetingSeriesServiceTest.php (testMonthlyExpansionProducesNineInstances, testMonthlyExpansionStopsBeforeAnOccurrencePastUntil: a monthly pattern expands to individual instances up to its end) (phpunit); the pattern 'every 2nd Tuesday at 14:00' is not asserted


- GIVEN a user with meeting management access
- WHEN they create a meeting with recurrence "monthly, every 2nd Tuesday at 14:00"
- THEN the system MUST generate individual meeting instances for the specified period
- AND each instance MUST be independently editable

#### Scenario: Generate a meeting series from a recurrence pattern

@e2e exclude the expansion is proven by tests/Unit/Service/MeetingSeriesServiceTest.php (testMonthlyExpansionProducesNineInstances, testExpansionCapsAtFiftyTwoInstances, testExpansionValidatesPattern) (phpunit); the Series tab, the preview and the trigger are drawn by components the vitest environment cannot render


- GIVEN a meeting detail page with the Series tab open
- WHEN the user configures frequency "monthly", interval 1, and an until date, and triggers series generation
- THEN the system MUST show a preview of how many instances the pattern will create
- AND on generation each created instance MUST share the series identifier with the template meeting
- AND the instances MUST be listed in the Series tab sorted by scheduled date

#### Scenario: Series generation skips exception dates and caps instances

@e2e exclude backend date-expansion semantics; covered by MeetingSeriesServiceTest (PHPUnit)

- GIVEN a recurrence pattern with an exception date and an until date more than a year away
- WHEN the series is expanded
- THEN no instance MUST be created on the exception date
- AND at most 52 instances MUST be generated, with a warning logged when the cap truncates the series

#### Scenario: Meeting schema maps attendance mode and virtual location to Schema.org

@e2e exclude schema-level mapping; asserted by RegisterJsonTest (PHPUnit), no UI surface

- GIVEN the decidesk register configuration
- WHEN the Meeting schema is inspected
- THEN the `eventAttendanceMode` property MUST enumerate `schema:OfflineEventAttendanceMode`, `schema:OnlineEventAttendanceMode`, and `schema:MixedEventAttendanceMode` with an `x-openregister` schemaType annotation
- AND the `virtualLocation` property MUST carry the `schema:VirtualLocation` schemaType annotation

### Requirement: Meeting Convocation and Notice

The system MUST support sending meeting convocations (uitnodigingen) to all members of the governing body within configurable notice periods. The system MUST track delivery status per recipient: sending a notice MUST record one delivery entry per board member (recipient, channel, status, send timestamp) on the meeting. The notice period MUST be configurable per meeting (`noticePeriodDays`, default 15) and the system MUST warn when the convocation is sent within 3 days of — or after — the statutory deadline.

**Feature tier**: MVP
**Legal reference**: BW 2:225 (42-day notice for NV, 15-day for BV), BW 2:38 (ALV notice per statutes)

#### Scenario: Send ALV convocation within statutory deadline

- GIVEN an ALV meeting scheduled for 2026-06-01 and a notice period of 15 days
- WHEN the secretary sends the convocation on 2026-05-10
- THEN the system MUST distribute the convocation to all voting members
- AND the system MUST record the send timestamp per recipient
- AND a warning MUST be shown if sending within 3 days of the deadline

#### Scenario: Include agenda and supporting documents in convocation

- GIVEN a meeting with a finalized agenda and attached documents
- WHEN the convocation is sent
- THEN the convocation MUST include the complete agenda
- AND links to all supporting documents MUST be included
- AND recipients MUST be able to access documents via the member portal

#### Scenario: Convocation records per-recipient delivery status

- GIVEN a board meeting in the scheduled state with board members
- WHEN the secretary sends the notice
- THEN the meeting MUST store one delivery entry per board member with recipient, channel, status, and send timestamp
- AND the meeting detail page MUST show the per-recipient delivery table after sending

#### Scenario: Warn when convocation is sent close to the statutory deadline

@e2e exclude time-dependent deadline arithmetic; pinned-clock coverage in agendaRules.spec.js (vitest, over src/services/noticeRules.js): computes the deadline from meetingDate minus noticePeriodDays, defaults the period to 15 days, warns within 3 days, and flags an overdue deadline. The warning surface itself is asserted by the delivery-table e2e test

- GIVEN a meeting whose statutory notice deadline (scheduled date minus `noticePeriodDays`) is at most 3 days away
- WHEN the secretary sends the notice
- THEN the send result MUST include a warning that the convocation is sent within 3 days of the deadline
- AND sending after the deadline MUST produce an after-deadline warning instead

### Requirement: Attendance and Quorum Tracking

The system MUST track attendance for each meeting and automatically calculate quorum based on the governing body's rules. Proxy votes (volmachten) MUST count toward quorum. The system MUST prevent voting from starting until quorum is confirmed.

**Feature tier**: MVP
**Legal reference**: BW 2:38 (ALV quorum), Gemeentewet 20 (council quorum)

#### Scenario: Register attendance and verify quorum is met

@e2e exclude the threshold and the answer are proven by tests/Unit/Service/MeetingManagementQuorumTest.php (testTenOfFifteenMeetAMajorityQuorum: a majority of fifteen is eight, and eight present with two by proxy meet it) (phpunit); the '10/15 (67%)' display and enabling the voting button are drawn by components the vitest environment cannot render


- GIVEN a meeting for a body with 15 members and quorum requirement of 50%+1 (8 members)
- WHEN 10 members check in (8 present, 2 via proxy)
- THEN the system MUST show quorum status as "met" with 10/15 (67%)
- AND voting MUST be enabled for the meeting

#### Scenario: Quorum not met — meeting cannot proceed to voting

@e2e exclude the answer is proven by tests/Unit/Service/MeetingManagementQuorumTest.php (testFiveOfFifteenMissAMajorityQuorum) (phpunit); the '5/15 (33%)' display, the disabled voting button and the adjourn or wait offer are drawn by components the vitest environment cannot render


- GIVEN a meeting for a body with 15 members and quorum requirement of 50%+1
- WHEN only 5 members have checked in
- THEN the system MUST show quorum status as "not met" with 5/15 (33%)
- AND the voting button MUST be disabled with a message explaining quorum is not met
- AND the chair MUST be offered the option to adjourn or wait

#### Scenario: Track proxy votes toward quorum

@e2e exclude proven by tests/Unit/Service/MeetingManagementQuorumTest.php (testAProxyCountsTowardTheQuorum: seven present miss the majority of fifteen, seven present and one represented by proxy make it) (phpunit)


- GIVEN a member who has granted a digital proxy (volmacht) to another member
- WHEN the proxy holder checks in to the meeting
- THEN both the proxy holder and the represented member MUST count toward quorum
- AND the proxy relationship MUST be visible in the attendance list

---

### Requirement: Meeting List and Calendar View

The system MUST provide a list view and calendar view of meetings. Users MUST be able to filter by body, status, date range, and meeting type.

**Feature tier**: MVP

#### Scenario: View upcoming meetings in calendar format

- GIVEN the user navigates to the meetings calendar view
- WHEN meetings exist for the current month
- THEN meetings MUST be displayed on their scheduled dates
- AND each meeting MUST show title, time, body, and status indicator

---

### Requirement: Hybrid and Digital Meeting Support

The system MUST support fully digital meetings with identity verification, live participation (audio/video link), and real-time voting. Remote participants MUST have equal participation rights.

**Feature tier**: MVP

#### Scenario: Join meeting remotely with full participation rights

- GIVEN a hybrid meeting with a video conference link
- WHEN a member joins remotely via the meeting link
- THEN they MUST be able to view the agenda, participate in discussions, cast votes, and submit motions
- AND their attendance MUST be recorded as "remote"
- AND they MUST count toward quorum

### Requirement: REQ-MM-CORP — Corporate board meeting is the universal meeting (mode=corp)
A corporate board meeting MUST be the universal `meeting` (CalDAV VEVENT per
ADR-002) with mode=corp labels — never a separate schema. Accordingly the
parallel `BoardMeeting` schema (slug `board-meeting`), the
`BoardMeetingList` / `BoardMeetingDetail` Vue views, the
`BoardMeetingCreateModal`, the board-meeting routes (`boardMeeting#*`,
`board#*`, `boardMember#*`, `boardVote#*`, `boardMaterial#*`,
`resolution#*`), the board-meeting controller/service, and the
`BoardMeetingCalDavBridge` listener are REMOVED. A corporate board meeting is a
universal `meeting`; its CalDAV sync uses the universal `meeting` path
(ADR-002).

#### Scenario: No parallel board-meeting schema or routes

@e2e exclude proven by tests/Unit/Service/MeetingManagementQuorumTest.php (testThereIsNoParallelBoardMeetingSchemaOrRoute: no board-meeting schema, no boardMeeting# or board# route, the universal meeting routes remain) (phpunit); that the app boots is not asserted

- GIVEN the register is imported and the app boots
- WHEN the schemas and routes are inspected
- THEN no `board-meeting` schema and no `boardMeeting#*` / `board#*` route exist
- AND the app boots without a fatal (no DI registration references a deleted board class)

#### Scenario: Board meeting CalDAV sync via the universal meeting path

@e2e exclude not built: the app has no CalDAV sync at all (no CalDavBackend and no listener that writes a VEVENT), so a corporate meeting is persisted without one and there is no BoardMeetingCalDavBridge to replace; no test can prove it until it is built

- GIVEN a corporate `meeting` is created
- WHEN it is persisted
- THEN CalDAV sync occurs via the universal `meeting` listener (no `BoardMeetingCalDavBridge`)

### Requirement: REQ-MRB-001 A new meeting takes its type and body defaults

When a meeting is created, fields left empty SHALL be filled from its meeting type and then from its governance body.

#### Scenario: The clerk plans a committee meeting

@e2e exclude the defaults are filled by a save listener and the page only shows the stored values; proven by tests/Unit/Listener/MeetingDefaultsListenerTest.php (testTheClerkPlansACommitteeMeeting: quorum 5 and an end 90 minutes after the start are filled in) (phpunit)

- GIVEN meeting type Commissie sets 90 minutes and quorum 5
- WHEN the clerk creates a meeting of type Commissie without entering either
- THEN the meeting page shows 90 minutes and quorum 5

### Requirement: REQ-MRB-002 Votes follow the body rules

Opening a voting round SHALL use the governance body's voting rule and quorum rule, not fixed values.

#### Scenario: A two-thirds vote
- GIVEN the supervisory board requires a two-thirds majority
- WHEN the chair opens a voting round on a motion of that board
- THEN the round shows the two-thirds rule and decides by it

### Requirement: REQ-PPS-001 An evening holds parallel sessions, and each session is a meeting

A meeting SHALL be able to point at a parent meeting, making it a session of that evening. A session SHALL have its own agenda, minutes, decisions, votes, transcript and broadcast, as any meeting does. The app SHALL refuse a session of a session, a session scheduled outside its evening's times, and a meeting that is its own parent. A new session SHALL take the evening's body, publicity and mode when those are left empty.

#### Scenario: The griffier splits a committee evening
- GIVEN the meeting "Commissieavond 3 november" from 18:00 to 23:00
- WHEN the griffier adds the sessions Commissie Ruimte, Commissie Bestuur and Commissie Samenleving at 19:30 in three rooms
- THEN three meetings exist with that evening as their parent, each with its own empty agenda

#### Scenario: A session outside the evening

@e2e exclude a save guard with no screen of its own; proven by tests/Unit/Listener/ParallelSessionListenerTest.php (testSessionOutsideItsEveningIsRefused: the message names the evening's day and times, for a late start, an early start and an overrun) (phpunit)

- GIVEN the same evening
- WHEN the griffier schedules a session at 23:30
- THEN the save is refused with a message naming the evening's times

### Requirement: REQ-PPS-002 The evening's page shows its sessions side by side

The page of a meeting with sessions SHALL show its sessions next to each other, each with its room, chair, time, lifecycle, first agenda items and live status, linking to the session. A session's page SHALL name its evening and link the sibling sessions.

#### Scenario: One overview of the evening
- GIVEN the three sessions of 3 November
- WHEN a council member opens the evening's page
- THEN he sees three columns, one per session, and opens Commissie Bestuur from its column

### Requirement: REQ-PPS-003 The calendar and the meetings list group sessions under their evening

The meetings calendar SHALL show an evening once, with its sessions inside it, and the meetings list SHALL filter on the evening.

#### Scenario: The calendar on 3 November

@e2e exclude the grouping is a pure function over the loaded meetings; proven by tests/vitest/meetingCalendarSessions.spec.js (shows the evening once, holding its three sessions in time order; places grouped evenings on the grid and lists their sessions inside the event) (vitest)

- GIVEN the evening and its three sessions
- WHEN the griffier opens the meetings calendar at 3 November
- THEN one event shows, holding the three sessions

### Requirement: REQ-PPS-004 Each session's broadcast names its evening for residents

When a session is broadcast, its broadcast SHALL carry the evening's title, and the portal's list of live and recent meetings SHALL show it, so residents find an evening's sessions together.

#### Scenario: A resident looks for tonight's committees
- GIVEN the three sessions are broadcast
- WHEN a resident opens the portal's live and recent meetings
- THEN the three broadcasts are listed together under "Commissieavond 3 november"

### Requirement: REQ-PPS-005 Each parallel session keeps its own recording and subtitles

Each session of an evening SHALL keep its own recording and its own subtitles, apart from the other sessions of that evening, and the session's page SHALL play its own recording with its own subtitles.

#### Scenario: Two sessions are recorded at the same time
- GIVEN an evening with two sessions held in two rooms at the same time
- WHEN both sessions are recorded and subtitled
- THEN each session's page plays the recording of that session with the subtitles of that session
- AND neither page shows the other session's recording or subtitles

### Requirement: A body limits which voting methods its meetings may use

A governance body SHALL be able to declare the voting methods its meetings may use. Opening a voting round in a meeting of that body SHALL offer only those methods and SHALL refuse any other. A body that declares none SHALL allow every method.

#### Scenario: Only the allowed methods are offered

@e2e exclude the offer is a pure function of the body and the refusal is a server-side guard; proven by tests/vitest/votingMethodsAllowed.spec.js (keeps the panel order and drops what it does not know) and tests/Unit/Service/VotingBodyRulesTest.php (testAMethodTheBodyDoesNotAllowIsRefusedBeforeAnythingIsWritten: the refusal names the allowed methods and nothing is saved) (vitest, phpunit)

- **GIVEN** a body that allows only for-against-abstain and roll call
- **WHEN** the chair of one of its meetings opens a voting round
- **THEN** only those two methods are offered
- **AND** a request to open a round by show of hands is refused with a message naming the allowed methods

### Requirement: Shortened-notice deviation recording for emergency convocations

For a meeting with `meetingType=extraordinary` that is linked to an urgent decision's expedited procedure, the system SHALL allow the convocation to be sent with an actual notice below the body's regular notice period (`noticePeriodDays`), and MUST record the deviation on the meeting: `shortenedNotice` (boolean), `actualNoticeHours` (the notice actually given at send time), and `noticeDeviationReason` (string, required when `shortenedNotice` is true — defaulting to the decision's `urgencyReason`). The send MUST be rejected when the actual notice is below the governing body's `urgencyPolicy.minimumNoticeFloorHours`, and MUST be rejected for a `regular` meeting (the deviation path is exclusive to `extraordinary` meetings). The existing "overdue/warning" pre-send hint (noticeRules) SHALL, for a recorded deviation, present as a deliberate shortened-notice state rather than an error. Per-recipient delivery tracking SHALL apply unchanged.

#### Scenario: Deviation recorded on an emergency convocation

@e2e exclude a service write, not a page; proven by tests/Unit/Service/AgendaShortenedNoticeTest.php (testTheDeviationIsRecordedWithTheConvocation: every member notified, shortenedNotice, actualNoticeHours 72 and the reason saved) (phpunit)

- GIVEN an `extraordinary` meeting for an urgent decision, a body with `noticePeriodDays=15` and `urgencyPolicy.minimumNoticeFloorHours=48`, and a meeting scheduled 72 hours out
- WHEN the secretary sends the convocation confirming the shortened notice
- THEN the notice is delivered to all members with per-recipient delivery entries
- AND the meeting records `shortenedNotice=true`, `actualNoticeHours=72`, and the deviation reason

#### Scenario: Floor enforcement rejects too-short notice
@e2e exclude a server-side refusal; proven by tests/Unit/Service/ShortenedNoticeServiceTest.php (testANoticeBelowTheFloorIsRefused: the convocation is not sent, naming the 48-hour floor) (phpunit)

- GIVEN the same body (`minimumNoticeFloorHours=48`) and a meeting scheduled 24 hours out
- WHEN the secretary attempts to send the convocation
- THEN the send is rejected naming the 48-hour floor and no deliveries or deviation are recorded

#### Scenario: Regular meetings cannot use the deviation path
@e2e exclude a server-side refusal; proven by tests/Unit/Service/ShortenedNoticeServiceTest.php (testARegularMeetingCannotDeviate: only an extraordinary meeting can record a shortened notice) (phpunit)

- GIVEN a `regular` meeting whose convocation would be sent after the statutory deadline
- WHEN the secretary sends the notice
- THEN the existing overdue warning behaviour applies unchanged and no `shortenedNotice` deviation can be recorded

## User Stories

1. **Secretary sending ALV convocation**: As secretary, I want to send the ALV convocation to all voting members via their preferred channel so that I can prove all members were properly notified within the statutory deadline. (Source: intelligence DB #46)

2. **Member receiving invitation**: As a member, I want to receive the ALV invitation with the complete agenda and supporting documents so that I can prepare for the meeting and decide whether to attend. (Source: intelligence DB #47)

3. **Secretary registering attendance**: As secretary, I want to register member attendance (physical and digital) and automatically calculate quorum including proxy votes so that I can confirm the meeting is valid. (Source: intelligence DB #55)

4. **Member joining remotely**: As a member, I want to join the ALV remotely via video/audio with the ability to speak, vote, and submit motions so that distance is not a barrier to participation. (Source: intelligence DB #64)

5. **Secretary handling extraordinary meeting request**: As secretary, I want to verify that an extraordinary ALV request is valid (signed by 10%+ of members) and convene the meeting within 4 weeks so that we comply with BW 2:41. (Source: intelligence DB #48)

## Acceptance Criteria

- Meetings are stored as OpenRegister objects with `@type` of `schema:Event`
- Physical, digital, and hybrid meeting modes are supported with correct Schema.org attendance modes
- Convocation tracks delivery status and respects statutory notice periods
- Quorum is automatically calculated including proxy votes
- Voting is blocked when quorum is not met
- Meeting list supports search, filter, and calendar view
- OpenRaadsinformatie `Vergadering`/`Zitting` mapping is available

### Requirement: REQ-MAH-001 An organiser runs their own ad hoc meeting

The user who created a meeting SHALL be able to edit and delete it, and SHALL be able to invite guests from outside by email.

Guests from outside are invited only to a meeting without a governing body. This is the security default, confirmed by Ruben on 9 Oct 2026 (decision 138): a public link to a council folder must never reach its confidential papers.

The Nieuw overleg page (board DcAdhocMeeting, route `/meetings/new`, reached through New ad hoc meeting on the meeting index) SHALL set up such a meeting on one page: title, date and time with an end time, place, an optional Talk conversation, agenda points, papers, and colleagues and guests in one list (Naam, E-mail, Soort, Acties). Nothing is written until Overleg aanmaken. Then the meeting is saved first as a draft without a body, followed by its agenda items, the colleagues' attendance, the papers and the Talk conversation; guests are invited last so their mail lists the agenda. A step that fails after the meeting exists is listed on the page with a link to the meeting.

#### Scenario: A project lead invites an outside advisor
- GIVEN project lead Anna created meeting Kick-off windpark
- WHEN she invites guest advisor@example.org
- THEN the advisor gets an invitation with the date, the agenda and a link to the papers

@e2e exclude needs a mail catcher on the live instance; covered by tests/Unit/Service/GuestInvitationServiceTest.php::testTheOrganiserInvitesAnOutsideAdvisor and testTheInvitationCarriesTheDateTheAgendaAndTheLink; Playwright owed (tasks.md Task 3)

#### Scenario: Someone who did not organise the meeting cannot invite or edit
- GIVEN Pieter did not create meeting Kick-off windpark
- WHEN he invites a guest or edits the meeting
- THEN it is refused

#### Scenario: A meeting of a governing body takes no guests from outside
@e2e exclude a server-side refusal; proven by tests/Unit/Service/GuestInvitationServiceTest.php (testAMeetingOfAGoverningBodyTakesNoGuests) (phpunit)
- GIVEN a council meeting whose folder can hold confidential papers
- WHEN the organiser tries to invite a guest by email
- THEN it is refused, because a public link to that folder must never reach confidential papers

#### Scenario: The participants list shows who is a guest (board DcAdhocMeeting)
- GIVEN an ad hoc meeting with a colleague and an invited guest
- WHEN the organiser opens the participants
- THEN each row reads Medewerker or Gast, and Gast uitnodigen sits next to Add participant

#### Scenario: The organiser sets up a meeting with guests on one page
- GIVEN Anna opens New ad hoc meeting on the meeting index
- WHEN she fills in the title, date and place, adds agenda point Opening en kennismaking and guest k.ouali@example.org, and chooses Overleg aanmaken
- THEN a draft meeting without a body is created with that agenda item, the guest is invited, and the meeting page opens

Covered by tests/vitest/adhocMeeting.spec.js (payloads valid against the merged meeting, agenda-item and meeting-attendance schemas; the order of the steps; failures reported) and tests/e2e/meeting-ad-hoc-with-guests.spec.ts (not yet run on a live instance).
