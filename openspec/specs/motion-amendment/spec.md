---
status: done
status-note: 2026-06-13 motion-amendment-v1 closed all four audit gaps — visual word-level amendment diff view (src/utils/textDiff.js + AmendmentDiffView/AmendmentDiffTab), chair-controlled amendment voting order with server-side fail-closed enforcement (VotingService::openVotingRound + MotionService::setAmendmentVotingOrder + MotionAmendmentOrderTab), configurable co-signer minimum threshold (motion_min_cosigners), and submission deadline enforcement (SubmissionDeadlineListener).
---

# Motion and Amendment Specification

## Purpose

Motions and amendments are the formal mechanisms for proposing decisions and modifying proposals before a vote. A motion is a formal proposal submitted by a member for consideration by the governing body. An amendment is a proposed modification to a pending motion. The system supports motion submission, amendment drafting, amendment voting order (amendments voted before the main motion), and the parliamentary procedure for handling competing amendments.

**Standards**: Akoma Ntoso (`bill`, `amendment`, `motion`), Schema.org (`Action`, `ReplaceAction`), OpenRaadsinformatie (`Motie`, `Amendement`)
**Feature tier**: V1
**Legal reference**: Gemeentewet 147a (right to submit motions), Reglement van Orde (rules of procedure)

## Data Model

See [ARCHITECTURE.md](../../docs/ARCHITECTURE.md) for the full Motion and Amendment entity definitions including property tables, Akoma Ntoso alignment, and OpenRaadsinformatie mapping.

## Requirements

---

### Requirement: Motion Submission

The system MUST support submitting motions with a title, body text, proposer,
co-signers, and rationale. Motions MUST follow the governing body's rules for
submission: a configurable minimum number of co-signers (app config
`decidiq`/`motion_min_cosigners`, default 0 = disabled) MUST be enforced before a
motion may leave `proposed` for `deliberating`, and when the linked meeting carries a
`submissionDeadline`, motions and amendments submitted after that deadline MUST be
rejected server-side. Motions MUST be stored as OpenRegister `decision` objects in the
`decidiq` register, with `decisionType: motion` (ADR-005).

**Feature tier**: V1

#### Scenario: Submit a motion with co-signers

@e2e exclude proven in part by tests/Unit/Service/MotionSubmissionServiceTest.php (testRequestCoSignatureNotifiesAndStoresPendingSigners: the co-signers are stored as pending and notified) (phpunit); the chair notice and the agenda placement are not asserted by any test


- GIVEN a member of a governing body with an active meeting
- WHEN they submit a motion with title "Sustainability Policy", body text with the proposal, 3 co-signers, and a rationale
- THEN the system MUST create a `decision` object with `decisionType: motion`
- AND the motion `lifecycle` MUST be set to `proposed`
- AND the chair MUST be notified of the new motion
- AND the motion MUST appear on the agenda for consideration

#### Scenario: Reject motion below minimum co-signer threshold

@e2e exclude a lifecycle guard with no screen of its own; proven by tests/Unit/Lifecycle/MotionCoSignerThresholdTest.php (testAMotionShortOfCoSignersCannotProceedToDebate: the move to deliberating is refused with the minimum, the current count and the shortfall, and nothing is saved) and tests/Unit/Service/MotionServiceCosignerThresholdTest.php (testBelowThresholdRejected) (phpunit); adding a co-signer and resubmitting is the generic co-sign action

- GIVEN a governing body requiring 2 co-signers for motions (`motion_min_cosigners` = 2)
- WHEN the chair attempts to move a motion with only 1 co-signer from `proposed` to `deliberating`
- THEN the system MUST reject the transition with a message naming the minimum co-signer requirement, the current count, and the shortfall
- AND the member MUST be able to add more co-signers and resubmit

#### Scenario: Submit a motion during a live meeting

@e2e exclude not built as written: no test submits a motion from the live meeting interface, and no real-time chair notice or defer action is asserted; no test can prove it until it is built


