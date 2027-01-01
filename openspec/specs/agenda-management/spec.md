---
status: done
status-note: 2026-06-12 — the three audit gaps (statutory ALV agenda-item enforcement, hierarchical sub-items, meeting document-package assembly) closed by meeting-agenda-gaps-v1 (agendaRules statutory warning in AgendaBuilder + MeetingAgendaTab, additive AgendaItem.parentItem with nested rendering + grouped reorder, MeetingPackageService + "Assemble meeting package" action). Earlier requirements built via agenda-builder/-item-crud/-live-management/-publication + meeting-agenda capabilities. Known soft spot — the "agenda exceeds scheduled meeting length" warning shows total duration only, no exceed-comparison.
---

# Agenda Management Specification

## Purpose

Agenda management handles the creation, ordering, and conduct of meeting agendas. An agenda is a structured list of items to be discussed at a meeting, each with a type (informational, discussion, decision), allocated time, and attached documents. The system supports drag-and-drop reordering, legally required items for specific meeting types (e.g., ALV statutory items), and real-time agenda tracking during meetings.

**Standards**: Schema.org (`ItemList`, `ListItem`), Akoma Ntoso (`debateSection`, `pointOfOrder`), OpenRaadsinformatie (`AgendaPunt`)
**Feature tier**: MVP

## Data Model

See [ARCHITECTURE.md](../../docs/ARCHITECTURE.md) for the full AgendaItem entity definition including property tables, Schema.org mappings, and OpenRaadsinformatie alignment.

## Requirements

---

### Requirement: Agenda Item Creation

The system MUST support creating agenda items with a title, type (informational, discussion, decision), description, allocated time, presenter, and attached documents. Agenda items MUST be stored as OpenRegister objects in the `decidesk` register using the `agendaItem` schema.

**Feature tier**: MVP

#### Scenario: Create a decision agenda item

- GIVEN a user preparing an agenda for the board meeting
- WHEN they add an agenda item with title "Approve Q1 Budget", type "decision", allocated time 20 minutes, and presenter "CFO"
- THEN the system MUST create an OpenRegister object with the `agendaItem` schema
- AND the item MUST appear at the end of the agenda list
- AND the item MUST have a sequential order number

#### Scenario: Create an informational agenda item with documents

- GIVEN a user preparing a meeting agenda
- WHEN they add an agenda item with title "Management Report" and type "informational" and attach a PDF document
- THEN the document MUST be linked to the agenda item via Nextcloud Files
- AND meeting participants MUST be able to access the document

#### Scenario: Submit a member proposal for the agenda

- GIVEN a member of a governing body with an upcoming meeting
- WHEN they submit a motion or proposal for the agenda with title and supporting arguments
- THEN the proposal MUST be submitted for chair review
- AND the chair MUST be notified of the pending proposal
- AND the chair MUST be able to accept or reject the agenda addition

---

### Requirement: Agenda Ordering and Structure

The system MUST support drag-and-drop reordering of agenda items. The system MUST enforce legally required items for specific meeting types (e.g., ALV must include annual report, financial statements, kascommissie report, board elections) by warning about — and listing — the missing statutory items whenever a `general_assembly` agenda is incomplete. Sub-items MUST be supported for grouping related topics: an additive `parentItem` property on AgendaItem nests an item under its parent, sub-items render nested with their own type and allocated time, and reordering keeps children grouped under their parent (the flattened parent→children order is persisted through the existing reorder endpoint).

**Feature tier**: MVP

#### Scenario: Reorder agenda items via drag-and-drop

- GIVEN a meeting agenda with 5 items
- WHEN the user drags item 4 to position 2
- THEN the order numbers MUST update automatically for all items
- AND the new order MUST persist immediately

#### Scenario: Enforce legally required ALV agenda items
@e2e exclude the rule is a function with no screen of its own; proven by tests/vitest/agendaRules.spec.js (reports all eight statutory items for an empty ALV agenda; matches case-insensitively on en + nl synonyms; reports only the genuinely missing items; returns nothing for non-ALV meeting types) (vitest); the prompt and warning styling in the builder need the builder on a provisioned instance


