## MODIFIED Requirements

### Requirement: REQ-VCT-001 Participant casts a vote in an open VotingRound
The app SHALL allow any active Participant to cast a vote (for, against, or abstain) in an open VotingRound. An active Participant is a participant row of the meeting's body, or a member of that body with an active membership and a Nextcloud account (REQ-GBD-014). The caster is the signed-in user's row in the round's meeting: a member who already has a participant row votes under that row. Each Participant may cast exactly one vote per VotingRound. Duplicate submissions overwrite the previous vote.

#### Scenario: Participant casts a vote
@e2e tests/e2e/vote-casting.spec.ts
- **GIVEN** an open VotingRound with `votingMethod: "for-against-abstain"`
- **WHEN** an active Participant clicks "Voor", "Tegen", or "Onthouding"
- **THEN** `VotingService::castVote()` creates a Vote object with `value`, `castAt` = now, `isProxy: false`, linked to the VotingRound and the Participant via OpenRegister relations

#### Scenario: Participant changes their vote before the round closes
@e2e tests/e2e/vote-casting.spec.ts
- **GIVEN** a Participant who has already voted "Tegen" in an open VotingRound
- **WHEN** the Participant clicks "Voor" before the round is closed
- **THEN** `VotingService::castVote()` finds the existing Vote for that Participant and updates `value` to "for" and `castAt` to now

#### Scenario: Vote is rejected after round closes
@e2e exclude a server-side refusal with no screen of its own; proven by tests/Unit/Service/VoteCastGuardTest.php::testAVoteOnAClosedRoundIsAnswered400WithTheTranslatedRefusal (phpunit: the cast path answers 400 with the catalogue's "The voting round is closed.", read in Dutch as "De stemronde is gesloten.", and nothing is saved)
- **GIVEN** a VotingRound with `closedAt` set in the past
- **WHEN** a Participant attempts to cast a vote
- **THEN** the system returns a `400 Bad Request` with the message "The voting round is closed." in the reader's language (in Dutch: "De stemronde is gesloten.") and the vote is not recorded

#### Scenario: A member without a participant row casts a vote
@e2e exclude a server-side resolution with no screen of its own; proven by tests/Unit/Service/VotingServiceCasterTest.php::testTheRowInTheRoundsMeetingWins, tests/Unit/Service/VoteCastGuardTest.php::testTheCallerVotesUnderTheirRowInTheMeeting and tests/Unit/Service/ParticipantResolverMembershipTest.php::testAMembershipsOnlyBodyHasItsMembersAsElectorate (phpunit: the member's active membership gives them a row in the meeting, the cast endpoint takes that row, and a member with a participant row keeps it)
- **GIVEN** an open VotingRound in a meeting of a body whose member has an active membership with a Nextcloud account and no participant row
- **WHEN** that member casts "Voor"
- **THEN** the vote is recorded under the row their membership gives them, and the round counts it
