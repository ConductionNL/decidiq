---
status: in-progress
status-note: In progress 2026-08-19 via organisation-facet-composition (GovernanceBodyDetail becomes the ADR-004 v2 Organisation hub — retirement schedule, term rules, integrity declarations, shared-body participation, and factions composed onto the detail page as declarative object-list widgets).
openspec-changes:
  - organisation-facet-composition
---

# governance-body-crud Specification

## Purpose
Provides full create, read, update, and delete management of GovernanceBody objects. Bodies are shown in a paginated, searchable, filterable list, created and edited through schema-driven form dialogs with required-field validation, and deleted with confirmation. The detail page renders a body's properties alongside its linked Meetings and Participants and an object sidebar with Files, Notes, Tags, Tasks, and Audit Trail tabs.

## Requirements

### Requirement: Governance body list view
The app SHALL display all GovernanceBody objects in a paginated, searchable list using `CnIndexPage` with `useListView`.

@e2e exclude basic list rendering is exercised by tests/e2e/spec-coverage/governance-body.spec.ts ("governance bodies list renders with Add GovernanceBody button" — asserts the "Showing N of N" indicator), but that test is tagged to the admin-settings spec and does not assert the specific columns (bodyType/domain/termEnd) or drive the bodyType filter/pagination controls this spec's scenarios name — no e2e file carries an @e2e tag for these exact scenario ids. The list manifest contract (index page at /governance-bodies, columns name, bodyType, domain, termEnd, lens filters only over declared bodyType values) is proven by tests/vitest/governanceBodyListManifest.spec.js (vitest).

#### Scenario: User views governance body list
@e2e tests/e2e/governance-body-list-and-create.spec.ts
- **WHEN** the user navigates to `/governance-bodies`
- **THEN** a list of GovernanceBody objects is shown with columns for name, bodyType, domain, and termEnd

#### Scenario: User filters by body type
@e2e tests/e2e/governance-body-list-and-create.spec.ts
- **WHEN** the user applies a filter on the `bodyType` field via `CnFilterBar`
- **THEN** only GovernanceBody objects matching the selected bodyType are shown

#### Scenario: Governance body list is paginated
- **WHEN** there are more governance bodies than the page size
- **THEN** `CnPagination` is shown and the user can navigate to other pages

### Requirement: Create a governance body
The app SHALL allow users to create a new GovernanceBody object via a schema-driven form dialog.

@e2e exclude the create dialog opening + required-field validation (Create button disabled until name/domain/bodyType are filled) is exercised by tests/e2e/spec-coverage/governance-body.spec.ts ("Create GovernanceBody dialog opens with name, bodyType and domain required fields"), but that test cancels rather than submits and is tagged to the admin-settings spec — the actual save-and-persist path (`governance-body-is-saved-successfully`) has no e2e assertion at all; no e2e file carries an @e2e tag for these exact scenario ids.

#### Scenario: User opens create dialog
@e2e tests/e2e/governance-body-list-and-create.spec.ts
- **WHEN** the user clicks the add button on the governance bodies list
- **THEN** a `CnFormDialog` opens with fields for name, bodyType, domain, votingDefault, quorumRule, termStart, and termEnd

#### Scenario: Governance body is saved successfully
@e2e tests/e2e/governance-body-list-and-create.spec.ts
- **WHEN** the user fills in all required fields (name, bodyType, domain) and clicks save
- **THEN** the GovernanceBody is persisted via `ObjectService.saveObject()` and appears in the list

#### Scenario: Validation prevents save without required fields
@e2e tests/e2e/governance-body-list-and-create.spec.ts
- **WHEN** the user submits the form with `name` or `bodyType` empty
- **THEN** the form shows a validation error and the object is not saved