- GIVEN a meeting in progress
- WHEN a member submits a motion via the meeting interface
- THEN the chair MUST receive a real-time notification
- AND the chair MUST be able to add the motion to the current agenda or defer to next meeting

#### Scenario: Reject submission after the meeting deadline

@e2e exclude backend-only pre-save hook — late creation is rejected at the OpenRegister object API (HTTP 422), covered by the Newman collection and the SubmissionDeadlineListener unit tests; there is no UI surface beyond the generic save error.

- GIVEN a meeting whose `submissionDeadline` lies in the past
- WHEN a member submits a motion (or an amendment to a motion of that meeting) after the deadline
- THEN the system MUST reject the creation server-side with the message "The submission deadline for this meeting has passed; new motions and amendments can no longer be submitted."
- AND no motion or amendment object may be created

---

### Requirement: Amendment Drafting and Submission

The system MUST support creating amendments to pending motions. Amendments MUST carry
the proposed replacement text (`proposedText`) and MUST clearly show what text is
being added, removed, or modified in a visual diff view (additions in green, removals
in red, never colour-only). Multiple amendments to the same motion MUST be supported.

**Feature tier**: V1

#### Scenario: Submit an amendment to a pending motion

@e2e exclude proven in part by tests/vitest/proposalAmendments.spec.js (stores a new amendment with a reference to the proposal; lists the amendments that name the proposal) (vitest); the diff view is proven by tests/vitest/textDiff.spec.js and the amendment's own lifecycle is not asserted


- GIVEN a pending motion "Sustainability Policy" with body text
- WHEN a member submits an amendment that modifies paragraph 2
- THEN the system MUST store the amendment with a reference to the original motion
- AND a diff view MUST show the original text and proposed changes (additions in green, removals in red)
- AND the amendment MUST have its own lifecycle (`draft`, `proposed`, `deliberating`, `voting`, then `decided` with an `adopted` or `rejected` outcome)

#### Scenario: View the amendment diff against the parent motion

@e2e exclude the word-level diff is proven by tests/vitest/textDiff.spec.js and tests/vitest/textDiffGolden.spec.js (diffWords: additions and removals as segments; everything marked removed when the proposal is empty) (vitest); the tab with its green, red, underline and strike-through markers is a component the vitest environment cannot render


- GIVEN an amendment with `proposedText` linked to a parent motion
- WHEN a user opens the amendment detail page's diff tab
- THEN the system MUST render a word-level diff between the parent motion text and the proposed text
- AND additions MUST be marked in green and removals in red, with non-colour markers (underline/strike-through) for accessibility
- AND when the amendment has no `proposedText`, the amendment text itself MUST be diffed as a fallback

#### Scenario: Submit multiple amendments to the same motion

@e2e exclude proven in part by tests/vitest/proposalAmendments.spec.js (the amendments that name the proposal are listed, each stored with its own reference) (vitest); the conflict check is proven by tests/Unit/Service/MotionAmendmentServiceTest.php (testDetectConflictsNotesAnOverlapWithALiveSibling, testDetectConflictsSkipsVotedSiblingsAndSmallOverlaps: an overlap with a live sibling is noted, voted siblings and small overlaps are skipped) (phpunit)


- GIVEN a pending motion with one existing amendment
- WHEN another member submits a second amendment to a different paragraph
- THEN both amendments MUST be tracked independently
- AND the system MUST detect if amendments conflict (modify the same text)

---

### Requirement: Amendment Voting Order

The system MUST enforce the parliamentary rule that amendments are voted on before
the main motion: opening a voting round on a motion MUST be rejected while any of its
amendments is still in lifecycle `draft`, `proposed`, `deliberating` or `voting`. When multiple
amendments exist, the most far-reaching amendment MUST be voted on first: the chair
MUST be able to set the voting order (`votingOrder`), the system MUST suggest an
order based on scope (most far-reaching first), and opening a round on an amendment
out of the configured order MUST be rejected server-side.

