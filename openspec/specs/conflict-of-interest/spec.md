---
status: done
---

# conflict-of-interest Specification

## Purpose
Lets participants declare a conflict of interest against a specific agenda item, recording a structured, reasoned note that is logged in the audit trail. The chair sees a summary of all declarations for a meeting and per-item badges, and decision-type agenda items can be linked to one or more motions.

## Requirements

### Requirement: REQ-COI-001 Participant declares conflict of interest for an agenda item
Any Participant SHALL be able to declare a conflict of interest (COI) against a specific AgendaItem by adding a structured note to the item. The note title SHALL be prefixed with `COI:` and the note body SHALL include the Participant's name and a free-text reason. The declaration SHALL be saved via the OpenRegister built-in notes mechanism on AgendaItem.

#### Scenario: Participant declares COI

@e2e exclude not built as written: the declaration is a conflict-of-interest object written through ConflictDeclareDialog, not a note titled 'COI:' on the agenda item; proven in part by tests/Unit/Service/ConflictDeclareFromPageTest.php (testAMemberCanRecuseHerselfWhenDeclaring: the declaration is saved against the agenda item with its action) and tests/Unit/Service/ConflictOfInterestServiceTest.php (testDeclareMaterialMirrorsToAuditLog) (phpunit)

- **GIVEN** a published AgendaItem and the current user is an active Participant
- **WHEN** the user clicks "Belangenverstrengeling melden" on the AgendaItem detail page
- **THEN** a dialog opens with fields: "Reden voor ontheffing" (text area, required)
- **AND** on submit, a note is added to the AgendaItem with title `COI: [Participant displayName]` and the reason in the body

#### Scenario: COI requires a stated reason

@e2e exclude not built as written: the message 'Geef een reden op voor de belangenverstrengeling' is in no catalogue or source file, and no test submits the dialog with an empty reason; no test can prove it until it is built

- **WHEN** the Participant submits the COI declaration with an empty reason field
- **THEN** a validation error is shown: "Geef een reden op voor de belangenverstrengeling"
- **AND** the note is not saved

#### Scenario: Participant can view their own COI declaration

@e2e exclude not built as written: the declaration is a conflict-of-interest object written through ConflictDeclareDialog, not a note titled 'COI:' on the agenda item, so the sidebar notes list shows no 'COI' label badge; the declarations are listed by the conflicts tabs, which no test renders

- **WHEN** a Participant who has declared COI views the AgendaItem
- **THEN** the Notes section in `CnObjectSidebar` shows their COI note with a "COI" label badge

---

### Requirement: REQ-COI-002 Chair sees all COI declarations for a meeting
The Meeting detail page and live agenda view SHALL display a COI summary panel showing all AgendaItems that have one or more COI declarations, grouped by item, with the declaring Participant's name.

#### Scenario: COI summary panel shows all declarations

@e2e exclude not built as written: no meeting-page panel groups the declarations by agenda item; the catalogue holds only the heading 'Verklaringen belangenverstrengeling' and the conflicts tabs list per agenda item or motion; no test can prove it until it is built

- **GIVEN** a Meeting where Participant A declared COI on item 3 and Participant B on items 3 and 5
- **WHEN** the chair opens the Meeting detail page
- **THEN** a "Verklaringen belangenverstrengeling" section lists: item 3 (Participant A, Participant B), item 5 (Participant B)

#### Scenario: No COI declarations shows empty state

@e2e exclude not built: the text 'Geen verklaringen van belangenverstrengeling ingediend' is in no catalogue or source file; no test can prove it until it is built

- **GIVEN** a Meeting where no Participants have declared COI
- **WHEN** the chair views the COI summary panel
- **THEN** the section shows: "Geen verklaringen van belangenverstrengeling ingediend"

#### Scenario: COI badge on agenda item row

@e2e exclude the agenda builder counts the notes titled 'COI:' on an item (AgendaBuilder coiCount), which are not how declarations are written now, so the badge shows only for legacy notes; the component cannot be loaded in the vitest environment and no test renders the badge

- **WHEN** an AgendaItem in the agenda list has one or more COI notes
- **THEN** a "COI" badge is displayed next to the item title in the agenda list
- **AND** the count of declarations is shown (e.g., "COI (2)")

---

### Requirement: REQ-COI-003 Motion is linked to a decision agenda item
The app SHALL allow a Motion to be linked to a `decision`-type AgendaItem via the OpenRegister relations mechanism. The linked Motion(s) SHALL appear in the AgendaItem detail view. A single AgendaItem may have multiple linked Motions.

