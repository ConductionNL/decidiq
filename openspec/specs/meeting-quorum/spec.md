---
status: done
---

# meeting-quorum Specification

## Purpose
Calculates and enforces meeting quorum based on each governance body's rule, supporting fixed-count and percentage methods and counting present and proxy attendees. Blocks the transition from scheduled to opened when quorum is not met in domains that enforce it, exposes quorum status in the meeting API and detail-page indicator, and allows the chair to override a quorum failure with a recorded reason.

## Requirements

### Requirement: REQ-MQR-001 — Quorum calculation methods

The system SHALL support two quorum calculation methods defined by `GovernanceBody.quorumRule`:
- **Fixed count** (`fixed:N`): a minimum of N attendees must be present
- **Percentage** (`percentage:N`): at least N% of active members must be present

The QuorumService SHALL read the quorumRule from the GovernanceBody and calculate whether quorum is met based on the number of attendees with attendanceStatus "present" or "proxy".

#### Scenario: REQ-MQR-001-S1 — Fixed count quorum met

@e2e exclude a quorum calculation with no screen of its own; proven by tests/Unit/Service/MeetingQuorumScenariosTest.php (testTwentyFivePresentMeetAFixedQuorumOfTwenty) through BodyQuorum::isMet, which reads the fixed count from the body's quorum field (the fixed:N string form is not implemented) (phpunit)

- **GIVEN** GovernanceBody "Gemeenteraad Delft" has quorumRule "fixed:20"
- **AND** 25 attendees have attendanceStatus "present"
- **WHEN** quorum is validated
- **THEN** quorumMet is true

#### Scenario: REQ-MQR-001-S2 — Fixed count quorum not met

@e2e exclude a quorum calculation with no screen of its own; proven by tests/Unit/Service/MeetingQuorumScenariosTest.php (testFifteenPresentAndTwoProxiesMissAFixedQuorumOfTwenty) through BodyQuorum::isMet, which reads the fixed count from the body's quorum field (the fixed:N string form is not implemented) (phpunit)

- **GIVEN** GovernanceBody "Gemeenteraad Delft" has quorumRule "fixed:20"
- **AND** 15 attendees have attendanceStatus "present" and 2 have "proxy"
- **WHEN** quorum is validated
- **THEN** quorumMet is false (17 < 20)

#### Scenario: REQ-MQR-001-S3 — Percentage quorum met

@e2e exclude a quorum calculation with no screen of its own; the percentage:N form is not implemented, BodyQuorum applies named rules over the body's members, and its nearest rule (majority, more than half) is proven by tests/Unit/Service/MeetingQuorumScenariosTest.php (testFiftyFivePresentOfAHundredMeetAMajorityQuorum); a percentage:50 rule itself stays unproven until it is built (phpunit)
- **GIVEN** GovernanceBody "ALV De Meeuwen" has quorumRule "percentage:50" and 100 active members
- **AND** 55 attendees have attendanceStatus "present"
- **WHEN** quorum is validated
- **THEN** quorumMet is true (55 >= 50)

#### Scenario: REQ-MQR-001-S4 — Proxy votes counted toward quorum

@e2e exclude a quorum calculation with no screen of its own; proven by tests/Unit/Service/MeetingQuorumScenariosTest.php (testProxiesCountTowardTheQuorum) through BodyQuorum::isMet, which reads the fixed count from the body's quorum field (the fixed:N string form is not implemented) (phpunit)

- **GIVEN** GovernanceBody has quorumRule "fixed:20"
- **AND** 18 attendees are "present" and 3 are "proxy"
- **WHEN** quorum is validated
- **THEN** quorumMet is true (21 >= 20)

### Requirement: REQ-MQR-002 — Quorum validation on meeting transition

The system SHALL validate quorum when a meeting transitions from "scheduled" to "opened" in governance domains where quorum is enforced (legislative, association, corporate). If quorum is not met, the transition SHALL be rejected with an HTTP 409 response.

#### Scenario: REQ-MQR-002-S1 — Transition blocked when quorum not met

@e2e exclude a transition guard with no screen of its own; proven by tests/Unit/Lifecycle/MeetingTransitionGuardTest.php (testOpenBlockedWhenQuorumNotMet: the open transition is refused when quorum is not met), the HTTP 409 body is OpenRegister's answer to the refused guard and is not built in this app (phpunit)
- **GIVEN** a legislative meeting is in "scheduled" state with 15 of 20 required present
- **WHEN** the user triggers action "open"
- **THEN** the system returns HTTP 409 with `{ message: "Quorum not met", quorumRequired: 20, attendeeCount: 15, quorumMet: false }`