### Requirement: View governance body detail
The app SHALL display a detail view for a GovernanceBody including its properties,
linked Meetings, linked Participants, and — per ADR-004 v2's Organisation cluster —
the body's retirement schedule, term rule, integrity declarations (other positions
and gifts), shared-body participation, and factions, each rendered as a filtered
`object-list` widget scoped to the body's own object id against that register's
existing scoping field. This detail page is the "Organisation" hub: a griffier no
longer has to leave it to find a body's retirement schedule, term rule, or
integrity register.

#### Scenario: User opens a governance body detail page
- **WHEN** the user clicks a row in the governance bodies list
- **THEN** the router navigates to `/governance-bodies/:id` and `CnDetailPage` renders the body's properties


#### Scenario: Related Meetings shown in detail

@e2e exclude the page's Meetings widget lists meeting objects filtered to this body, proven in part by tests/vitest/governanceBodyFacets.spec.js (a body's page lists the objects that name it) (vitest); the rows are fetched and drawn by the library's object list, which no test renders

- **WHEN** the governance body detail page loads
- **THEN** a `CnDetailCard` section lists the Meetings linked to this GovernanceBody via OpenRegister relations


#### Scenario: Related Participants shown in detail
- **WHEN** the governance body detail page loads
- **THEN** a `CnDetailCard` section lists the Participants linked to this GovernanceBody, showing displayName and role


#### Scenario: CnObjectSidebar is available

@e2e exclude not built as written: the sidebar offers only the History tab (the audit trail), not Files, Notes, Tags and Tasks tabs, proven by tests/vitest/governanceBodyFacets.spec.js (offers the history tab in the sidebar and no other) (vitest)

- **WHEN** the user is on the governance body detail page
- **THEN** `CnObjectSidebar` is rendered with Files, Notes, Tags, Tasks, and Audit Trail tabs


#### Scenario: Retirement schedule shown on the body detail page

