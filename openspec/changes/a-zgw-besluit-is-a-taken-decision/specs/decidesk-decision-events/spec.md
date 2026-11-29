# Spec Delta: decidesk-decision-events — a ZGW besluit is a taken decision

## ADDED Requirements

### Requirement: REQ-DDE-008 — A raised decision may carry a record of a decision already taken

A `DecisionRequestedEvent` payload MAY carry a `record` block. The listener SHALL forward it to `createDecision()`. The service SHALL write from it only the known record fields (`besluittype`, `effectiveDate`, `expiryDate`, `publicationDate`, `deliveryDate`, `responsibleOrganisation`, `governingBody`, `background`), SHALL set the lifecycle of a taken decision (`decided`) instead of `draft`, and SHALL refuse a record that carries no `decisionDate`. The vocabulary SHALL hold `zgw-besluit`, seeded on install and added once on upgrade to a stored vocabulary; an administrator's later removal SHALL survive every upgrade. The besluittype reference SHALL live in `besluittype`, never in `decisionType`.

#### Scenario: The BRC writes a besluit through the seam

@e2e exclude cross-app API contract with no UI flow: covered by PHPUnit (DecisionIntegrationServiceTest::testCreateDecisionWritesARecordAsATakenDecision) and dossiq's BRC Newman collection
- GIVEN dossiq raises a decision of type `zgw-besluit` with a record carrying besluittype `https://ztc.example/besluittypen/1` and decision date 2026-11-20
- WHEN decidiq handles the event
- THEN the decision is created with lifecycle `decided`, `besluittype` holding the reference and `decisionType` holding `zgw-besluit`

#### Scenario: A record without its date is refused

@e2e exclude API refusal contract: covered by PHPUnit (testCreateDecisionRefusesARecordWithoutItsDate)
- GIVEN a record with no decision date
- WHEN decidiq handles the event
- THEN nothing is written and the event stays unhandled

#### Scenario: An upgrade adds the type once

@e2e exclude repair-step contract: covered by PHPUnit (AddDecisionTypesSinceSeedTest)
- GIVEN an instance whose stored vocabulary lacks `zgw-besluit`
- WHEN the upgrade runs
- THEN `zgw-besluit` is added
- AND when an administrator removes it and the next upgrade runs, it stays removed
