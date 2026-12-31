---
status: in-progress
---

<!-- Active OpenSpec changes: action-item-deck-board (REQ-AI-DECK-007/008/009),
     action-item-vtodo-migration (REQ-AI-DECK-010/011/012). -->

# action-item-board-via-deck-leaf Specification

## Purpose
Surfaces meeting and decision action items as cards on a Nextcloud Deck board bound to the underlying OpenRegister object, with the CalDAV VTODO record remaining authoritative. Delegation and reclaim map onto VTODO assignee changes and OpenRegister audit events, and a migration projects legacy in-app Task and Delegation objects onto the board before archiving them.

## Requirements

### Requirement: REQ-AI-DECK-001 VTODO is authoritative; Deck leaf is the board projection
The system SHALL treat the CalDAV VTODO ActionItem (ADR-002) as the authoritative record of an action item's content and status, and SHALL surface action items as cards on a Nextcloud Deck board bound to the meeting or decision OpenRegister object via the ADR-019 integration registry. The system SHALL NOT persist action items in an app-local `Task` schema.

#### Scenario: Action items appear as deck cards bound to the meeting

@e2e exclude the meeting page places the deck leaf widget and the registry draws the board and its cards, which no test renders; proven in part by tests/vitest/deckLeafWidgets.spec.js (places the deck leaf widget) and tests/vitest/deckProjection.spec.js (the lane and card mapping) (vitest)

- **GIVEN** a meeting with action-item VTODOs (created by `ActionItemExtractionService`)
- **AND** the Nextcloud Deck app is installed and the deck leaf is registered
- **WHEN** a participant opens the action-item tab on the meeting detail page
- **THEN** the registry-driven deck board bound to the meeting object renders one card per VTODO ActionItem
- **THEN** the card reflects the VTODO's title, assignee, due date, and status

#### Scenario: VTODO remains the source of truth

@e2e exclude the status write goes through the action-item API and never a second store; proven by tests/vitest/deckBoardLaneMove.spec.js (no second write store: a move writes only through the action-item API, never saveObject) (vitest); the deck card reflecting the VTODO is drawn by the registry and not tested

- **WHEN** an action item's status changes
- **THEN** the change is reflected on the authoritative VTODO record
- **THEN** the deck card reflects the VTODO state (the board is a projection, not a second store)

#### Scenario: Deck app not installed degrades gracefully

@e2e exclude the registry hides the board when Deck is absent and that code is in OpenRegister; no test runs a stack without Deck; the decision page keeps its own action items surface, proven in part by tests/vitest/deckLeafWidgets.spec.js (the decision page keeps an action item surface of its own) (vitest)

- **GIVEN** the Nextcloud Deck app is not installed
- **WHEN** a participant opens the meeting or decision detail page
- **THEN** the board tab is hidden and action items remain reachable via the Tasks app over the same VTODOs
- **THEN** no error is raised

### Requirement: REQ-AI-DECK-002 Delegation and reclaim map onto VTODO and audit
The system SHALL represent action-item delegation as a change of assignee on the VTODO (reflected as a card reassignment on the board) and SHALL record a reclaim by the original delegator as an OpenRegister audit event on the meeting/decision object. The system SHALL NOT persist a standalone in-app `Delegation` object for these semantics.

#### Scenario: Reassigning an action item

@e2e exclude not built as written: the migration folds a delegation onto the assignee, proven by tests/Unit/Service/ActionItemMigrationServiceTest.php (testADelegationFoldsOntoTheAssignee) (phpunit); the app has no screen to reassign an item to a substitute and no test moves a deck card between people

- **GIVEN** an action-item VTODO assigned to participant A
- **WHEN** the delegator reassigns it to substitute B
- **THEN** the VTODO ATTENDEE is updated to B and the deck card shows B as assignee

#### Scenario: Reclaim is recorded in the audit trail

@e2e exclude proven in part by tests/Unit/Service/ActionItemMigrationServiceTest.php (testAReclaimedDelegationReturnsToTheDelegator: a revoked delegation returns the item to the delegator) (phpunit); the OpenRegister audit event for a reclaim is not written by the app and no test asserts it

- **GIVEN** an action item currently assigned to a substitute
- **WHEN** the original delegator reclaims it
- **THEN** the assignee reverts to the delegator on the VTODO
- **THEN** an OpenRegister audit event records the reclaim against the meeting/decision object

