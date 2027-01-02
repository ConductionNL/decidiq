---
status: done
---

# agenda-live-management Specification

## Purpose
Lets the chair run the agenda live during an open meeting. The chair can add, remove, and reorder agenda items on the fly, advance each discussion or decision item through its BOB phases, batch-adopt consent items (hamerstukken), and mark which item is currently active, while other participants see the updated, read-only agenda in real time.

## Requirements

### Requirement: REQ-LIV-001 Chair can amend the agenda during an open meeting
When a Meeting has lifecycle `opened`, the chair SHALL be able to add new AgendaItems, remove items (with confirmation), and reorder items. All amendments SHALL be saved immediately via `ObjectService.saveObject()`. Non-chair participants SHALL see the updated agenda in real-time on page refresh or store poll.

#### Scenario: Chair adds an item during the meeting
- **GIVEN** a Meeting with lifecycle `opened`
- **WHEN** the chair clicks "Agendapunt toevoegen" in the live agenda view
- **THEN** a `CnFormDialog` opens for a new AgendaItem linked to the meeting
- **AND** on save, the item appears in the agenda with the next available `orderNumber`

#### Scenario: Non-chair cannot amend the agenda during the meeting
- **GIVEN** a Meeting with lifecycle `opened` and the current user has role `member` or `observer`
- **WHEN** the user views the live agenda page
- **THEN** add, remove, and reorder controls are hidden
- **AND** the agenda is shown in read-only mode

#### Scenario: Chair reorders the live agenda
@e2e exclude the stored order is proven by tests/Unit/Service/AgendaServicePhaseAndOrderTest.php (testReorderWritesEachItemPastTheSchemaRights: the items are written orderNumber 1..n in the order asked) (phpunit); the drag gesture itself is not covered by a browser test.
- **GIVEN** a Meeting with lifecycle `opened` and several agenda items
- **WHEN** the chair moves an item to a new position
- **THEN** the new order is stored on the items' `orderNumber`
- **AND** the agenda shows the items in the new order

#### Scenario: Chair removes an item with confirmation
- **WHEN** the chair clicks the delete icon on an agenda item during an open meeting
- **THEN** a `CnDeleteDialog` confirmation dialog is shown with the warning "Agendapunt wordt verwijderd uit deze vergadering"
- **AND** on confirmation, the item is deleted and remaining items are renumbered

---

### Requirement: REQ-LIV-002 BOB phase is tracked per agenda item during the meeting
For `discussion` and `decision` type AgendaItems, the chair SHALL be able to advance the BOB phase through the `status` values `beeldvorming` → `oordeelsvorming` → `besluitvorming` → `completed`. The final value was stored as `afgerond` until `lib/Repair/RenameDutchDecidiqValues.php` renamed it. The current phase SHALL be visible as a `CnTimelineStages` component on the agenda item detail and in the live agenda panel.


#### Scenario: Chair advances BOB phase

@e2e tests/e2e/live-meeting-bob-phase-line.spec.ts
- **GIVEN** an AgendaItem with `itemType: "discussion"` and `status: "beeldvorming"`
- **WHEN** the chair clicks "Volgende fase" in the live meeting view
- **THEN** `AgendaService::advanceBobPhase()` is called, the `status` is updated to `oordeelsvorming`
- **AND** the `CnTimelineStages` component highlights the new phase

#### Scenario: BOB phase timeline shows current stage visually
@e2e tests/e2e/live-meeting-bob-phase-line.spec.ts
- **WHEN** a participant views an AgendaItem with `status: "oordeelsvorming"` during a live meeting
- **THEN** the `CnTimelineStages` component shows three stages (Beeldvorming, Oordeelsvorming, Besluitvorming) with the second stage highlighted as active

#### Scenario: Informational items do not show BOB phase

@e2e tests/e2e/live-meeting-bob-phases-and-consent.spec.ts
- **GIVEN** an AgendaItem with `itemType: "informational"`
- **WHEN** the user views the item during a meeting
- **THEN** no BOB phase timeline is displayed

#### Scenario: Completed phase cannot be reversed by member
- **GIVEN** an AgendaItem at phase `besluitvorming`
- **WHEN** a Participant with role `member` views the item
- **THEN** the "Vorige fase" button is hidden; only the chair can move phases backward

---

### Requirement: REQ-LIV-003 Consent agenda items (hamerstukken) are batch-adopted
Decision-type AgendaItems tagged with `hamerstuk` SHALL be grouped in a "Hamerstukken" section at the top of the live agenda. The chair SHALL be able to adopt all consent items in a single action without individual debate. The batch action SHALL update `status` to `completed` on all tagged items via `AgendaService::processHamerstukken()`.


#### Scenario: Hamerstukken appear in dedicated section
@e2e tests/e2e/live-meeting-bob-phases-and-consent.spec.ts
- **GIVEN** a Meeting with 3 AgendaItems tagged `hamerstuk` and 4 regular items
- **WHEN** the chair or secretary opens the live meeting agenda view
- **THEN** a "Hamerstukken" section appears above the regular agenda items listing the 3 consent items

#### Scenario: Chair batch-adopts all hamerstukken
- **WHEN** the chair clicks "Hamerstukken vaststellen" in the hamerstukken section
- **THEN** a confirmation dialog shows: "3 agendapunten worden als hamerstuk vastgesteld"
- **AND** on confirmation, all 3 AgendaItems have `status` set to `completed` via `processHamerstukken()`