**Feature tier**: V1

#### Scenario: Vote on amendments before the main motion

@e2e exclude proven by tests/Unit/Service/VotingServiceAmendmentOrderTest.php (testMotionRoundRejectedWhileAmendmentUndecided, testMotionRoundOpensWhenAllAmendmentsDecided, testCloseAmendmentRoundAdoptsAndIncorporates: the main round is refused until the amendments are decided and the adopted amendment is worked into the text) (phpunit); no screen test shows the refusal message


- GIVEN a motion with 2 amendments
- WHEN the chair initiates voting on the motion while an amendment is still undecided
- THEN the system MUST reject the round with a message that the amendments must be decided first
- AND after all amendments are resolved, the (possibly amended) main motion MUST be put to vote
- AND the final motion text MUST incorporate all adopted amendments

#### Scenario: Chair sets amendment voting order

@e2e exclude the order is proven by tests/Unit/Service/AmendmentOrderServiceTest.php (testAmendmentAbsentFromSiblingsIsNextByOrder, testOutOfOrderAmendmentIsRefused), tests/vitest/amendmentOrderGolden.spec.js (orders by votingOrder) and the most far-reaching first suggestion by tests/vitest/textDiff.spec.js (orders most far-reaching first) (phpunit and vitest); no test asserts that saving the order is restricted to the chair, or drives the tab


- GIVEN a motion with 3 amendments
- WHEN the chair reviews the amendments in the voting-order tab
- THEN the chair MUST be able to reorder the amendments for voting and save the order
- AND the system MUST suggest an order based on scope (most far-reaching first)
- AND saving the order MUST be restricted to the chair (fail closed)

#### Scenario: Reject opening an amendment round out of order

@e2e exclude backend-only enforcement — the ordering guard is a VotingService rule exercised through the API (Newman collection + PHPUnit ordering matrix); the UI surface is the order tab covered by the chair-sets-amendment-voting-order scenario.

- GIVEN a motion with amendments A (votingOrder 1, undecided) and B (votingOrder 2, undecided)
- WHEN a voting round is opened on amendment B
- THEN the system MUST reject the request because amendment A must be voted first
- AND opening a round on amendment A MUST succeed

### Requirement: Motion Withdrawal and Status

The system MUST support motion withdrawal by the proposer before voting. Motions MUST follow the decision lifecycle: `draft`, `proposed`, `deliberating`, `voting`, `decided` (with an `adopted` or `rejected` outcome), `enacted` and `archived`, plus the terminal `withdrawn`.

**Feature tier**: V1

#### Scenario: Withdraw a motion before voting

@e2e exclude proven in part by tests/Unit/Service/DecisionWithdrawFlowTest.php (testWithdrawMovesADecisionInFlightToWithdrawn, testWithdrawAppendsTheAuditEntry, testWithdrawRefusesAnEnactedDecision) (phpunit); the proposer's request from the motion page and the 'withdrawn' mark in the meeting record are not asserted by any test


- GIVEN a motion in lifecycle `proposed` or `deliberating`
- WHEN the proposer requests to withdraw the motion
- THEN the lifecycle MUST change to `withdrawn`
- AND the withdrawal MUST be recorded in the audit trail
- AND the motion MUST remain visible in the meeting record but marked as withdrawn

### Requirement: REQ-SUBW-001 A meeting can open submission at a set time

A meeting SHALL carry an optional `submissionOpensAt` beside `submissionDeadline`, and the meeting page SHALL show both.

#### Scenario: The griffier sets the window
- GIVEN the council meeting of 14 October
- WHEN the griffier sets submission to open on 4 October at 09:00 and close on 13 October at 12:00
- THEN the meeting's Planning widget shows "Submission opens 4 October 09:00" and "Submission deadline 13 October 12:00"

### Requirement: REQ-SUBW-002 A motion or amendment submitted before the window opens is refused