### Requirement: REQ-AI-DECK-003 Migrate legacy Task/Delegation objects, archived not deleted
The system SHALL provide an idempotent migration that, for each existing in-app `Task` object, ensures a VTODO ActionItem and a corresponding deck card exist, and for each `Delegation` object applies the assignee/audit mapping, then archives the legacy `Task` and `Delegation` objects via OpenRegister's archival workflow without hard-deleting them.

#### Scenario: Legacy Task projected and archived

@e2e exclude a migration with no screen; the VTODO with its fields, the marker and the archive are proven by tests/Unit/Service/ActionItemMigrationServiceTest.php (testALegacyTaskBecomesAVtodoThenIsMarkedAndArchived) (phpunit); the card on the bound board is drawn by the registry and not tested

- **GIVEN** an in-app `Task` object with no corresponding VTODO
- **WHEN** the migration runs
- **THEN** a VTODO ActionItem is created from the Task and a deck card appears on the bound board
- **THEN** the legacy `Task` object is set to an archived state and remains queryable for audit

#### Scenario: Migration is idempotent
@e2e exclude a data migration with no screen; proven by tests/Unit/Service/ActionItemMigrationServiceTest.php (testARerunCreatesNoDuplicate: a re-run creates no second VTODO for an already-migrated object) (phpunit)
- **GIVEN** the migration has already run
- **WHEN** it runs again
- **THEN** no duplicate VTODOs or deck cards are created and already-archived objects are skipped

### Requirement: REQ-AI-DECK-004 Creation paths write VTODOs, not an app-local store
Every action-item creation path (meeting/decision extraction, minutes follow-ups, MCP tools) SHALL
create or update a CalDAV VTODO ActionItem as the authoritative record. The system SHALL NOT create
action items via `ObjectService.saveObject(schema: 'ActionItem')` into an app-local store. The
`ActionItem` schema SHALL be retained as a read-only projection of the VTODOs (not a write target);
app-side writes to it SHALL be rejected.

#### Scenario: Extraction creates a VTODO
- GIVEN minutes from which action items are extracted
- WHEN `ActionItemExtractionService` saves a confirmed candidate
- THEN a CalDAV VTODO ActionItem is created (title / assignee / dueDate / status)
- AND no app-local `ActionItem` object is written as the authoritative record.

@e2e exclude a server-side write path with no screen; proven by tests/Unit/Service/ActionItemExtractionServiceTest.php (testSaveExtractedWritesEachConfirmedCandidate: title, assignee, due date and status go to ActionItemWriter, the service holds no ObjectService) and tests/Unit/Service/ActionItemWriterTest.php (testCreateMapsTheItemOntoATask: the VTODO is created through TaskService) (phpunit)

#### Scenario: Projection rejects writes
- GIVEN the read-only `ActionItem` projection
- WHEN any code path attempts to write/update an `ActionItem` object directly
- THEN the write is rejected (the VTODO remains the only authoritative write path).

@e2e exclude a register declaration with no screen; proven by tests/Unit/Settings/ActionItemProjectionRegisterTest.php (testTheProjectionIsDeclaredReadOnly: the action-item object source is readOnly, OpenRegister refuses the write) (phpunit)

#### Scenario: Deck leaf is registered and renders the board

@e2e exclude the manifest places the deck leaf on the meeting and decision pages, proven by tests/vitest/deckLeafWidgets.spec.js (places the deck leaf widget) (vitest); the board and its cards are drawn by the registry, which no test renders

- GIVEN the Deck app is installed and a meeting has action-item VTODOs
- WHEN the meeting/decision detail action-items tab opens
- THEN the registry-driven Deck board (leaf `deck`, bound to the object) renders one card per VTODO.

### Requirement: REQ-AI-DECK-005 Dashboard/KPIs count the authoritative source
The "Open action items" KPI and any action-item list/filter SHALL count VTODO-backed action items
(or their read-only projection), not the retired app-local write store.

#### Scenario: KPI reflects VTODO-backed items

@e2e exclude the lists and counts read the action-item schema, which is the read-only projection of the VTODOs, proven by tests/vitest/deckLeafWidgets.spec.js (the action item lists read the action-item schema) (vitest); the dashboard KPI itself is drawn by the library and not tested here