- GIVEN a meeting of type "general_assembly" for an association
- WHEN the user creates the agenda
- THEN the system MUST prompt to include required items: opening, approval of previous minutes, annual report, financial statements, kascommissie report, board elections, any other business, closing
- AND missing required items MUST be highlighted with a warning

#### Scenario: Group agenda items with sub-items

- GIVEN an agenda item "Committee Reports"
- WHEN the user adds sub-items "Finance Committee" and "Audit Committee"
- THEN the sub-items MUST appear nested under the parent item
- AND each sub-item MUST have its own allocated time, type, and presenter

#### Scenario: Sub-items stay grouped under their parent when reordering

@e2e exclude pure ordering arithmetic; covered by agendaRules vitest (buildAgendaTree + flattenTree) — the nesting surface itself is asserted by the sub-item e2e test

- GIVEN an agenda where "Committee Reports" has two sub-items
- WHEN the user moves another top-level item above "Committee Reports"
- THEN the sub-items MUST keep following their parent in the persisted order
- AND sub-items MUST only reorder within their own sibling group

### Requirement: Agenda Time Management

The system MUST calculate total meeting duration from individual item allocations. The system MUST warn when total allocated time exceeds a configured meeting length. During meetings, the system MUST track time spent per agenda item.

**Feature tier**: MVP

#### Scenario: Calculate total agenda duration
@e2e exclude the builder shows 'Total duration: N min' and does not format hours, compare with the scheduled duration or warn when the agenda is too long, so '1 hour 20 minutes' and the 20-minute warning are not built; the sum itself is proven by tests/vitest/agendaBuilderDuration.spec.js (vitest) once that spec is merged


- GIVEN agenda items with allocated times of 10, 20, 15, 30, and 5 minutes
- WHEN the user views the agenda summary
- THEN the total duration MUST be displayed as "1 hour 20 minutes"
- AND if the meeting is scheduled for 1 hour, a warning MUST indicate the agenda exceeds the scheduled duration by 20 minutes

#### Scenario: Track time during meeting conduct

- GIVEN a meeting in progress on agenda item 3 of 5
- WHEN the allocated time for item 3 (15 minutes) has elapsed
- THEN the system MUST display a time-over indicator
- AND the chair MUST be able to extend the time or move to the next item

---

### Requirement: Agenda Document Package

The system MUST support assembling all agenda item documents into a single meeting package (vergaderstukken) for distribution to participants. Assembly MUST produce a structured folder in Nextcloud Files (one `NN - <item title>/` folder per agenda item, ordered by item number) with a generated table of contents, and unresolvable documents MUST be reported as skipped rather than failing the assembly.

**Feature tier**: MVP

#### Scenario: Assemble meeting package from agenda documents

- GIVEN a meeting with 5 agenda items, each with one or more attached documents
- WHEN the secretary triggers "Assemble meeting package"
- THEN the system MUST create a structured document package with a table of contents
- AND documents MUST be organized by agenda item number and title
- AND the package MUST be available for download and distribution via convocation

#### Scenario: Package assembly reports skipped documents instead of failing

@e2e exclude defensive file-copy semantics; covered by MeetingPackageServiceTest (PHPUnit) — the package action surface is asserted by the assemble-package e2e test

- GIVEN a meeting whose agenda items include a document that cannot be resolved
- WHEN the package is assembled
- THEN the assembly MUST complete successfully
- AND the unresolvable document MUST be listed in the `skipped` report

### Requirement: REQ-AMP-001 The meeting page asks the server for the caller's meeting roles

The app SHALL expose `GET /api/meetings/{meetingId}/my-roles`, answering `chair`, `secretary` and `admin` as booleans for the signed-in caller only. It SHALL read the roles through `ParticipantResolver::hasRole()`, the same resolver `AgendaAuthorizationGuard::requireChairOrAdmin()` uses, so the page shows a control exactly when the server would accept the call behind it.

#### Scenario: A secretary is recognised on the meeting page
@e2e tests/e2e/meeting-agenda-tools.spec.ts
- GIVEN Sanne is a participant of the council meeting of 14 October with role secretary
- WHEN her browser calls `GET /api/meetings/{meetingId}/my-roles`
- THEN the response is 200 with `chair: false`, `secretary: true`, `admin: false`

