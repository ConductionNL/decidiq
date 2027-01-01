# Members open written rounds

## Why

A small body decides between meetings: a request comes in by mail, a member turns it into a decision and asks everyone, themselves included, to confirm it in writing. Today only the chair, vice-chair and secretary may open a written round; an ordinary member gets 403. A member's decision also starts in `draft`, and a non-admin cannot move it to `proposed`, so it cannot be put in writing at all. While a round is open, the decision page says "What now? Bring it to a meeting", which tells members the opposite of what is happening.

Source: ConductionNL/decidiq#3649, under epic ConductionNL/decidiq#3642. Found in a live test at 8364759.

## What changes

- A body chooses who may open a written round with the setting `writtenRoundOpeners`: `presiding` (the default: chair, vice-chair and secretary, as today) or `members` (any active member with a Nextcloud account).
- Creating a decision or opening a round is not an answer. The opener is in the electorate, is notified and answers like everyone else. This is today's behaviour, now pinned by a requirement and a regression test.
- The creator of a decision in `draft` puts it in writing in one step: the decision moves to `proposed` and the round opens in the same action.
- During an open round the decision page tells the member that the decision is being decided in writing, shows their own answer state and the deadline.

## Impact

- Capability `written-resolution`: REQ-WRS-001 modified (names the setting and the draft step), new REQ-WRS-007.
- Capability `generic-body-configuration`: new requirement for `writtenRoundOpeners`.
- Register: `writtenRoundOpeners` on BodyGovernanceConfiguration; Decision `update` authorization lets the creator change their own decision while it is `draft` or `proposed`.
- `WrittenRoundOpener` reads the setting server-side; `PRESIDING_ROLES` and `canPutInWriting` in `src/utils/writtenRound.js` and `WrittenResolutionTab.canOpen` follow it.
- Board DcWrittenDecision: "Submitted by", the opener's own pending answer and the written-round next-step text.
- Depends on #3650 (a closing round decides its decision) for the Playwright end state, and on #3648 ("Add Decision" for a member). Members need a linked Nextcloud account to be in the electorate; #3652 adds the UI for that.
- The refusal for members without a Nextcloud account (REQ-WRS-001) stays.
