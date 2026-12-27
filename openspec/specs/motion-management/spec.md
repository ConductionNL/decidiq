---
status: done
status-note: In progress 2026-06-14 via unify-decision-supertype (capability retired — motions become decisionType=motion decisions owned by decision-management per ADR-005/ADR-006).
openspec-changes:
  - unify-decision-supertype
---

# motion-management Specification

## Purpose
Manages the motion lifecycle with role-controlled transitions (submitted, debating, voting, adopted, rejected, withdrawn), allowing a proposer to withdraw their own motion before voting begins. Displays the lifecycle as a timeline, supports digital co-signatory collection, attaches budget impact data to amendment motions, and provides a per-meeting motion index filterable by lifecycle and motion type.

## Requirements

### Requirement: REQ-MOT-002 Motion lifecycle transitions are controlled by role
The app SHALL enforce that only the chair or secretary can advance a Motion's lifecycle from `submitted` → `debating` → `voting` → `adopted` / `rejected`. A proposer may withdraw their own Motion (transition to `withdrawn`) at any time before lifecycle reaches `voting`.

#### Scenario: Chair starts debate on a motion
- **GIVEN** a Motion with `lifecycle: "proposed"` (Submitted) linked to a meeting
- **WHEN** the chair of the motion's meeting clicks "Start the debate" ("Debat openen") in the Stage widget of the motion page
- **THEN** `MotionService::transitionLifecycle()` is called, the Motion `lifecycle` is updated to `deliberating`, the Stage widget reads "In debate" (also after a fresh load) and offers "Put to the vote"
- **AND** the move succeeds for a chair who holds no OpenRegister update right on Decision: the controller authorises it, the save does not depend on RBAC

