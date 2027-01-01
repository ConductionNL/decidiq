## MODIFIED Requirements

### Requirement: REQ-WRS-001 The chair or secretary of a body puts a decision to the body in writing

The system SHALL let a user open a written round on a decision that has no meeting, when the body's `writtenRoundOpeners` setting allows that user: with `presiding` (the default) a user in the body's `signatory` scope (chair, vice-chair or secretary), with `members` any member in the round's electorate (REQ-WRS-007). The check SHALL be made server-side before anything is stored. The decision MUST be in lifecycle `proposed` or `deliberating`, or in `draft` when the user is its creator, in which case the decision SHALL move to `proposed` in the same action. The request MUST name the body and a deadline in the future and MUST NOT name a meeting. The round SHALL store `procedure: written`, the body, the deadline and a snapshot of the entitled members: every membership of the body that is active that day and whose role is not `observer` or `guest`. The system SHALL refuse the open when any entitled member has no Nextcloud account, and SHALL name them.

#### Scenario: The secretary sends a resolution to the supervisory board

@e2e exclude a service write with no screen of its own; proven by tests/Unit/Service/WrittenRoundOpenerTest.php (testTheSecretaryOpensAWrittenRound: procedure written, the body, the deadline, an electorate of three) (phpunit)

- GIVEN Jan de Vries is secretary of "Raad van Commissarissen Waterschap Amstel, Gooi en Vecht", which has three active members with Nextcloud accounts
- AND decision "Appoint the external auditor for 2026" is in lifecycle `proposed` and has no meeting
- WHEN Jan opens the decision page, clicks "Decide in writing", picks the board and a deadline of Friday 17:00, and confirms
- THEN a voting round exists with `procedure: written`, that body, that deadline and an electorate of three
- AND the decision page shows "0 of 3 answered"

#### Scenario: Someone outside the body's presiding roles

@e2e exclude a server refusal; proven by tests/Unit/Service/WrittenRoundOpenerTest.php (testAMemberOutsideTheSignatoryScopeIsRefused) (phpunit)

- GIVEN Mark van den Berg is an ordinary member of that board, whose `writtenRoundOpeners` is `presiding` or not set
- WHEN Mark tries to decide the same decision in writing
- THEN the server answers 403 and no round is created

#### Scenario: A member who cannot answer

@e2e exclude a server-side refusal; proven by tests/Unit/Service/WrittenRoundOpenerTest.php (testAMemberWhoCannotAnswerBlocksTheOpen: names the member, nothing saved) and tests/Unit/Controller/VotingWrittenRoundTest.php (testWrittenOpenRefusals: 400 with that message) (phpunit)

- GIVEN one of the three members has no Nextcloud account
- WHEN Jan opens the written round
- THEN the server answers 400 and names that member
- AND no round is created

## ADDED Requirements

### Requirement: REQ-WRS-007 Any member opens a written round where the body allows it, and answers like everyone else

When a body's `writtenRoundOpeners` is `members`, the system SHALL let any active member of the body with a Nextcloud account, whose role is not `observer` or `guest`, open a written round on a decision of that body. When the setting is `presiding` or not set, the system SHALL refuse an ordinary member with 403 as REQ-WRS-001 says. Creating the decision or opening the round SHALL NOT count as an answer: the opener SHALL be in the electorate with "no answer", SHALL receive the same notification as the others, and the round SHALL NOT close as adopted until the opener has answered for. The creator of a decision in `draft` SHALL be able to put it in writing in one action, which moves the decision to `proposed` and opens the round. While a round is open, the decision page SHALL tell the member that the decision is being decided in writing, with their own answer state and the deadline.

#### Scenario: REQ-WRS-007-S1 A member opens a written round where the body allows it

- GIVEN the body's setting `writtenRoundOpeners` is `members` and an ordinary active member with a Nextcloud account
- WHEN that member creates decision "Sign the office lease" for the body and clicks "Decide in writing" with a deadline of Friday 17:00
- THEN a written round opens for the three members and the page shows "0 of 3 answered"

#### Scenario: REQ-WRS-007-S2 The default stays with the presiding roles

- GIVEN a body without the setting (default `presiding`: chair, vice-chair and secretary)
- WHEN an ordinary member tries the same
- THEN the server answers 403 as in REQ-WRS-001

#### Scenario: REQ-WRS-007-S3 Creating a decision and opening a round are not answers

- GIVEN a member created the decision and opened the round
- WHEN the round is saved
- THEN that member is listed with "no answer", receives the same "A decision is waiting for your answer" notification as the others, and the round cannot close as adopted until they have answered for

#### Scenario: REQ-WRS-007-S4 A draft decision is put in writing in one step

- GIVEN decision "Sign the office lease" was created from a mail and is in lifecycle `draft`
- WHEN its creator clicks "Decide in writing"
- THEN the decision moves to `proposed` and the round opens in the same action

#### Scenario: REQ-WRS-007-S5 The page tells the member what to do during a round

- GIVEN a written round is open on a decision
- WHEN a member views the decision page
- THEN the next-step text says the decision is being decided in writing, shows their own answer state and the deadline, and does not say "What now? Bring it to a meeting"
