---
status: done
---

# quorum-schema-declaration Specification

## Purpose
Declares the OpenRegister aggregations and calculations on the Meeting schema that compute meeting quorum directly from related Participant objects. It defines totalParticipantCount and presentParticipantCount aggregations and derives a guarded quorumPercentage and a quorumWith boolean, so quorum status is computed by the data model rather than ad-hoc application code.

## Requirements

### Requirement: REQ-QSC-1 — Meeting schema declares totalParticipantCount aggregation

The Meeting schema in `lib/Settings/decidesk_register.json` MUST declare an `x-openregister-aggregations.totalParticipantCount` entry that counts Participant objects related to the Meeting via `governanceBody == @self.governanceBody`.

#### Scenario: totalParticipantCount aggregation present
- **GIVEN** the imported Meeting schema
- **WHEN** inspecting `Meeting.configuration.x-openregister-aggregations.totalParticipantCount`
- **THEN** the entry MUST exist with `metric: "count"`, `schema: "Participant"`, and a filter referencing `@self.governanceBody`
@e2e exclude a register declaration with no screen; proven by tests/Unit/Settings/QuorumSchemaDeclarationRegisterTest.php (testTotalParticipantCountCountsTheBodysParticipants) (phpunit)

### Requirement: REQ-QSC-2 — Meeting schema declares presentParticipantCount aggregation

The Meeting schema MUST declare an `x-openregister-aggregations.presentParticipantCount` entry that counts Participant objects related to the Meeting where `attendanceStatus == "present"`.

#### Scenario: presentParticipantCount aggregation present
- **GIVEN** the imported Meeting schema
- **WHEN** inspecting `Meeting.configuration.x-openregister-aggregations.presentParticipantCount`
- **THEN** the entry MUST exist with `metric: "count"`, `schema: "Participant"`, and a filter combining `@self.governanceBody` and `attendanceStatus == "present"`
@e2e exclude a register declaration with no screen; proven by tests/Unit/Settings/QuorumSchemaDeclarationRegisterTest.php (testPresentParticipantCountAlsoFiltersOnPresence) (phpunit)

### Requirement: REQ-QSC-3 — Meeting schema declares quorumPercentage calculation

The Meeting schema MUST declare an `x-openregister-calculations.quorumPercentage` entry of type number that evaluates to `(presentParticipantCount / totalParticipantCount) * 100` when `totalParticipantCount > 0`, and `null` otherwise (the declared property is `nullable`): a meeting nobody was registered for has no quorum percentage, so the governance-health chart leaves it out instead of plotting 0 (dashboard, Scenario: Insufficient data state; changed 13 Dec 2026 from `0`).

#### Scenario: quorumPercentage calculation present and guarded
- **GIVEN** the imported Meeting schema
- **WHEN** inspecting `Meeting.configuration.x-openregister-calculations.quorumPercentage`
- **THEN** the calculation MUST declare `type: "number"` and guard against zero-division by emitting `null` when `totalParticipantCount` is `0`
@e2e exclude a register declaration with no screen; proven by tests/Unit/Settings/QuorumSchemaDeclarationRegisterTest.php (testQuorumPercentageIsANumberGuardedAgainstZeroParticipants: type number, computed only above zero participants, null otherwise) (phpunit)

### Requirement: REQ-QSC-4 — Meeting schema declares quorumWith calculation

The Meeting schema MUST declare an `x-openregister-calculations.quorumWith` entry of type boolean that evaluates to `true` when `quorumRequired === null OR presentParticipantCount >= quorumRequired`, and `false` otherwise.

#### Scenario: quorumWith boolean present
@e2e exclude a register declaration with no screen; proven by tests/Unit/Settings/QuorumSchemaDeclarationRegisterTest.php (testQuorumWithIsABooleanTrueWhenNoQuorumIsRequiredOrPresenceReachesIt) (phpunit)

- **GIVEN** the imported Meeting schema
- **WHEN** inspecting `Meeting.configuration.x-openregister-calculations.quorumWith`
- **THEN** the calculation MUST declare `type: "boolean"` and reflect the documented expression