- GIVEN action items exist as VTODOs (projected)
- WHEN the dashboard "Open action items" KPI computes
- THEN its count is over the VTODO-backed source, consistent with the deck board.

### Requirement: REQ-AI-DECK-006 Virtual-schema-over-leaf is an OpenRegister capability
OpenRegister SHALL provide the mechanism that exposes a non-OR-native source (a CalDAV VTODO
collection, or any leaf-integration entity) as queryable OpenRegister objects, as a virtual /
projected-objects capability. Decidiq's read-only `ActionItem` projection SHALL be a thin
declarative binding to that capability and SHALL NOT implement a bespoke CalDAV-to-OR copier. Where
the capability is not yet present in OpenRegister, this change MUST depend on an OpenRegister change
adding it.

#### Scenario: Projection binds to the OR capability
- GIVEN the read-only `ActionItem` projection
- WHEN it is queried (e.g. by the dashboard KPI)
- THEN it resolves via the OpenRegister virtual-schema-over-leaf capability bound to the VTODO source,
  not via decidiq-local copy/sync code.

@e2e exclude a register declaration with no screen; proven by tests/Unit/Settings/ActionItemProjectionRegisterTest.php (testTheProjectionIsBoundToTheVtodoSource: provider caldav-vtodo, nothing else declared, no local lifecycle) (phpunit)

### Requirement: REQ-AI-DECK-007 Deck-board surface for action items
The meeting and decision detail SHALL offer a Deck-board view of that object's action items when the
Nextcloud Deck app is installed, rendering one card per action-item VTODO (the read-only projection),
grouped into status lanes. The board SHALL be resolved via the OpenRegister integration-registry Deck
leaf (ADR-019), not a bespoke board store, and SHALL read the same `action-item` projection scoped to
the current meeting/decision.

#### Scenario: Board shows the object's action items as cards

@e2e exclude the registry draws the board; the lane for each status is proven by tests/vitest/deckProjection.spec.js (maps canonical statuses, folds unknown statuses onto open) (vitest); no test renders the cards or the filter to the current meeting

- GIVEN a meeting/decision with action-item VTODOs and the Deck app installed
- WHEN the action-items surface renders
- THEN each action item appears as a Deck card in the lane matching its `taskStatus`
- AND only action items linked to the current meeting/decision are shown.

#### Scenario: Lanes follow the canonical statuses
@e2e exclude the board's lane mapping, not a page state; proven by tests/vitest/deckProjection.spec.js (maps canonical statuses, folds unknown/legacy statuses onto open, exposes lanes in display order) (vitest)
- GIVEN action items with statuses open / in-progress / done (and any legacy value)
- WHEN the board renders
- THEN cards are grouped into `open`, `in-progress`, and `done` lanes
- AND any other/legacy status is shown in the `open` lane.

### Requirement: REQ-AI-DECK-008 Board mutations use the VTODO write path
Moving a card between lanes or completing it SHALL update the action item through the existing
`/api/action-items/{uid}` endpoint (ActionItemWriter → CalDAV TaskService), keeping the VTODO
authoritative. The board SHALL NOT write to a Deck-native or app-local store.

#### Scenario: Drag to a lane updates the VTODO
@e2e exclude the board's write, not a page state; proven by tests/vitest/deckBoardLaneMove.spec.js (drag to a lane updates the VTODO: updateActionItem with taskStatus in-progress, the card stays; on a failed write it returns to open) (vitest)
- GIVEN an action item in the `open` lane
- WHEN a user moves its card to `in-progress`
- THEN `/api/action-items/{uid}` is called with `taskStatus: in-progress`
- AND on success the card stays in `in-progress`; on failure it returns to `open` (optimistic rollback).

#### Scenario: No second write store
@e2e exclude the board's write, not a page state; proven by tests/vitest/deckBoardLaneMove.spec.js (no second write store: a move writes only through the action-item API, never saveObject) (vitest)
- GIVEN any board mutation (move, complete)
- WHEN it is applied
- THEN the only persisted write is the VTODO update; no Deck-native or `saveObject('action-item')` write occurs.

### Requirement: REQ-AI-DECK-009 Graceful degradation when Deck is absent
When the Deck app is not installed/enabled, the action-items surface SHALL fall back to the existing
table tab (`DecisionActionItemsTab`) over the same projection and write endpoints, with no error and
no loss of create/edit/delete.

