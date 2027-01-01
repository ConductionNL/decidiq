# notubiz-ibabs-griffie-koppeling Specification

## Purpose


Councils keep working in NOTUBIZ or iBabs while decidiq runs next to them as the open layer. The connection to those systems (clients, credentials, polling, write-back) is integriq's: `NotuBizConnectorService`, `IBabsConnectorService` and `RISPollJob` (ADR-019, integration layer). This capability is what decidiq itself owns: it records which external record a decidiq object is bound to, it keeps the conflicts a sync finds when both sides changed the same field, and it lets the griffie resolve them.

Rescoped 29 Nov 2026 (coordinator decision, option (a)): the earlier requirements REQ-NIK-001 to REQ-NIK-003 (full import, incremental pull, push-back) and REQ-NIK-010 (sync dashboard and alerting) are integriq's and are not specified here. REQ-NIK-005 to REQ-NIK-009 (fraction roles, voting, motions and questions, attendance, papers) are already decidiq capabilities (`Membership.faction` and posts, voting rounds, motions, `MeetingAttendance`, papers) that an import fills; they add no requirement of their own. The earlier text stays in git history.

## Requirements


### Requirement: REQ-NIK-011: A decidiq object records the external record it is bound to

An `ExternalIdentifier` MUST bind one decidiq object (`localObjectType`, `localObjectId`) to one record in one provider (`provider` is `notubiz` or `ibabs`, `externalId`), with the times it was last synced, last changed locally and last changed externally. Only the secretariat (griffie) and admins read and write bindings.

#### Scenario: A meeting imported from NOTUBIZ carries its binding
- **GIVEN** integriq imported NOTUBIZ meeting `nb-4411` as decidiq meeting M
- **WHEN** the griffier looks up the binding of M
- **THEN** one `ExternalIdentifier` names `localObjectType: meeting`, `localObjectId: M`, `provider: notubiz`, `externalId: nb-4411` and its `lastSyncedAt`
@e2e exclude a register binding with no screen; proven by tests/Unit/Settings/SyncBindingsRegisterTest.php (testTheBindingAndTheConflictCarryTheirFields: localObjectType, localObjectId, provider notubiz|ibabs, externalId required, lastSyncedAt a date-time) (phpunit)

#### Scenario: A council member does not see bindings
- **GIVEN** a council member who is not in the secretariat
- **WHEN** they list external identifiers
- **THEN** none are returned
@e2e exclude an RBAC rule with no screen; proven by tests/Unit/Settings/SyncBindingsRegisterTest.php (testBothSchemasAreDeclaredAndListed: external-identifier reads only for the secretariat and admin groups, OpenRegister RBAC returns nothing to anyone else) (phpunit)

### Requirement: REQ-NIK-004: Conflict detection for simultaneous edits

When a sync finds the same field changed in decidiq and in the provider since the binding's `lastSyncedAt`, decidiq MUST keep one open `SyncConflict` for that binding and field, with both values, who changed each and when. Nothing is merged automatically (design D2). The griffie resolves the conflict by keeping the decidiq value, taking the external value or entering a merged value; the choice, who made it and when are recorded on the conflict and the binding's `lastSyncedAt` moves to the resolution time. Sending the chosen value back to the provider is integriq's.

#### Scenario: Simultaneous meeting location edit
@e2e tests/e2e/sync-conflicts.spec.ts
- **GIVEN** a meeting with `lastSyncedAt: 10:00`
- **GIVEN** at 10:30, a griffier changes location to "Burgerzaal" in NOTUBIZ
- **GIVEN** at 10:35, a decidiq user changes location to "Raadszaal" in decidiq
- **WHEN** the 10:45 sync reports the field
- **THEN** a SyncConflict MUST exist with `status: open`, field `location`, local value "Raadszaal", external value "Burgerzaal", and who changed each and when

#### Scenario: The same conflict reported twice
@e2e tests/e2e/sync-conflicts.spec.ts
- **GIVEN** an open SyncConflict for the meeting's `location`
- **WHEN** the next sync reports `location` again with external value "Trouwzaal"
- **THEN** the open conflict MUST show "Trouwzaal" as the external value and no second open conflict exists for that field

#### Scenario: Manual conflict resolution
@e2e tests/e2e/sync-conflicts.spec.ts
- **GIVEN** a SyncConflict with `status: open`
- **WHEN** a griffier opens it and chooses Take external value
- **THEN** the meeting's location MUST be "Burgerzaal", the conflict MUST read `status: resolved-external` with `resolvedBy` and `resolvedAt`, and it can not be resolved again

#### Scenario: Merged resolution needs a value
@e2e tests/e2e/sync-conflicts.spec.ts
- **GIVEN** a SyncConflict with `status: open`
- **WHEN** a griffier chooses Merge without entering a value
- **THEN** the resolution MUST be refused and the conflict stays open

#### Scenario: Conflict escalation alert
- **GIVEN** a SyncConflict remains `open` for more than 7 days
- **WHEN** the daily check runs
- **THEN** a notification MUST be sent to the secretariat and the admins, once for that conflict
@e2e exclude a daily sweep with no screen of its own; proven by tests/Unit/Service/SyncConflictEscalationTest.php (testAConflictOpenForMoreThanSevenDaysRemindsEachRecipientOnce: the secretariat member and the admin are notified, escalatedAt is stamped; testTheNextSweepDoesNotRemindAgain: once per conflict) (phpunit)
