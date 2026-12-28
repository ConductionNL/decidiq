# A round without presets counts a recused member out

## Why

REQ-COIR-002 says a round leaves a recused member out of its eligible count. Since #3457 that holds for a round with preset participants. A round without presets falls back to the body's current members, and that count still included a member recused on the matter, so an absolute majority was measured against one voter too many.

## What changes

- When a round names no preset participants, its electorate is the body's current members without those recused on the round's motion or amendment.
- A failure to read the declarations stops the round from opening, as on the preset path.

## Impact

`MeetingRuleSource::eligibleVoters`, `VotingGroupResolver::recusedOf` (new), `VotingRoundWriter::recusedOf` (new) and `VotingRoundOpener::saveRound`. No schema or API change.