The app SHALL refuse, with HTTP 422 and a message naming the opening time, the creation of a motion or an amendment for a meeting whose `submissionOpensAt` lies in the future. Without an opening time, submission SHALL be open until the deadline, as before.

#### Scenario: A member is too early

@e2e exclude a save guard with no screen of its own; proven by tests/Unit/Listener/MotionSubmissionWindowTest.php (testMotionBeforeTheWindowOpensIsRefused: the save is stopped with the message naming the opening time) (phpunit)

- GIVEN submission for the council meeting of 14 October opens on 4 October at 09:00
- WHEN council member Pieter submits a motion on 2 October
- THEN the motion is refused with "Submission of motions and amendments for this meeting opens on 4 October 2026 09:00."

#### Scenario: Inside the window

@e2e exclude a save guard with no screen of its own; proven by tests/Unit/Listener/MotionSubmissionWindowTest.php (testMotionInsideTheWindowIsAllowed: the save is let through) (phpunit)

- GIVEN the same meeting
- WHEN Pieter submits the motion on 6 October
- THEN the motion is created

### Requirement: REQ-SUBW-003 A window that opens after it closes is refused

The app SHALL refuse to save a meeting whose `submissionOpensAt` is not before its `submissionDeadline`.

#### Scenario: A typo in the dates

@e2e exclude a save guard with no screen of its own; proven by tests/Unit/Listener/MotionSubmissionWindowTest.php (testInvertedWindowIsRefusedOnCreate and testInvertedWindowIsRefusedOnUpdate: the save is refused with 'The submission window opens after it closes.') (phpunit)

- GIVEN the griffier sets submission to open on 14 October and close on 13 October
- WHEN she saves the meeting
- THEN the save is refused with "The submission window opens after it closes."

### Requirement: REQ-AMT-001 An adopted amendment changes the motion text

When a voting round adopts an amendment, the system SHALL work the amendment's change into the parent motion's `text`, so the motion text is the final text with every adopted amendment merged in. An amendment MAY name `targetPassage`, the exact words it replaces; the first occurrence of that passage MUST then be replaced by `proposedText`. Without a passage, `proposedText` (or, for an amendment written before these fields existed, its `text`) MUST become the motion's whole wording. The motion MUST keep its first wording once in `originalText` and MUST append to `amendmentHistory` an entry with the amendment, the mode (`passage` or `full`), the text before, the text after and the time. An amendment that already has an entry in `amendmentHistory` MUST NOT be applied again. A passage that does not occur in the motion text, or an amendment with no replacement text, MUST be refused and the motion text MUST stay unchanged.

