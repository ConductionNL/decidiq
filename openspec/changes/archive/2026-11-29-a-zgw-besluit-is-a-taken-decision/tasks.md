# Tasks: a-zgw-besluit-is-a-taken-decision

## 1. Vocabulary and schema

- [x] 1.1 `zgw-besluit` in `DecisionTypeRegistryInterface::DEFAULT_TYPES` (fresh installs)
- [x] 1.2 Repair step `AddDecisionTypesSinceSeed` adds `zgw-besluit` once to a stored vocabulary, with a marker so an administrator's later removal sticks; registered in `<post-migration>` and `<install>` after `SeedDecisionTypes`
  - Test: `tests/Unit/Repair/AddDecisionTypesSinceSeedTest.php`
- [x] 1.3 `besluittype` on `Decision` in `register.d/147-decision-carries-the-besluittype.json`
  - Test: `tests/Unit/Service/DecisionCarriesBrcFieldsTest.php` asserts it on the merged register

## 2. The seam carries the record

- [x] 2.1 `DecisionRequestedListener` forwards the payload's `record` block
  - Test: `DecisionRequestedListenerTest::testHandleForwardsTheRecordBlock`
- [x] 2.2 `createDecision()` writes the record's BRC fields and the `decided` lifecycle; a record without `decisionDate` is refused
  - Test: `DecisionIntegrationServiceTest::testCreateDecisionWritesARecordAsATakenDecision`, `testCreateDecisionRefusesARecordWithoutItsDate`, `testCreateDecisionKeepsUnknownRecordKeysOut`