@e2e exclude the page places a custom widget titled 'Step-down schedule', not 'Retirement schedule', proven in part by tests/vitest/governanceBodyFacets.spec.js (a body's page has a custom surface for the facets that need one) (vitest); what it lists is not asserted by any test

- **GIVEN** a GovernanceBody with a generated `rooster-van-aftreden` (`body` = the body's object id)
- **WHEN** the user views the GovernanceBody detail page
- **THEN** a "Retirement schedule" widget lists the body's `rooster-van-aftreden` object(s)
- **AND** clicking a row navigates to `RoosterDetail`, which shows the ordered term entries


#### Scenario: No retirement schedule yet

@e2e exclude the empty state is the step-down widget's own and the vitest environment cannot render it; the widget is placed on the page, proven by tests/vitest/governanceBodyFacets.spec.js (vitest)

- **GIVEN** a GovernanceBody with no `rooster-van-aftreden` object
- **WHEN** the user views the GovernanceBody detail page
- **THEN** the "Retirement schedule" widget shows its empty state, not an error


#### Scenario: Term rule shown read-only on the body detail page

@e2e exclude not built as written: the body page has no 'Term rules' widget over termijn-regeling objects; no test can prove it until it is built

- **GIVEN** a GovernanceBody with one or more `termijn-regeling` objects (`body` = the body's object id)
- **WHEN** the user views the GovernanceBody detail page
- **THEN** a "Term rules" widget lists the body's `termijn-regeling` object(s) with no inline create or edit action
- **AND** clicking a row navigates to `TermijnRegelingDetail`, where the rule is editable


#### Scenario: Integrity declarations shown on the body detail page

@e2e exclude the page has an 'Other positions' widget over ancillary-position and a 'Gifts' widget over declared-gift, each filtered to this body, proven in part by tests/vitest/governanceBodyFacets.spec.js (a body's page lists the objects that name it) (vitest); the rows are fetched and drawn by the library's object list, which no test renders

- **GIVEN** a GovernanceBody with `nevenfunctie` and `geschenk` objects scoped to it (`governanceBody` = the body's object id)
- **WHEN** the user views the GovernanceBody detail page
- **THEN** an "Other positions" widget lists the body's `nevenfunctie` objects and a "Gifts" widget lists the body's `geschenk` objects
- **AND** clicking a row in either navigates to that object's own detail page (`NevenfunctieDetail` / `GeschenkDetail`)


#### Scenario: Shared-body participation shown on the body detail page

@e2e exclude the page places a custom 'Participating organisations' widget, proven in part by tests/vitest/governanceBodyFacets.spec.js (a body's page has a custom surface for the facets that need one) (vitest); what it lists is not asserted by any test

- **GIVEN** a GovernanceBody with `bodyType=shared-body` and `body-participation` objects referencing it (`sharedBody` = the body's object id)
- **WHEN** the user views the GovernanceBody detail page
- **THEN** a "Participating organisations" widget lists the participating `body-participation` objects
- **AND** a "Zienswijze rounds" widget lists the body's `zienswijzeronde` objects (`sharedBody` = the body's object id)


#### Scenario: A body's own participations in shared bodies are shown

@e2e exclude the page's 'Shared-body participations' widget lists body-participation objects whose participant is this body, proven in part by tests/vitest/governanceBodyFacets.spec.js (a body's page lists the objects that name it) (vitest); the rows are fetched and drawn by the library's object list, which no test renders

- **GIVEN** a GovernanceBody that itself participates in one or more shared bodies (`body-participation.participant` = the body's object id)
- **WHEN** the user views the GovernanceBody detail page
- **THEN** a "Shared-body participations" widget lists those `body-participation` objects


#### Scenario: Factions shown on a body's detail page

@e2e exclude the page's 'Factions' widget lists governance-body objects of type faction whose parentBody is this body, proven in part by tests/vitest/governanceBodyFacets.spec.js (a body's page lists the objects that name it) (vitest); the rows are fetched and drawn by the library's object list, which no test renders

- **GIVEN** one or more `GovernanceBody` objects with `bodyType=faction` and `parentBody` set to this body's object id
- **WHEN** the user views this GovernanceBody's detail page
- **THEN** a "Factions" widget lists those child `GovernanceBody` objects
- **AND** clicking a row navigates to that faction's own `GovernanceBodyDetail` page

#### Scenario: No facet widget errors when its register is empty for this body

@e2e exclude each facet widget is declared and placed in the layout, proven in part by tests/vitest/governanceBodyFacets.spec.js (vitest); the empty state each one shows is drawn by the library and no test renders it

- **GIVEN** a GovernanceBody with no `nevenfunctie`, `geschenk`, `body-participation`, `zienswijzeronde`, or faction-`bodyType` child objects referencing it
- **WHEN** the user views the GovernanceBody detail page
- **THEN** every added facet widget renders its own empty state and the page does not error


### Requirement: Edit a governance body
The app SHALL allow users to edit an existing GovernanceBody object.

@e2e exclude no current e2e test opens the Edit dialog on a GovernanceBody or asserts a persisted change; genuine coverage gap tracked as e2e debt in ConductionNL/decidiq#1277.

#### Scenario: User edits a governance body
- **WHEN** the user clicks the Edit button on the governance body detail page
- **THEN** a `CnFormDialog` opens pre-populated with the current data

#### Scenario: Changes are persisted
- **WHEN** the user modifies fields and clicks save
- **THEN** the GovernanceBody is updated via `ObjectService.saveObject()` and the detail view reflects the changes

### Requirement: Delete a governance body
The app SHALL allow users to delete a GovernanceBody object with confirmation.

@e2e exclude no current e2e test drives the delete (or delete-cancel) flow for a GovernanceBody; genuine coverage gap tracked as e2e debt in ConductionNL/decidiq#1277.

#### Scenario: User deletes a governance body
- **WHEN** the user clicks Delete and confirms in `CnDeleteDialog`
- **THEN** the GovernanceBody is removed via `ObjectService.deleteObject()` and the user is redirected to the list

#### Scenario: Delete is cancelled
- **WHEN** the user cancels the delete dialog
- **THEN** the GovernanceBody is not deleted