Built after the fact (spec written 2026-10-07, matrix row mot-20, #1394): `lib/Settings/register.d/91-an-adopted-amendment-changes-the-motion-text.json` declares `targetPassage`, `proposedText`, `originalText` and `amendmentHistory` on `decision`; `lib/Service/VotingRoundCloser.php` `incorporateAdoptedAmendment()` calls `lib/Service/MotionAmendmentService.php` `applyAmendment()` when a round adopts an amendment, which saves the result of `lib/Service/AmendmentTextMerger.php` `merge()`. A refusal is logged by the closer and does not stop the round from closing.

#### Scenario: An adopted amendment replaces its passage

@e2e exclude the server-side motion text; proven by tests/Unit/Service/MotionServiceTest.php (testApplyAmendmentReplacesTheTargetPassage) (phpunit)

- GIVEN the motion "Verlichting fietspaden 2027" with the text "Een krediet van 640.000 euro beschikbaar stellen."
- AND an amendment with `targetPassage` "640.000 euro" and `proposedText` "735.000 euro"
- WHEN the amendment's voting round closes as adopted
- THEN the motion text reads "Een krediet van 735.000 euro beschikbaar stellen."
- AND `originalText` holds the first wording
- AND `amendmentHistory` has one entry with mode `passage` and the text before and after

#### Scenario: A second adopted amendment keeps the first wording

- GIVEN a motion that already carries one applied amendment in `amendmentHistory`
- WHEN a second amendment is adopted
- THEN `originalText` still holds the wording from before the first amendment
- AND `amendmentHistory` has two entries, in the order they were applied
- @e2e exclude proven by PHPUnit testSecondAmendmentKeepsTheOriginalAndExtendsTheHistory

#### Scenario: A passage that is not in the text is refused

- GIVEN an amendment whose `targetPassage` does not occur in the motion text
- WHEN its voting round closes as adopted
- THEN the motion text is not changed
- AND no entry is added to `amendmentHistory`
- @e2e exclude proven by PHPUnit testApplyAmendmentRefusesAPassageThatIsNotInTheText

### Requirement: An amendment can target a proposal as well as a motion

A member SHALL be able to submit an amendment against a proposal on the agenda, a decision that is not a motion, in the same way as against a motion. The amendment SHALL be stored with a reference to that proposal and SHALL be listed on the proposal's page.

#### Scenario: A member amends a proposal

@e2e exclude proven in part by tests/vitest/proposalAmendments.spec.js (stores a new amendment with a reference to the proposal, lists the amendments that name it) (vitest); the draft start and the diff on the proposal page are drawn by components the vitest environment cannot render


- **GIVEN** the proposal "Parking policy 2027" on the agenda of the council
- **WHEN** a member submits an amendment with new text for one of its paragraphs
- **THEN** the amendment is stored with a reference to that proposal and starts as a draft
- **AND** the proposal's page lists the amendment with the difference against the proposal text

## User Stories

1. **Member submitting a motion**: As a member, I want to submit a motion or proposal for the ALV agenda with supporting arguments so that my topic is formally discussed and voted on. (Source: intelligence DB #54)

2. **Secretary recording board decisions with votes**: As secretary, I want to record each board decision with the vote distribution per board member so that we comply with WBTR documentation requirements. (Source: intelligence DB #66)

3. **Secretary preparing structured approval request**: As a board secretary, I want to prepare structured approval requests with all required information, so that the supervisory board can make informed decisions efficiently. (Source: intelligence DB #26)

## Acceptance Criteria

- Motions are stored as OpenRegister objects with proposer, co-signers, and rationale
- Amendments show a diff view of proposed text changes
- Amendment voting precedes main motion voting (parliamentary rule)
- Chair can set amendment voting order
- Motion lifecycle follows defined status transitions
- Motion withdrawal is supported and recorded
- OpenRaadsinformatie `Motie`/`Amendement` mapping is available

### Requirement: REQ-MCR-001 The motion text can be read with stable line numbers

The motion page SHALL offer a line-numbered view of the motion text. Lines MUST break at word boundaries at no more than 80 characters, a paragraph break MUST start a new line, and the same text MUST always produce the same numbers.

#### Scenario: The griffier turns on line numbers

- GIVEN the motion "Verlichting fietspaden 2027" with three paragraphs
- WHEN the griffier turns on Regelnummers on the motion page
- THEN every line of the text shows its number, starting at 1
- AND opening the page again shows the same numbers on the same lines

### Requirement: REQ-MCR-002 A recommendation names its lines, its passage and its new wording

The chair or secretary SHALL be able to recommend a change by picking a first and last line, writing the new wording and an optional reason. The system MUST store a `change-recommendation` linked to the motion with `lineFrom`, `lineTo`, the exact text of those lines as `targetPassage`, `proposedText`, `reason` and status `pending`. Anyone else MUST NOT be able to create one.

#### Scenario: The griffier recommends a corrected amount

- GIVEN lines 4 and 5 of the motion read "Een krediet van 640.000 euro beschikbaar stellen"
- WHEN the griffier picks lines 4 to 5 under Wijziging aanbevelen, enters "Een krediet van 645.000 euro beschikbaar stellen" and the reason "Bedrag uit de begrotingswijziging"
- THEN a pending recommendation for lines 4 to 5 shows under Aanbevolen wijzigingen

#### Scenario: A member cannot recommend

@e2e exclude proven in part by tests/Unit/Controller/ChangeRecommendationControllerTest.php (testAMemberWithoutTheRoleIsForbidden: a member without the role is refused when deciding on a recommendation) (phpunit); no test asserts that creating a recommendation through the API is refused, or that 'Wijziging aanbevelen' is hidden


- GIVEN a council member who is not chair or secretary of the meeting
- WHEN she opens the motion page
- THEN Wijziging aanbevelen is not shown
- AND creating a recommendation through the API is refused

### Requirement: REQ-MCR-003 The chair or secretary accepts a recommendation into the text without a vote

When the chair or secretary accepts a pending recommendation, the system SHALL replace its `targetPassage` in the motion text with its `proposedText` as an adopted amendment does (REQ-AMT-001): `originalText` keeps the first wording and `amendmentHistory` gains an entry that names the recommendation. The recommendation MUST become `accepted` with who decided and when. No voting round SHALL be opened. Accepting MUST be refused once the motion is in `voting` or later.

#### Scenario: Accepting the corrected amount

- GIVEN the pending recommendation for lines 4 to 5
- WHEN the secretary presses Accept
- THEN the motion text reads "645.000 euro"
- AND the recommendation shows Geaccepteerd with the secretary's name and the date
- AND the motion's history has an entry for this recommendation

#### Scenario: Too late to accept

@e2e exclude a service refusal; proven by tests/Unit/Service/ChangeRecommendationServiceTest.php (testAMotionPastDeliberationRefusesBoth: a motion in voting refuses accept with 409, nothing saved) (phpunit)

- GIVEN a motion whose voting round is open
- WHEN the chair presses Accept on a pending recommendation
- THEN the request is refused and the text is unchanged

### Requirement: REQ-MCR-004 A rejected recommendation changes nothing

When the chair or secretary rejects a pending recommendation, the system SHALL set it to `rejected` with who decided and when, and MUST NOT change the motion. A rejected recommendation MUST stay listed.

#### Scenario: Rejecting a wording suggestion

- GIVEN a pending recommendation to reword line 9
- WHEN the chair presses Reject
- THEN the recommendation shows Afgewezen
- AND the motion text and history are unchanged

### Requirement: REQ-MCR-005 A recommendation whose passage has changed cannot be accepted

When a recommendation's `targetPassage` no longer occurs in the motion text, the system SHALL show it as "Passage changed" and MUST refuse to accept it, leaving the motion and the recommendation unchanged.

#### Scenario: An amendment changed the lines first

@e2e exclude a service refusal; proven by tests/Unit/Service/ChangeRecommendationServiceTest.php (testAChangedPassageIsRefusedAndNothingIsWritten: refused with 'The passage has changed since this recommendation was made', nothing written) (phpunit)

- GIVEN a pending recommendation on lines 4 to 5
- AND an adopted amendment that rewrote line 4
- WHEN the secretary presses Accept on the recommendation
- THEN the request is refused with "The passage has changed since this recommendation was made"
- AND the recommendation stays pending, marked Passage changed

### Requirement: REQ-MCR-006 The motion page lists every recommendation with its status

The motion page SHALL show an "Aanbevolen wijzigingen" card below Amendementen listing every recommendation of the motion, oldest first, with its lines, its status and, when opened, the tracked change between the passage and the new wording. Accept and Reject MUST show only to the chair and secretary, and only on a pending recommendation.

#### Scenario: A member reads the recommendations

@e2e exclude the recommendation's status and the accept and reject writes are proven by tests/Unit/Service/ChangeRecommendationServiceTest.php (phpunit); the list, the struck-through and underlined words and the hidden buttons are drawn by components the vitest environment cannot render


- GIVEN a motion with one accepted, one rejected and one pending recommendation
- WHEN a council member opens the motion page
- THEN all three are listed with their status
- AND opening one shows the removed words struck through in red and the added words underlined in green
- AND no Accept or Reject button is shown to her
