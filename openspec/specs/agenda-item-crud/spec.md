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
- **WHEN** the user navigates to `/agenda-items`
- **THEN** a list of AgendaItem objects is shown with columns for orderNumber, title, itemType, estimatedDuration, and isRecurring
- @e2e exclude covered by tests/vitest/agendaItemCrudPages.spec.js 'lists agenda items at /agenda-items with the five named columns' (vitest): the list page and its columns are manifest configuration, so the shipped files are asserted; opening the page in a browser adds only the library's rendering

#### Scenario: Agenda items sorted by order number by default
- **WHEN** the agenda item list loads
- **THEN** items are displayed sorted ascending by `orderNumber`
- @e2e exclude covered by tests/vitest/agendaItemCrudPages.spec.js 'sorts ascending by orderNumber until the user picks another sort' (vitest): the default sort is manifest configuration, so the shipped files are asserted; opening the page in a browser adds only the library's rendering

#### Scenario: User filters by item type
- **WHEN** the user ticks an `itemType` value in the list's filter panel (itemType is facetable)
- **THEN** only AgendaItems of the selected type (informational, discussion, decision) are shown
- @e2e exclude covered by tests/vitest/agendaItemCrudPages.spec.js 'offers itemType as a facet with exactly the three types' (vitest): the facet is a register flag, so the shipped files are asserted; opening the page in a browser adds only the library's rendering

### Requirement: Create an agenda item
The app SHALL allow users to create a new AgendaItem object via a schema-driven form dialog.

#### Scenario: User opens create dialog
- **WHEN** the user clicks the add button on the agenda items list
- **THEN** a `CnFormDialog` opens with fields for title, itemType, orderNumber, estimatedDuration, actualDuration, description, and isRecurring
- @e2e exclude covered by tests/vitest/agendaItemCrudPages.spec.js 'has a field for each property the dialog names and does not hide any of them' (vitest): the form is generated from the schema, so the shipped files are asserted; opening the page in a browser adds only the library's rendering

#### Scenario: Agenda item is saved successfully
- **WHEN** the user fills in all required fields (title, itemType, orderNumber) and clicks save
- **THEN** the AgendaItem is persisted via `ObjectService.saveObject()` and appears in the list

#### Scenario: Validation prevents save without required fields
- **WHEN** the user submits the form with `title`, `itemType`, or `orderNumber` missing
- **THEN** the form displays a validation error and the object is not saved
- @e2e exclude covered by tests/vitest/agendaItemCrudPages.spec.js 'requires title, itemType and orderNumber and nothing else' (vitest): the form's required fields come from the schema, so the shipped files are asserted; opening the page in a browser adds only the library's rendering

### Requirement: View agenda item detail
The app SHALL display a detail view for a single AgendaItem with all properties and its linked Meeting.

#### Scenario: User opens an agenda item detail page
- **WHEN** the user clicks a row in the agenda items list
- **THEN** the router navigates to `/agenda-items/:id` and `CnDetailPage` renders the item's properties
- @e2e exclude covered by tests/vitest/agendaItemCrudPages.spec.js 'opens a row on the detail page at /agenda-items/:id' (vitest): the row route is manifest configuration, so the shipped files are asserted; opening the page in a browser adds only the library's rendering

#### Scenario: Linked meeting shown in detail
- **WHEN** the agenda item detail page loads and the item is linked to a Meeting
- **THEN** the item's data card shows the Meeting field with the linked meeting's title
- @e2e exclude covered by tests/vitest/agendaItemCrudPages.spec.js 'shows the linked meeting as a reference field in the data card' (vitest): the reference is declared in the schema and shown by the data widget, so the shipped files are asserted; opening the page in a browser adds only the library's rendering

#### Scenario: CnObjectSidebar is available
- **WHEN** the user is on the agenda item detail page
- **THEN** `CnObjectSidebar` opens from the page's More menu (Open sidebar) with a History tab holding the item's audit trail
- **AND** the item's documents show on the page itself (Documents card); emails, files and tasks are linked on the item's Integrations page, not in the sidebar
- @e2e exclude covered by tests/vitest/agendaItemCrudPages.spec.js 'opens the sidebar with a History tab that holds the audit trail' and 'links emails, files and tasks on the item's Integrations page, not in the sidebar' (vitest): the sidebar tabs are manifest configuration, so the shipped files are asserted; opening the page in a browser adds only the library's rendering

### Requirement: Edit an agenda item
The app SHALL allow users to edit an existing AgendaItem object.

#### Scenario: User edits an agenda item
- **WHEN** the user clicks the Edit button on the agenda item detail page
- **THEN** a `CnFormDialog` opens pre-populated with the current item data

#### Scenario: Changes are persisted
- **WHEN** the user modifies fields and clicks save
- **THEN** the AgendaItem is updated via `ObjectService.saveObject()` and the detail view reflects the new values

### Requirement: Delete an agenda item
The app SHALL allow users to delete an AgendaItem object with confirmation.

#### Scenario: User deletes an agenda item
- **WHEN** the user chooses Delete in the item's row actions on the agenda items list and confirms in `CnDeleteDialog`
- **THEN** the AgendaItem is removed via `ObjectService.deleteObject()` and its row disappears from the list

#### Scenario: Delete is cancelled
- **WHEN** the user cancels the delete dialog
- **THEN** the AgendaItem is not deleted and its row stays in the list
