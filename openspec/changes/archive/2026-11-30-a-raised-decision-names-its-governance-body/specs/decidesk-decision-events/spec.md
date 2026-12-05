# Spec Delta: decidesk-decision-events — a raised decision names its governance body

## ADDED Requirements

### Requirement: REQ-DDE-009 — A raised decision carries the governance body that decides it

A `DecisionRequestedEvent` payload MAY carry `governanceBody`, the id of a `governance-body`. The listener SHALL forward it to `createDecision()`, and the service SHALL write it onto the new decision's `governanceBody` when it is a non-empty string, so the decision's domain resolves from that body. A raise without one SHALL keep the fail-closed `restricted` domain. A transition refused in that domain on a decision that names no governance body SHALL say that the decision names no governance body and that the raising app has to name it.

#### Scenario: A gate approval names its body

@e2e exclude cross-app event contract with no UI flow: covered by PHPUnit (DecisionIntegrationServiceTest::testCreateDecisionWritesTheGovernanceBody, DecisionRequestedListenerTest::testHandleForwardsTheGovernanceBody) and dossiq's decision-outcomes-on-the-case e2e
- GIVEN dossiq raises an approval with governanceBody `b-ops`, a body in the `operations` domain
- WHEN decidiq handles the event
- THEN the decision is created with `governanceBody` `b-ops`
- AND its domain resolves to `operations`

#### Scenario: A raise without a body stays fail-closed and says why

@e2e exclude refusal contract: covered by PHPUnit (DecisionLifecycleServiceTest::testDecideWithoutGovernanceBodyNamesTheMissingBody)
- GIVEN a decision that names no governance body
- WHEN someone decides it
- THEN the transition is refused in the `restricted` domain
- AND the message says the decision names no governance body