#### Scenario: Single item removed from consent agenda before adoption
@e2e tests/e2e/live-meeting-bob-phases-and-consent.spec.ts
- **WHEN** the chair clicks "Uit hamerstukken halen" on one consent item before batch adoption
- **THEN** the `hamerstuk` tag is removed from that AgendaItem
- **AND** it moves to the regular agenda section for individual debate

#### Scenario: Adopted hamerstukken are visually distinguished
- **WHEN** a consent item's `status` is `completed`
- **THEN** the item row shows a green "Vastgesteld" badge in the agenda list

---

### Requirement: REQ-LIV-004 Live agenda shows which item is currently being discussed
The live meeting view SHALL indicate which AgendaItem is currently active (being discussed or voted on) by marking it with an "Actief" badge. The chair SHALL be able to activate an item by clicking it. Only one item can be active at a time.

@e2e exclude tests/e2e/spec-coverage/meeting-efficiency.spec.ts clicks the chair's "Activate" control as setup for its timer and speaker-queue tests, but asserts neither the active indicator, the one-active-item rule nor what a refreshing participant sees: genuine coverage gap tracked as e2e debt in ConductionNL/decidiq#1277.

#### Scenario: Chair activates an agenda item
- **GIVEN** a Meeting with lifecycle `opened`
- **WHEN** the chair clicks an AgendaItem and selects "Activeer dit agendapunt"
- **THEN** the item receives an "Actief" visual indicator (e.g., highlighted row or `CnStatusBadge`)
- **AND** any previously active item loses its active state

#### Scenario: Participants see which item is active
- **WHEN** a Participant refreshes the live meeting page
- **THEN** the currently active AgendaItem is visually distinguished with the "Actief" indicator

### Requirement: REQ-AFH-001 Formalities are marked and adopted together

The chair or secretary SHALL be able to mark agenda items as formalities, and the live screen SHALL adopt all formalities in one step, recording the outcome on each item.

#### Scenario: The chair adopts the formalities

@e2e tests/e2e/agenda-formalities-hamerstukken.spec.ts

- GIVEN items 3, 4 and 7 are marked as formalities
- WHEN the chair presses Adopt formalities on the live screen
- THEN each of the three shows adopted without debate with the time

### Requirement: REQ-LSC-001 Everyone follows the current item

The chair's choice of current item SHALL be saved on the meeting, and members' live screens and the room screen SHALL follow it.

#### Scenario: Members follow the chair
@e2e tests/e2e/live-meeting-shared-current-item.spec.ts
- GIVEN the chair activates item 5 Housing plan
- WHEN member Anna has the live screen open
- THEN her screen marks item 5 as current within seconds

### Requirement: REQ-LSC-002 A room screen shows the current item and vote

decidiq SHALL offer a screen page for the room that shows the current item and the state of an open vote.

#### Scenario: The room sees the vote
@e2e tests/e2e/live-meeting-shared-current-item.spec.ts
- GIVEN a vote on motion M-12 is open
- WHEN the screen page is shown in the council chamber
- THEN it shows the item and that voting is open

### Requirement: REQ-LSC-003 A decision is recorded when it is taken

The live screen SHALL let the chair or secretary record a decision on the current item with its text and type.

#### Scenario: The secretary records the decision
@e2e tests/e2e/live-meeting-shared-current-item.spec.ts
- GIVEN item 5 is current
- WHEN the secretary records Adopted with the decision text
- THEN the decision appears on the meeting and on the item

### Requirement: REQ-LSC-004 Speeches and questions are logged per item

Speeches and questions logged on the live screen SHALL record the agenda item they belong to.

#### Scenario: Who spoke on which item
@e2e tests/e2e/live-meeting-shared-current-item.spec.ts
- GIVEN Anna spoke and Pieter raised a question on item 5
- WHEN the clerk opens the engagement overview
- THEN both entries show item 5

### Requirement: REQ-LIV-010 The agenda item declares its phase

The `AgendaItem` schema SHALL declare a `phase` property, an enum of `voorstel`, `beeldvorming`, `oordeelsvorming`, `besluitvorming` and `completed`, facetable so lists can filter on it. Moving an item to its next phase SHALL write `phase`, and an item created without a phase SHALL read as `beeldvorming`. Existing items that carry the phase in the undeclared `status` property SHALL have it moved to `phase` once, on upgrade.

#### Scenario: The chair moves an item to forming an opinion

- GIVEN a decision item at phase `beeldvorming`
- WHEN the chair presses Next phase on the live meeting screen
- THEN the item's `phase` reads `oordeelsvorming` after a reload
- AND the agenda list can filter items on that phase

#### Scenario: An item from before the upgrade keeps its phase

@e2e exclude a repair step, not a page; proven by tests/Unit/Repair/MoveAgendaItemStatusToPhaseTest.php (testAPhaseInStatusIsMovedToPhase: status besluitvorming becomes phase besluitvorming) (phpunit)

- GIVEN an agenda item with the undeclared `status` value `besluitvorming`
- WHEN the upgrade runs
- THEN the item's `phase` reads `besluitvorming`

### Requirement: REQ-LIV-011 The agenda item page shows the phase

The agenda item page SHALL show the phase of a discussion or decision item as a stage line with the current phase marked, as DcAgendaItem draws it. An informational item SHALL show no phase.

#### Scenario: A member opens a decision item

- GIVEN a decision item at phase `oordeelsvorming`
- WHEN member Noor opens the agenda item page
- THEN she sees the stage line with forming an opinion marked as the current phase
