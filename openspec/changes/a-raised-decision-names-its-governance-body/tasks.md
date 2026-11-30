# Tasks: a-raised-decision-names-its-governance-body

## 1. Schema

- [x] 1.1 `governanceBody` on `Decision` in `register.d/149-a-raised-decision-names-its-governance-body.json`
  - Test: `tests/Unit/Service/DecisionCarriesBrcFieldsTest.php` asserts it on the merged register

## 2. The seam carries the body

- [x] 2.1 `DecisionRequestedListener` forwards the payload's `governanceBody`
  - Test: `DecisionRequestedListenerTest::testHandleForwardsTheGovernanceBody`
- [x] 2.2 `createDecision()` writes a non-empty `governanceBody`
  - Test: `DecisionIntegrationServiceTest::testCreateDecisionWritesTheGovernanceBody`, `testCreateDecisionLeavesAnEmptyGovernanceBodyOut`

## 3. The refusal names the missing body

- [x] 3.1 A transition refused in the `restricted` domain on a decision without a body says the body is missing
  - Test: `DecisionLifecycleServiceTest::testDecideWithoutGovernanceBodyNamesTheMissingBody`, `DomainRefusalSentenceTest`
