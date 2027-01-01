---
status: done
---

# agenda-item-crud Specification

## Purpose
Provides full create, read, update, and delete management of agenda items, each linked to a meeting. Users browse agenda items in a paginated, searchable list filterable by item type, create and edit them through schema-driven form dialogs, and view item details alongside the linked meeting and an object sidebar for files, notes, tags, tasks, and audit trail.

## Requirements

### Requirement: Agenda item list view
The app SHALL display all AgendaItem objects in a paginated, searchable list using `CnIndexPage` with `useListView`.

#### Scenario: User views agenda item list
@e2e tests/e2e/agenda-items-list-and-crud.spec.ts
- **WHEN** the user navigates to `/agenda-items`
- **THEN** a list of AgendaItem objects is shown with columns for orderNumber, title, itemType, estimatedDuration, and isRecurring

#### Scenario: Agenda items sorted by order number by default
@e2e tests/e2e/agenda-items-list-and-crud.spec.ts
- **WHEN** the agenda item list loads
- **THEN** items are displayed sorted ascending by `orderNumber`

#### Scenario: User filters by item type
@e2e tests/e2e/agenda-items-list-and-crud.spec.ts
- **WHEN** the user ticks an `itemType` value in the list's filter panel (itemType is facetable)
- **THEN** only AgendaItems of the selected type (informational, discussion, decision) are shown

### Requirement: Create an agenda item
The app SHALL allow users to create a new AgendaItem object via a schema-driven form dialog.

#### Scenario: User opens create dialog
@e2e tests/e2e/agenda-items-list-and-crud.spec.ts
- **WHEN** the user clicks the add button on the agenda items list
- **THEN** a `CnFormDialog` opens with fields for title, itemType, orderNumber, estimatedDuration, actualDuration, description, and isRecurring

#### Scenario: Agenda item is saved successfully
@e2e tests/e2e/agenda-items-list-and-crud.spec.ts
- **WHEN** the user fills in all required fields (title, itemType, orderNumber) and clicks save
- **THEN** the AgendaItem is persisted via `ObjectService.saveObject()` and appears in the list

#### Scenario: Validation prevents save without required fields
@e2e tests/e2e/agenda-items-list-and-crud.spec.ts
- **WHEN** the user submits the form with `title`, `itemType`, or `orderNumber` missing
- **THEN** the form displays a validation error and the object is not saved

### Requirement: View agenda item detail
The app SHALL display a detail view for a single AgendaItem with all properties and its linked Meeting.

#### Scenario: User opens an agenda item detail page
@e2e tests/e2e/agenda-items-list-and-crud.spec.ts
- **WHEN** the user clicks a row in the agenda items list
- **THEN** the router navigates to `/agenda-items/:id` and `CnDetailPage` renders the item's properties

#### Scenario: Linked meeting shown in detail
@e2e tests/e2e/agenda-items-list-and-crud.spec.ts
- **WHEN** the agenda item detail page loads and the item is linked to a Meeting
- **THEN** the item's data card shows the Meeting field with the linked meeting's title

#### Scenario: CnObjectSidebar is available
@e2e tests/e2e/agenda-items-list-and-crud.spec.ts
- **WHEN** the user is on the agenda item detail page
- **THEN** `CnObjectSidebar` opens from the page's More menu (Open sidebar) with a History tab holding the item's audit trail
- **AND** the item's documents show on the page itself (Documents card); emails, files and tasks are linked on the item's Integrations page, not in the sidebar

### Requirement: Edit an agenda item
The app SHALL allow users to edit an existing AgendaItem object.

#### Scenario: User edits an agenda item
@e2e tests/e2e/agenda-items-list-and-crud.spec.ts
- **WHEN** the user clicks the Edit button on the agenda item detail page
- **THEN** a `CnFormDialog` opens pre-populated with the current item data

#### Scenario: Changes are persisted
@e2e tests/e2e/agenda-items-list-and-crud.spec.ts
- **WHEN** the user modifies fields and clicks save
- **THEN** the AgendaItem is updated via `ObjectService.saveObject()` and the detail view reflects the new values

### Requirement: Delete an agenda item
The app SHALL allow users to delete an AgendaItem object with confirmation.

#### Scenario: User deletes an agenda item
@e2e tests/e2e/agenda-items-list-and-crud.spec.ts
- **WHEN** the user chooses Delete in the item's row actions on the agenda items list and confirms in `CnDeleteDialog`
- **THEN** the AgendaItem is removed via `ObjectService.deleteObject()` and its row disappears from the list

#### Scenario: Delete is cancelled
@e2e tests/e2e/agenda-items-list-and-crud.spec.ts
- **WHEN** the user cancels the delete dialog
- **THEN** the AgendaItem is not deleted and its row stays in the list