#### Scenario: No Deck app → table fallback

@e2e exclude the decision page keeps the action items surface, proven in part by tests/vitest/deckLeafWidgets.spec.js (the decision page keeps an action item surface of its own) (vitest); no test runs a stack without Deck or creates, edits and deletes through it

- GIVEN the Deck app is not enabled (e.g. only core `dav` present)
- WHEN the action-items surface renders
- THEN the existing table tab is shown (not an error/blank)
- AND create/edit/delete continue to work via `/api/action-items`.

### Requirement: REQ-AI-DECK-010 Per-user legacy-to-VTODO migration
The system SHALL provide a per-user, idempotent migration that projects legacy app-local action-item
data (`task`, `delegation`, and pre-projection `ActionItem` objects) onto authoritative CalDAV VTODOs
in the owning user's calendar (via the action-item VTODO write path), so the data surfaces through the
read-only `action-item` projection. The migration SHALL run with each owning user's context (NOT a
repair step) and SHALL be resumable; absence of legacy data SHALL be a clean no-op.

#### Scenario: Legacy task becomes the user's VTODO

@e2e exclude a migration with no screen; proven by tests/Unit/Service/ActionItemMigrationServiceTest.php (testALegacyTaskBecomesAVtodoThenIsMarkedAndArchived: the VTODO is created in the owner's calendar with the fields mapped; testAnotherOwnersObjectsAreLeftAlone) (phpunit)

- GIVEN a legacy `task` owned by user U with title/assignee/dueDate/status
- WHEN the migration runs for U
- THEN a VTODO action item is created in U's calendar with those fields mapped
- AND it appears in the read-only `action-item` projection scoped to U.

#### Scenario: No legacy data is a no-op

@e2e exclude a migration step with no screen; proven by tests/Unit/Service/ActionItemMigrationServiceTest.php (testNoLegacyDataIsANoOp) (phpunit)
- GIVEN an instance with no legacy `task`/`delegation`/`ActionItem` objects
- WHEN the migration runs
- THEN it completes successfully creating nothing and logs a no-op result.

### Requirement: REQ-AI-DECK-011 Idempotent, archive-not-delete
The migration SHALL mark each migrated legacy object (e.g. `_migratedToVtodo` + the created VTODO uid)
and SHALL skip already-marked objects on re-run, creating no duplicate VTODOs. Legacy objects SHALL be
soft-archived (never hard-deleted) and only AFTER their VTODO is confirmed created.

#### Scenario: Re-run creates no duplicates
@e2e exclude a data migration with no screen; proven by tests/Unit/Service/ActionItemMigrationServiceTest.php (testARerunCreatesNoDuplicate: a legacy object already marked finds its VTODO and no second one is created) (phpunit)
- GIVEN a legacy object already migrated (marked)
- WHEN the migration runs again
- THEN no second VTODO is created for it and it is skipped.

#### Scenario: Archive only after VTODO confirmed
@e2e exclude a data migration with no screen; proven by tests/Unit/Service/ActionItemMigrationServiceTest.php (testAFailedWriteLeavesTheLegacyObjectIntact: a failed VTODO write neither marks nor archives; testALegacyTaskBecomesAVtodoThenIsMarkedAndArchived: after success the legacy object is soft-deleted with permanent false) (phpunit)
- GIVEN a legacy object being migrated
- WHEN VTODO creation fails
- THEN the legacy object is NOT archived and is left for retry
- AND when creation succeeds THEN the legacy object is soft-archived (recoverable), not hard-deleted.

### Requirement: REQ-AI-DECK-012 Delegation folds onto the VTODO assignee
A legacy `delegation` SHALL be applied as the assignee (and an audit note) on the target action item's
VTODO rather than creating a separate VTODO, preserving who the item is currently delegated to.

#### Scenario: Delegation reassigns the VTODO

@e2e exclude a migration rule with no screen; proven by tests/Unit/Service/ActionItemMigrationServiceTest.php (testADelegationFoldsOntoTheAssignee: assignee set with an audit note, no VTODO created for the delegation) (phpunit)

- GIVEN a legacy `delegation` retargeting action item A to person P
- WHEN the migration runs
- THEN A's VTODO assignee is set to P (with an audit note), and no standalone VTODO is created for the delegation.