#### Scenario: Nobody is answered for someone else
@e2e tests/e2e/meeting-agenda-tools.spec.ts
- GIVEN no signed-in session
- WHEN the endpoint is called
- THEN the response is 401 and names no roles

### Requirement: REQ-AMP-002 A chair or secretary reorders the agenda on the meeting page

The agenda widget on the meeting page SHALL let a chair, a secretary or an admin put agenda items in a new order by dragging a row, and SHALL offer Move up and Move down on every row as the keyboard alternative. A parent item SHALL carry its sub-items along. The new order SHALL be saved in one call to `PUT /api/agendas/{meetingId}/reorder`. Users without one of these roles SHALL see no drag handle and no move actions.

#### Scenario: The chair drags an item to the top
@e2e tests/e2e/meeting-agenda-tools.spec.ts
- GIVEN the chair opens the meeting page of a meeting with items 1 Opening, 2 Minutes, 3 Budget
- WHEN she drags Budget above Opening
- THEN the agenda reads 1 Budget, 2 Opening, 3 Minutes after a reload

#### Scenario: A secretary moves an item with the keyboard
@e2e tests/e2e/meeting-agenda-tools.spec.ts
- GIVEN the secretary focuses the row Minutes
- WHEN he chooses Move up
- THEN Minutes becomes item 1 and the order is saved

#### Scenario: A member cannot reorder
@e2e tests/e2e/meeting-agenda-tools.spec.ts
- GIVEN a council member without the chair or secretary role
- WHEN he opens the meeting page
- THEN the agenda shows no drag handle and no Move up or Move down action

### Requirement: REQ-AMP-003 Every agenda row opens its item page

Each row of the agenda widget SHALL carry an Open action that goes to the agenda item page (`/agenda-items/{id}`), where the item's documents are attached. Clicking the row itself SHALL keep opening the edit form.

#### Scenario: A clerk attaches a paper to one item
@e2e tests/e2e/meeting-agenda-tools.spec.ts
- GIVEN the clerk sees the agenda of next week's committee meeting
- WHEN she chooses Open on the row Budget 2027
- THEN the agenda item page opens with its Documents widget, and a file she adds there is listed on that item only

### Requirement: REQ-AMP-004 The meeting page links the live meeting screen

The agenda widget header SHALL show an Open live meeting button to a chair, a secretary or an admin, going to `/meetings/{id}/live`. Other users SHALL not see it.

#### Scenario: The chair starts running the meeting
@e2e tests/e2e/meeting-agenda-tools.spec.ts
- GIVEN the chair opens the meeting page on the evening of the meeting
- WHEN she chooses Open live meeting
- THEN the live meeting screen of that meeting opens

#### Scenario: A member does not see the button
@e2e tests/e2e/meeting-agenda-tools.spec.ts
- GIVEN a member without the chair or secretary role
- WHEN he opens the meeting page
- THEN no Open live meeting button is shown

### Requirement: REQ-OPDF-001 An Office paper added to a meeting or agenda item is converted to PDF

When a Word, Excel, PowerPoint or OpenDocument file is added to the files of a decidiq agenda item or meeting, the app SHALL queue a background conversion to PDF through filinq's `PdfConversionService`. The PDF SHALL be written beside the original, and the object SHALL record the source, the PDF and the backend that converted it in `paperRenditions`. The upload itself SHALL never wait for the conversion.

#### Scenario: A clerk adds a Word paper
- GIVEN the agenda item Begroting 2027 of the council meeting
- WHEN the griffier adds "Programmabegroting 2027.docx" to its documents
- THEN within a few minutes "Programmabegroting 2027.pdf" appears beside it and the item records the pair
- @e2e exclude needs filinq and a background job run; covered by OfficePaperAddedListenerTest (the real NodeCreatedEvent) and ConvertPaperToPdfJobTest

#### Scenario: A file outside decidiq is left alone
- GIVEN a user saves a spreadsheet in his own Files folder
- WHEN the file is created
- THEN decidiq queues no conversion
- @e2e exclude nothing visible happens; covered by OfficePaperAddedListenerTest (folder not named after a decidiq object)