#### Scenario: REQ-MQR-002-S2 — Transition allowed when quorum met

@e2e exclude a transition guard with no screen of its own; proven by tests/Unit/Lifecycle/MeetingTransitionGuardTest.php (testOpenAllowedWhenQuorumMet: the open transition is allowed) (phpunit)

- **GIVEN** a legislative meeting is in "scheduled" state with 25 of 20 required present
- **WHEN** the user triggers action "open"
- **THEN** the meeting transitions to "opened"

#### Scenario: REQ-MQR-002-S3 — Quorum not enforced for operations domain

@e2e exclude a transition guard with no screen of its own; proven by tests/Unit/Lifecycle/MeetingTransitionGuardTest.php (testOpenAllowedWhenNoQuorumRequired: a meeting with no quorum rule is allowed to open whatever the attendance) (phpunit)

- **GIVEN** an operations meeting is in "scheduled" state with 2 of 5 members present
- **WHEN** the user triggers action "open"
- **THEN** the meeting transitions to "opened" regardless of attendance

### Requirement: REQ-MQR-003 — Quorum status in meeting response

The system SHALL include quorum status in the GET `/api/meetings/{id}` response as a computed field:
```json
{
  "quorum": {
    "quorumRequired": 20,
    "attendeeCount": 25,
    "quorumMet": true,
    "quorumRule": "fixed:20"
  }
}
```

#### Scenario: REQ-MQR-003-S1 — Quorum status returned

@e2e exclude not built: the meeting response carries the materialised quorumWith, quorumRequired and quorumPercentage fields, not a computed quorum object with quorumRule; no honest test exists until the object is built
- **GIVEN** a meeting for a body with quorumRule "fixed:20" has 25 present attendees
- **WHEN** the user sends GET `/api/meetings/abc-123`
- **THEN** the response includes `quorum: { quorumRequired: 20, attendeeCount: 25, quorumMet: true, quorumRule: "fixed:20" }`

#### Scenario: REQ-MQR-003-S2 — Quorum null when no rule defined

@e2e exclude not built: there is no computed quorum object on the meeting response, so a null quorum cannot be asserted; a meeting with no rule reports quorumWith true (see REQ-MQR-002-S3)
- **GIVEN** a meeting for a body with no quorumRule (operations domain)
- **WHEN** the user sends GET `/api/meetings/abc-123`
- **THEN** the response includes `quorum: null`

### Requirement: REQ-MQR-004 — Quorum status indicator in UI

The system SHALL display a quorum status indicator on the meeting detail page. The indicator SHALL show the current attendance count, the required count, and a visual indicator (green if met, red if not met).

#### Scenario: REQ-MQR-004-S1 — Quorum met indicator

@e2e exclude not built: the meeting detail page has no quorum indicator (quorum appears only in the governance health widget and process templates); needs the indicator before a Playwright test can prove it
- **GIVEN** a meeting has 25 present out of 20 required
- **WHEN** the detail page renders
- **THEN** the quorum indicator shows "25/20" with a green status icon

#### Scenario: REQ-MQR-004-S2 — Quorum not met indicator

@e2e exclude not built: the meeting detail page has no quorum indicator (quorum appears only in the governance health widget and process templates); needs the indicator before a Playwright test can prove it
- **GIVEN** a meeting has 15 present out of 20 required
- **WHEN** the detail page renders
- **THEN** the quorum indicator shows "15/20" with a red status icon

### Requirement: REQ-MQR-005 — Chair quorum override

The system SHALL allow the meeting chair to override a quorum failure when the governance body's statutes or law permit it. The override SHALL require a reason text and SHALL be recorded in the audit trail.

#### Scenario: REQ-MQR-005-S1 — Override with reason

@e2e exclude not built: MeetingTransitionGuard has no override flag or reason and nothing records one in the audit trail; needs the override before a test can prove it
- **GIVEN** a legislative meeting has 18 of 20 required present and quorum check fails
- **WHEN** the chair triggers "open" with override flag and reason "Tweede vergadering conform Gemeentewet Art. 20 lid 3"
- **THEN** the meeting transitions to "opened"
- **AND** the audit trail records the override with the provided reason
