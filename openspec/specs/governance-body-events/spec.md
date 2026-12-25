# governance-body-events Specification

## Purpose
An in-process command seam that lets another installed fleet app ask decidiq to
raise a `GovernanceBody` with its roster, and read back the id decidiq gave it.
Per ADR-041 a cross-app command travels as a typed event, not as REST.

## Requirements

### Requirement: REQ-GBE-001 A governance body carries where it came from

`GovernanceBody` SHALL carry `sourceApp` and `externalReference`. Together they
identify the originating record in the producing app, and they are the key the
seam resolves on so a repeated command updates one body rather than minting a
second.

#### Scenario: The pair is additive

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/GovernanceBodyProvenanceRegisterTest.php (testThePairIsAdditive: both fields optional with no default, required list unchanged) (phpunit)


- **GIVEN** the register fragment
- **WHEN** the register imports
- **THEN** `GovernanceBody` has `sourceApp` and `externalReference`
- **AND** its `required` list is unchanged, so every stored body stays valid
- **AND** a body created through the existing UI leaves both empty

### Requirement: REQ-GBE-002 The seam is a typed event, dispatched and answered in process

Decidiq SHALL register a listener for `GovernanceBodyRequestedEvent`. The
listener SHALL write the resolved id, the created flag and the handled flag onto
the dispatched instance, so a producer reads the result immediately after
dispatch.

#### Scenario: A request raises a body and answers with its id

@e2e exclude a typed in-process command with no screen; proven by tests/Unit/Service/GovernanceBodyCommandServiceTest.php (testCommandRaisesBodyAndReportsId: one body with the mapped fields) and tests/Unit/Listener/GovernanceBodyRequestedListenerTest.php (testHandledCommandWritesResultSlotsAndAnnounces: handled, created, governanceBodyId) (phpunit)

- **GIVEN** an installed decidiq and no body for `(dossiq, cmte-1)`
- **WHEN** a producer dispatches `GovernanceBodyRequestedEvent` for it
- **THEN** a `GovernanceBody` exists with the mapped fields
- **AND** the event reports `handled = true`, `created = true`, and a non-empty
  `governanceBodyId`

#### Scenario: A failure leaves the event unhandled and throws nothing

@e2e exclude an event listener failure path; proven by tests/Unit/Listener/GovernanceBodyRequestedListenerTest.php (testFailureLeavesEventUnhandledAndThrowsNothing) (phpunit)

- **GIVEN** OpenRegister rejects the write
- **WHEN** the event is dispatched
- **THEN** `handled` is false and `governanceBodyId` is empty
- **AND** no exception escapes the dispatcher, so an unrelated listener still runs

### Requirement: REQ-GBE-003 A repeated command updates, it does not duplicate

The service SHALL resolve an existing body by `(sourceApp, externalReference)`
before writing. A second command carrying the same pair SHALL update that body
and SHALL NOT create another. The same rule applies to each roster member: a
`Person` resolves by `nextcloudUserId` and a `Membership` by its
`(person, governanceBody)` pair.

#### Scenario: Dispatching the same command twice creates one body

@e2e exclude a typed in-process command with no screen; proven by tests/Unit/Service/GovernanceBodyCommandServiceTest.php (testSecondIdenticalCommandCreatesOneBody: one body, same id, created false on the second run) (phpunit)

- **GIVEN** a command for `(dossiq, cmte-1)` that has already been handled
- **WHEN** the identical command is dispatched again
- **THEN** exactly one `GovernanceBody` exists for that pair
- **AND** the event reports `created = false` with the same id as the first run

#### Scenario: Dispatching the same command twice creates one seat per member

@e2e exclude a typed in-process command with no screen; proven by tests/Unit/Service/GovernanceBodyCommandServiceTest.php (testSecondIdenticalCommandCreatesOneSeatPerMember: three roster members, three persons and three memberships after two identical commands) (phpunit)

- **GIVEN** a command whose roster names `alice` as chair, already handled
- **WHEN** the identical command is dispatched again
- **THEN** exactly one `Person` exists with `nextcloudUserId = alice`
- **AND** exactly one `Membership` links that person to that body

#### Scenario: A changed role updates the seat rather than adding one

