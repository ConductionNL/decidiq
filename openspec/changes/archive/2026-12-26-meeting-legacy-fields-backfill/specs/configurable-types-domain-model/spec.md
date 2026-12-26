## ADDED Requirements

### Requirement: REQ-CTM-013 Meetings made before the configurable types keep their kind and attendance

A repair step SHALL give every meeting without a `type` the MeetingType of its own governance body whose name matches its legacy `meetingType` value, and SHALL fill an empty `meetingMode` and `location` from `eventAttendanceMode` and `virtualLocation`. It SHALL report how many meetings moved and how many still rely on the legacy list.

#### Scenario: An old meeting gets its meeting type

- GIVEN a meeting with the legacy `meetingType` value `committee` and no `type`
- AND the body holding it has a MeetingType named Committee
- WHEN the repair step runs
- THEN the meeting's `type` points at that MeetingType
- AND its quorum comes from that type unless the meeting has a quorum override

#### Scenario: A legacy value without a matching type is reported, not guessed

- GIVEN a meeting whose legacy `meetingType` has no MeetingType of that name for its body
- WHEN the repair step runs
- THEN `type` stays empty and `meetingTypeDeprecated` is true
- AND the step's output names the meeting and the value

#### Scenario: Attendance mode and link are carried over

- GIVEN a meeting with `eventAttendanceMode` `schema:OnlineEventAttendanceMode`, `virtualLocation` set, and `meetingMode` and `location` empty
- WHEN the repair step runs
- THEN `meetingMode` is `digital` and `location` holds the link

#### Scenario: Running it twice changes nothing

- GIVEN the repair step has run
- WHEN it runs again
- THEN no meeting changes
- AND a value a person already set in `type`, `meetingMode` or `location` is never overwritten
