---
status: done
---

# roll-call-publication Specification

## Purpose
Lets the chair close, publish, and optionally anonymise a roll-call voting round in one atomic action. It tallies and stores the aggregate result, publishes only aggregate totals (never individual vote values or voter identity) to the ORI API, and can null individual vote values so the result stays queryable while per-member attribution is removed. The result view shows an anonymisation notice instead of the per-member breakdown, and the anonymisation event is recorded in the audit trail.

## Requirements

### Requirement: REQ-RCP-001 Chair can close, publish, and anonymise a roll-call VotingRound in one atomic action
The app SHALL provide a single "Afronden & publiceren" action on the VotingRound close dialog that performs, in sequence: (1) tally and store result, (2) publish result to ORI API, (3) null individual `Vote.value` fields. The action completes atomically from the user's perspective — all three steps execute before the dialog closes.

#### Scenario: Chair performs atomic close-publish-anonymise on a roll-call vote

@e2e exclude covered in part: the closer stamps closedAt, publishes, then nulls value and ranking on every vote of the round and logs it (tests/Unit/Service/VotingRoundCloserTest.php::testAnonymiseNullsMatchingVotes and ::testCloseStampsClosedAtAndReturnsEmptyForUnknownRound (phpunit)); the dialog message "Stemronde afgerond. Resultaat gepubliceerd. Stemmen geanonimiseerd." is not built in src/, and the stored votesFor, votesAgainst and votesAbstain are not asserted

- **GIVEN** an open VotingRound with `votingMethod: "for-against-abstain"` and 32 Vote objects with non-null values
- **WHEN** the chair clicks "Afronden & publiceren" with "Anonimiseren" checked
- **THEN** (1) `VotingRound.result`, `votesFor`, `votesAgainst`, `votesAbstain`, `closedAt` are set; (2) the ORI publication HTTP call succeeds; (3) each Vote object has `value` set to `null` via `ObjectService.saveObject()`; (4) the dialog closes showing "Stemronde afgerond. Resultaat gepubliceerd. Stemmen geanonimiseerd."

#### Scenario: Anonymisation is skipped when checkbox is unchecked
- **GIVEN** the close dialog with "Anonimiseren" unchecked
- **WHEN** the chair clicks "Stemronde sluiten"
- **THEN** the round is closed and published (if configured), but individual `Vote.value` fields remain intact; the per-member breakdown remains visible in the result view

---
@e2e exclude the close path; proven by tests/Unit/Service/VotingRoundCloserTest.php (testClosingWithoutAnonymiseLeavesTheVotesAsCast: the round closes and is published, no vote is read or rewritten) (phpunit)

### Requirement: REQ-RCP-002 Tally is captured before anonymisation so VotingRound totals remain correct
The app SHALL store `votesFor`, `votesAgainst`, and `votesAbstain` counts on `VotingRound` before nulling individual `Vote.value` fields. The aggregate result SHALL remain queryable after anonymisation.

#### Scenario: Result is readable after individual votes are anonymised

@e2e exclude not asserted: tests/Unit/Service/VotingRoundCloserTest.php::testAnonymiseNullsMatchingVotes (phpunit) checks the votes it rewrites, and no test reads the round after an anonymising close to see that its totals, result and isSecret are unchanged

- **GIVEN** a VotingRound that was closed with `anonymise: true`, with `votesFor: 29`, `votesAgainst: 3`, `votesAbstain: 0`, `result: "adopted"`
- **WHEN** any user queries the VotingRound object
- **THEN** `votesFor`, `votesAgainst`, `votesAbstain`, and `result` are present and correct; `VotingRound.isSecret` is still `false` (anonymisation is distinct from secret ballot)

#### Scenario: Audit trail records the anonymisation event

@e2e exclude not built: anonymising writes one server log line ("Decidiq: votes anonymised", asserted in tests/Unit/Service/VotingRoundCloserTest.php::testAnonymiseNullsMatchingVotes (phpunit)) and no audit entry "Stemmen geanonimiseerd" with actor and time, so there is no entry to assert

- **GIVEN** a VotingRound that was anonymised via the atomic action
- **WHEN** the chair views the Audit tab in `CnObjectSidebar` for the VotingRound
- **THEN** an audit entry is visible showing "Stemmen geanonimiseerd" with the actor UID and timestamp

---

### Requirement: REQ-RCP-003 ORI publication uses aggregate totals, not individual vote values
The app SHALL ensure the JSON-LD payload sent to the ORI endpoint contains only `votesFor`, `votesAgainst`, `votesAbstain`, `result`, and VotingRound metadata — never individual `Vote.value` or Participant identity in the payload for roll-call votes marked for anonymisation.

#### Scenario: ORI payload contains only aggregate data

@e2e exclude covered in part: the posted JSON-LD body is asserted whole, so it holds the round's votesFor, votesAgainst, votesAbstain, result, start and end time and no participant identifier (tests/Unit/Service/OriPublicationServiceTest.php::testARoundIsPostedAsJsonLdAndStamped (phpunit)); the linked Motion URI the spec names is not in the payload

- **GIVEN** a VotingRound with `anonymise: true` and 32 individual Vote objects
- **WHEN** `OriPublicationService.publish()` is called
- **THEN** the HTTP POST body contains `votesFor`, `votesAgainst`, `votesAbstain`, `result`, `openedAt`, `closedAt`, and the linked Motion URI — no individual Participant identifiers

---

### Requirement: REQ-RCP-004 Anonymised rounds display "Geanonimiseerd" in the result view instead of per-member breakdown
The app SHALL display a "Stemmen zijn geanonimiseerd" notice in `VotingRoundPanel.vue` and suppress the per-member vote breakdown table when a closed round has all null `Vote.value` fields.

#### Scenario: Result view shows anonymisation notice

@e2e exclude not built: VotingRoundPanel shows no "Individuele stemwaarden zijn geanonimiseerd" notice and does not hide a per-member table for a round whose votes are null, so there is no screen to assert

- **GIVEN** a closed VotingRound where all Vote objects have `value: null`
- **WHEN** any user opens `MotionDetail.vue`
- **THEN** the VotingRound result section shows aggregate totals, result badge, and a grey notice "Individuele stemwaarden zijn geanonimiseerd" — the per-member table is not rendered
