## ADDED Requirements

### Requirement: REQ-COIR-002a A round without presets counts a recused member out

When a voting round names no preset participants, its eligible voters SHALL be the body's current members without those with an active recusal on the round's motion or amendment (REQ-COIR-002).

#### Scenario: A round without presets leaves out a recused member
@e2e exclude The round opener's electorate count, not a screen; proven by tests/Unit/Service/MeetingRuleSourceTest.php (testARoundWithoutPresetsLeavesOutARecusedMember, testTheRecusalLookupIsAskedOnlyForTheMemberFallback) and tests/Unit/Service/VotingRoundRecusalTest.php (testRecusedOfAsksTheGuardAboutTheGivenMembers) (phpunit)
- GIVEN Anna has an active recusal on motion M-12 and the round names no preset participants
- WHEN the round for M-12 opens
- THEN its eligible voters are the body's members without Anna