#### Scenario: Proposer withdraws their motion before voting
@e2e exclude the steps a caller is offered are a function of the stage, proven by tests/Unit/Service/MotionStagesTest.php (testTheSubmitterMayOnlyWithdraw: in deliberating the submitter's only step is withdrawn; testTheSubmitterWithdrawsHerMotion: the withdraw goes through the guarded transition without a chair role) (phpunit); the button label and the Stage widget text need the motion page on a provisioned instance
- **GIVEN** a Motion with `lifecycle: "deliberating"` and the current user is the proposer (the member who submitted it)
- **WHEN** the proposer clicks "Withdraw motion" ("Motie intrekken"), the only step offered to her
- **THEN** the Motion `lifecycle` is updated to `withdrawn`, the Stage widget reads "Withdrawn" and offers no further step

#### Scenario: Proposer cannot withdraw after voting starts
@e2e exclude the steps a caller is offered are a function of the stage, proven by tests/Unit/Service/MotionStagesTest.php (testTheSubmitterMayOnlyWithdraw: in voting and decided the submitter is offered no step; testNoOtherStepForTheSubmitterAndNoWithdrawForOthers: a step the caller is not offered is refused with 403) (phpunit); no test sends a direct withdraw for a motion in voting, and the chair keeping Withdraw in voting is covered by testTheChairGetsEveryStepWithBothResults
- **GIVEN** a Motion with `lifecycle: "voting"`
- **WHEN** the proposer opens the motion page
- **THEN** no "Withdraw motion" button is offered to her, a direct withdraw request is refused, and the Stage widget still reads "Being voted on" (the chair or secretary keeps Withdraw)

---

### Requirement: REQ-MOT-003 Motion lifecycle is displayed as a timeline
The app SHALL display the Motion's current stage on the motion page (the Stage widget: Submitted, In debate, Being voted on, Decision taken with its result, Carried out, Archived, Withdrawn) together with the steps the caller may take from it.

#### Scenario: User views motion detail
- **GIVEN** a Motion with `lifecycle: "deliberating"`
- **WHEN** the user opens the MotionDetail page
- **THEN** the Stage widget shows "In debate" as the current stage and offers the chair the next step, "Put to the vote"; the earlier "Submitted" step is no longer offered

#### Scenario: Withdrawn motion is shown as terminal state
- **GIVEN** a Motion with `lifecycle: "withdrawn"`
- **WHEN** the user opens the MotionDetail page
- **THEN** the Stage widget reads "Withdrawn" and offers no step, and the Voting round widget offers no "Open voting round"

---

### Requirement: REQ-MOT-004 Digital co-signatory collection
The app SHALL allow the motion proposer to invite other Participants to co-sign a Motion. Each invited Participant receives a Nextcloud notification. When a Participant confirms, their `displayName` is appended to the `coSigners` array.

#### Scenario: Proposer requests co-signatures
- **GIVEN** a Motion with `lifecycle: "submitted"` and the current user is the proposer
- **WHEN** the proposer clicks "Medeondertekenaars uitnodigen" and selects two Participants
- **THEN** `MotionService::requestCoSignature()` sends a Nextcloud notification to each selected Participant with a confirmation link

#### Scenario: Co-signer confirms support
- **GIVEN** a Participant who received a co-signature invitation
- **WHEN** the Participant clicks "Ondersteunen" in the notification or on the MotionDetail page
- **THEN** `MotionService::addCoSigner()` appends the Participant's `displayName` to `Motion.coSigners` and the updated Motion is saved via `ObjectService.saveObject()`

#### Scenario: Co-signers are displayed on the motion
- **GIVEN** a Motion with `coSigners: ["M. de Vries", "F. el-Amrani"]`
- **WHEN** any user views the MotionDetail page
- **THEN** the co-signers are listed below the proposer name in the motion header

---

### Requirement: REQ-MOT-005 Budget amendment motions include financial impact data
The app SHALL allow the proposer of a `motionType: "amendment"` Motion to attach budget impact data (budget line reference, amount delta, policy rationale). This data SHALL be stored as a structured note on the Motion and visible to the financial controller.

#### Scenario: Council member submits a budget amendment motion
- **GIVEN** a Motion with `motionType: "amendment"`
- **WHEN** the proposer toggles "Budget impact toevoegen" and enters `budgetLine`, `amountDelta`, and `rationale`
- **THEN** `MotionService::saveBudgetImpact()` creates a note on the Motion with `title: "Budget impact"` and a JSON body containing the entered values

#### Scenario: Financial controller sees computed impact
- **GIVEN** a Motion with a budget impact note
- **WHEN** any user opens the MotionDetail page
- **THEN** a "Budget impact" panel is displayed showing the budget line, amount delta (formatted in euros), and policy rationale

---

### Requirement: REQ-MOT-006 Motion index shows all motions for a meeting with filter
The app SHALL provide a Motion index view accessible from MeetingDetail, showing all Motions for the meeting with a filter by `lifecycle` and `motionType`.

#### Scenario: User filters motions by lifecycle
- **GIVEN** a Meeting with 10 Motions in various lifecycle states
- **WHEN** the user ticks the submitted stage (`proposed`) under Status in the Filter panel of the Motions list
- **THEN** only Motions with `lifecycle: "proposed"` are shown, with pagination if needed

#### Scenario: Chair sees lifecycle badge on each motion
- **GIVEN** a Motion index with motions in different lifecycle states
- **WHEN** the user opens the index
- **THEN** each Motion row shows a badge in the Status column with its current lifecycle value (the stored value, e.g. `draft`, `proposed`, `deliberating`)

### Requirement: REQ-MTQ-001 Technical questions go to an official with a deadline

An agenda item type SHALL be able to declare a person field, so a technical question can be assigned to an official by name with an answer deadline. Assigning SHALL notify the official with the deadline and a link, answering SHALL notify the member who asked, both under the member's task assigned switch, and the meeting page SHALL list its technical questions as open, answered or overdue.

#### Scenario: The official answers in time
- GIVEN member Anna asked a technical question about information letter 2026-14
- WHEN the griffier assigns it to official Jan with a deadline of Friday
- THEN Jan is notified, and after he answers Anna is notified and the list shows it answered

### Requirement: REQ-MXP-001 Motions export as one PDF with their attachments

The Motions and Decisions lists SHALL offer a bulk action Export with attachments. For the PDF format the app SHALL produce one PDF that holds, per decision in list order, a page with its text followed by its attachments, with one bookmark per decision, through filinq's merge service. The file SHALL land in the requester's Files under "Decidiq exports". When filinq is not installed the PDF format SHALL be unavailable.

#### Scenario: The griffier exports three motions
- GIVEN three adopted motions, each with a PDF attachment
- WHEN the griffier selects them on the Motions list and chooses Export with attachments, one PDF
- THEN "Motions 2026-10-20.pdf" appears in her Decidiq exports folder with each motion's text followed by its attachment, bookmarked per motion

#### Scenario: One attachment is out of reach

@e2e exclude needs a file the signed-in test user may not read and filinq installed; covered by PHPUnit ExportBundleServiceTest::testAnUnreadableAttachmentRefusesTheWholePdf
- GIVEN one of the selected motions has an attachment the griffier may not read
- WHEN she asks for the PDF
- THEN the export is refused, naming that file, and no partial PDF is written

### Requirement: REQ-MXP-002 A selection or a filtered set exports as a ZIP of its documents

The export SHALL also offer a ZIP with one folder per decision holding its text and its attachments as they are. The scope SHALL be either the selected rows or all rows matching the list's current filter, not only the visible page, up to 500 decisions.

#### Scenario: All motions of this year
- GIVEN the Motions list filtered on submitted since 1 January 2026 shows 120 motions over five pages
- WHEN the griffier chooses all rows matching the filter and ZIP
- THEN the ZIP holds 120 folders

#### Scenario: Too many at once

@e2e exclude needs 501 seeded decisions; covered by PHPUnit ExportBundleServiceTest::testMoreThanFiveHundredDecisionsIsRefused
- GIVEN a filter that matches 800 decisions
- WHEN the griffier asks for an export
- THEN she is asked to narrow the filter and nothing is built

### Requirement: REQ-MXP-003 A large export runs in the background and says when it is ready

When filinq's merge service says a PDF export should be queued, the app SHALL answer at once that the export is queued and SHALL notify the requester with a link when the file is ready.

#### Scenario: The yearly motions book

@e2e exclude runs through filinq's background merge and a cron run; covered by PHPUnit ExportBundleServiceTest::testALargePdfIsQueuedAndANoticeFollows and ExportBundleNoticeJobTest
- GIVEN 300 motions with attachments
- WHEN the griffier asks for one PDF
- THEN the dialog says the export is being prepared, and later her notification bell links "Motions 2026-10-20.pdf"