#### Scenario: Secretary links a motion to an agenda item

@e2e exclude not built: the catalogue holds 'Link motion' and 'Linked motions' but no source file uses them, so there is no 'Motie koppelen' action and no 'Gekoppelde moties' section; no test can prove it until it is built

- **GIVEN** a `decision`-type AgendaItem and an existing Motion in the same Meeting
- **WHEN** the secretary uses the "Motie koppelen" action on the AgendaItem
- **THEN** an OpenRegister relation is created from AgendaItem → Motion
- **AND** the Motion title appears in the "Gekoppelde moties" section of the AgendaItem detail page

#### Scenario: Multiple motions linked to one agenda item

@e2e exclude not built: there is no action to link a motion to an agenda item (see the previous scenario); no test can prove it until it is built

- **GIVEN** a `decision`-type AgendaItem
- **WHEN** two Motions are linked to the item
- **THEN** both Motion titles are listed in the "Gekoppelde moties" section

#### Scenario: Discussion items cannot link motions

@e2e exclude not built: there is no link motion action to hide for a discussion item; no test can prove it until it is built

- **GIVEN** an AgendaItem with `itemType: "discussion"`
- **WHEN** the user views the AgendaItem detail page
- **THEN** the "Motie koppelen" action is not available
- **AND** no "Gekoppelde moties" section is shown

---

### Requirement: REQ-COI-004 Declared COI is recorded in the audit trail
All COI note additions and removals SHALL be captured in the OpenRegister built-in audit trail for the AgendaItem. The audit trail SHALL be viewable by the secretary and chair via the `CnObjectSidebar` Audit Trail tab.

#### Scenario: COI note addition appears in audit trail

@e2e exclude the audit entry is OpenRegister's own and the sidebar tab is the library's; the app mirrors a material declaration to the audit log, proven by tests/Unit/Service/ConflictOfInterestServiceTest.php (testDeclareMaterialMirrorsToAuditLog) (phpunit); no test opens the tab

- **GIVEN** a COI declaration note added by Participant A on AgendaItem "Bestemmingsplan Centrum"
- **WHEN** the secretary opens the `CnObjectSidebar` Audit Trail tab for that AgendaItem
- **THEN** an audit entry is visible showing the note was added by Participant A with timestamp

#### Scenario: COI note removal is logged

@e2e exclude a note removal is an OpenRegister write whose audit entry OpenRegister itself records; the app has no COI note to remove and no test asserts the entry

- **WHEN** the chair removes a COI note (e.g., participant withdraws the declaration)
- **THEN** an audit entry is created recording the deletion, the user who performed it, and the timestamp

### Requirement: REQ-COIR-001 Declare a conflict of interest from the page

A member SHALL be able to declare a conflict of interest on an agenda item or motion from its page, and the page SHALL list active declarations.

#### Scenario: A member declares a conflict
- GIVEN council member Anna owns land in the plan area of motion M-12
- WHEN she opens the motion page and declares a conflict with that reason
- THEN the motion page lists her declaration

### Requirement: REQ-COIR-002 A recused member cannot vote on the matter

The vote path SHALL refuse a ballot from a member with an active recusal on the motion or its agenda item, and SHALL leave her out of the eligible count.

#### Scenario: Anna cannot vote
@e2e exclude A guard on the casting path, not a screen; the refusal half is proven by tests/Unit/Service/RecusalGuardTest.php (testCastingRefusesARecusedMemberAndWritesNoBallot: a recused member's castVote throws 'recused from the vote' and no ballot is saved; testAMemberRecusedOnTheMotionCannotVote); no test asserts the round showing one eligible voter fewer, so that half is still unproven (phpunit)
- GIVEN Anna has an active recusal on motion M-12
- WHEN she tries to cast a vote in the open round on M-12
- THEN the vote is refused with a message naming her declaration and the round shows one eligible voter fewer

#### Scenario: The declarations cannot be read
@e2e exclude A guard on the casting path, not a screen; proven by tests/Unit/Service/RecusalGuardTest.php (testCastingWritesNoBallotWhenTheDeclarationsCannotBeRead: a failing declaration read makes castVote throw 'could not be checked' and nothing is saved) (phpunit)
- GIVEN the conflict-of-interest declarations cannot be read (OpenRegister does not answer)
- WHEN a member tries to cast a vote in the open round on a motion
- THEN the vote is refused with a message saying it could not be checked, and no ballot is written