### Requirement: REQ-OPDF-002 A failed or impossible conversion is visible and the original stays

When filinq cannot convert a file, the app SHALL keep the original, record the failure with the reason filinq gives, and show it to the secretariat with a Try again action. When filinq is not installed the app SHALL convert nothing and SHALL not report an error on the item.

#### Scenario: A spreadsheet cannot be converted
@e2e tests/e2e/office-papers-to-pdf.spec.ts
- GIVEN filinq reports that no backend could convert "Bijlage investeringen.xlsx"
- WHEN the griffier opens the agenda item
- THEN she sees the spreadsheet with "Not converted: no backend could convert this file" and a Try again action

### Requirement: REQ-OPDF-003 Members read and download the PDF

Where a paper has a PDF rendition, the agenda item page SHALL show the PDF as the paper, and the meeting package SHALL bundle the PDF instead of the original. The secretariat SHALL still be offered the original.

#### Scenario: A member opens the paper
@e2e tests/e2e/office-papers-to-pdf.spec.ts
- GIVEN "Programmabegroting 2027.docx" was converted
- WHEN council member Pieter opens the agenda item
- THEN he sees one entry, Programmabegroting 2027, that opens the PDF

#### Scenario: The package carries the PDF
- GIVEN the same item
- WHEN the griffier assembles the meeting package
- THEN the package folder holds the PDF and not the Word file
- @e2e exclude package assembly writes to Files; covered by PaperRenditionFilterTest on MeetingPackageService's preference

### Requirement: REQ-OPDF-004 An administrator can switch automatic conversion off

The admin settings page SHALL offer a switch for automatic conversion, on by default, and SHALL say when filinq is not installed.

#### Scenario: Conversion is switched off
@e2e tests/e2e/office-papers-to-pdf.spec.ts
- GIVEN an administrator turns automatic conversion off
- WHEN a clerk adds a Word file to an agenda item
- THEN no PDF is made and the Word file is shown as the paper

### Requirement: REQ-AIDL-001 Incoming documents reach the agenda

The griffier SHALL see incoming documents that wait for a meeting and put one on a meeting agenda; the meeting page SHALL show the incoming documents on its agenda.

#### Scenario: putting a letter on the agenda
@e2e tests/e2e/incoming-documents.spec.ts
- GIVEN an incoming letter from a resident with no meeting
- WHEN griffier Anna presses Put on agenda and picks the council meeting of 14 October
- THEN the letter leaves the waiting list and the meeting shows it under incoming documents

## User Stories

1. **Board secretary creating AGM agenda**: As a board secretary, I want to create and manage the AGM agenda with drag-and-drop resolution ordering, so that I can efficiently prepare a compliant meeting agenda within statutory deadlines. (Source: intelligence DB #1)

2. **Chair composing ALV agenda**: As chair, I want to compose the ALV agenda ensuring all legally required items are included (annual report, financial statements, kascommissie report, board elections) so that the meeting is legally valid. (Source: intelligence DB #49)

3. **MT member submitting agenda item**: As an MT member, I want to submit agenda items with supporting documents through a structured form, so that the secretary can compile a complete and well-organized agenda. (Source: intelligence DB #87)

4. **Member submitting a motion for agenda**: As a member, I want to submit a motion or proposal for the ALV agenda with supporting arguments so that my topic is formally discussed and voted on. (Source: intelligence DB #54)

5. **Management assistant compiling agenda package**: As a management assistant, I want to compile submitted agenda items into a structured agenda and distribute the complete package to all MT members, so that everyone is prepared for the meeting. (Source: intelligence DB #88)

## Acceptance Criteria

- Agenda items are stored as OpenRegister objects with sequential ordering
- Drag-and-drop reordering persists immediately with automatic order number recalculation
- Legally required items are enforced per meeting type with warnings for missing items
- Time allocation is tracked per item with over-time warnings
- Meeting document packages can be assembled from agenda attachments
- Sub-items are supported for hierarchical agenda structure
- OpenRaadsinformatie `AgendaPunt` mapping is available