@e2e exclude a typed in-process command with no screen; proven by tests/Unit/Service/GovernanceBodyCommandServiceTest.php (testChangedRoleUpdatesTheSeat: three memberships after both commands, alice's one reads chair) (phpunit)

- **GIVEN** a handled command naming `alice` as `member`
- **WHEN** a command with the same `externalReference` names `alice` as `chair`
- **THEN** her single membership reads `chair`

### Requirement: REQ-GBE-004 The body is written before its roster

The service SHALL persist the `GovernanceBody` and obtain its id BEFORE writing
any `Membership`. A membership SHALL never be written against an unsaved body.

#### Scenario: A crash mid-fan-out leaves a completable body

@e2e exclude a typed in-process command with no screen; proven by tests/Unit/Service/GovernanceBodyCommandServiceTest.php (testCrashMidRosterLeavesACompletableBody) (phpunit)

- **GIVEN** a roster of three where the second membership write fails
- **WHEN** the command is dispatched
- **THEN** the body exists with the first membership
- **AND** re-dispatching the command completes the roster without duplicating
  the first

### Requirement: REQ-GBE-005 `active` is never defaulted silently

`active` decides whether a body may be assigned new work, and the consuming app
throws on it. The service SHALL require the command to state it, and SHALL
refuse a command that omits it rather than assuming `true`.

#### Scenario: An omitted active is refused

@e2e exclude a command seam with no screen; proven by tests/Unit/Service/GovernanceBodyCommandServiceTest.php (testOmittedActiveIsRefused) (phpunit)

- **WHEN** a command is dispatched with no `active`
- **THEN** the seam refuses it, no body is written, and `handled` is false

#### Scenario: An archived committee stays archived across a re-run

@e2e exclude a typed in-process command with no screen; proven by tests/Unit/Service/GovernanceBodyCommandServiceTest.php (testArchivedBodyStaysArchivedAcrossRerun) (phpunit)

- **GIVEN** a handled command that set `active = false`
- **WHEN** the identical command is dispatched again
- **THEN** the body still reads `active = false`

### Requirement: REQ-GBE-006 The producer learns the outcome by correlation

After a successful command the listener SHALL dispatch
`GovernanceBodyCreatedEvent` carrying the `correlationId` from the request, the
resulting `governanceBodyId`, and whether the body was created or matched.

#### Scenario: The conclusion echoes the correlation

@e2e exclude a typed in-process command with no screen; proven by tests/Unit/Listener/GovernanceBodyRequestedListenerTest.php (testHandledCommandWritesResultSlotsAndAnnounces: GovernanceBodyCreatedEvent with corr-1 and the same id) (phpunit)

- **GIVEN** a command carrying `correlationId = abc`
- **WHEN** it is handled
- **THEN** a `GovernanceBodyCreatedEvent` is dispatched with `correlationId =
  abc` and the same id the request reports

### Requirement: REQ-GBE-007 A consumer reads its governance body back through a typed event

Decidiq SHALL answer a `GovernanceBodyStateRequestedEvent` in process through
`GovernanceBodyStateRequestedListener`, so a consumer app reads the committee it
raised (its `active` flag, quorum, jurisdiction and roster) without reading
decidiq's register (ADR-022/066). The consumer names the body by the
`governanceBodyId` decidiq returned, or by (`sourceApp`, `externalReference`).
Only a body whose `sourceApp` is the asking app SHALL be returned. The read
runs as the acting user, so OpenRegister RBAC decides what comes back. The
answer has two separate slots: `isHandled()` false means decidiq could not
answer (absent, or the read failed) and the consumer uses its own copy;
handled without `isFound()` means decidiq holds no such body for that consumer.
The listener SHALL NOT throw.

#### Scenario: A consumer reads its committee with the roster

- **GIVEN** dossiq raised committee `cmte-1` with `active = true`, quorum 3,
  a chair and an external secretary
- **WHEN** dossiq dispatches `GovernanceBodyStateRequestedEvent('dossiq', 'cmte-1')`
- **THEN** the event is handled and found, and the body carries `active`,
  `quorum`, `jurisdiction` and two members with their `uid`, `role` and
  `external` flag
@e2e exclude In-process event seam with no UI surface; asserted by GovernanceBodyQueryServiceTest against rows written by the real command service.

#### Scenario: An archived committee reads as inactive

- **GIVEN** a body raised with `active = false`
- **WHEN** the consumer reads it by its `governanceBodyId`
- **THEN** the body carries `active = false`
@e2e exclude In-process event seam; asserted by GovernanceBodyQueryServiceTest.

#### Scenario: Another app's body is not returned

- **GIVEN** a body raised by `pipelinq`
- **WHEN** dossiq reads it by its id or by the same reference
- **THEN** the event is handled and not found
@e2e exclude In-process event seam; asserted by GovernanceBodyQueryServiceTest.

#### Scenario: A failed read leaves the event unhandled

- **GIVEN** OpenRegister throws during the read
- **WHEN** the event is dispatched
- **THEN** the event is not handled, nothing is thrown, and an error is logged
@e2e exclude Failure path of an in-process seam; asserted by GovernanceBodyStateRequestedListenerTest.
