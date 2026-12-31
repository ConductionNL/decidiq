# documents-as-agenda-items Specification

## Purpose
A document put before a governance body is an agenda item, and what kind it is, is configuration.

## Requirements

### Requirement: A routed document is an agenda item

The system SHALL record incoming correspondence and letters from an executive as `AgendaItem` rows whose `type` references an `AgendaItemType`.

Fields distinctive to a kind SHALL live in `AgendaItem.typeFields`.

The app SHALL NOT ship a schema, page or menu entry named after one organisation's word for its post.

#### Scenario: A works council records a letter from the board
@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/DocumentsAsAgendaItemsRegisterTest.php (testAWorksCouncilRecordsALetterFromTheBoardAsAnAgendaItem: a configured kind and a letter of that kind fit agenda-item-type and agenda-item, and the letter schemas are inactive) (phpunit)

- **WHEN** a works council configures a kind called "Brief van de bestuurder" and files one
- **THEN** it is an agenda item, and no council-specific schema is involved

### Requirement: A question about a document is a sub-item of it

A technical question SHALL be an `AgendaItem` whose `parentItem` is the item its letter became.

It SHALL NOT be a schema of its own: its parent reference was required, so it never had an identity without one.

#### Scenario: A question hangs off its letter
@e2e exclude a repair step with no screen; proven by tests/Unit/Migration/MigrateDocumentsToAgendaItemsTest.php (testAQuestionPointsAtItsCopiedLetter: the migrated question's parentItem is the id of the agenda item its letter became) (phpunit)

- **WHEN** a technical question about a letter is migrated
- **THEN** its `parentItem` names the agenda item the letter became, not the retired letter

### Requirement: Existing documents are carried across

A repair step SHALL copy every `ingekomen-stuk`, `raadsinformatiebrief` and `technische-vraag` row onto `agenda-item`, letters BEFORE questions.

It SHALL be idempotent, keyed on the SOURCE object's identifier held in `typeFields.migratedFromObject`, and SHALL NOT edit or delete any source row.

A title SHALL be truncated to fit while the full text is kept in `typeFields`.

#### Scenario: Rows survive the collapse

@e2e exclude a repair step, not a page; proven by tests/Unit/Migration/MigrateDocumentsToAgendaItemsTest.php (testAnIncomingDocumentBecomesAnAgendaItem: sender, category and lifecycle carried onto the agenda item) (phpunit)

- **WHEN** the repair step runs on an instance holding incoming documents
- **THEN** each is an agenda item carrying its sender, category and lifecycle

#### Scenario: Running twice changes nothing
@e2e exclude a repair step with no screen; proven by tests/Unit/Migration/MigrateDocumentsToAgendaItemsTest.php (testASecondRunCopiesNothing: a document already carried across writes no agenda item on the next run) (phpunit)

- **WHEN** the repair step runs a second time
- **THEN** no additional agenda item is created

#### Scenario: A long question keeps its text
@e2e exclude a repair step with no screen; proven by tests/Unit/Migration/MigrateDocumentsToAgendaItemsTest.php (testALongQuestionKeepsItsWholeText: a question over 250 characters gets a 250-character title and typeFields.question holds the whole text) (phpunit)

- **WHEN** a question longer than the title allows is migrated
- **THEN** the title is truncated and `typeFields.question` holds the whole thing

### Requirement: The superseded schemas are kept, not deleted

`IngekomenStuk`, `Raadsinformatiebrief` and `TechnischeVraag` SHALL remain declared with `active: false` and `hardDelete: false`.

#### Scenario: The old schemas still hold their rows

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/SupersededSchemasKeptRegisterTest.php (testTheSupersededSchemasStillHoldTheirRows with data set documents-as-agenda-items: declared, inactive, never hard-deleted) (phpunit)

- **WHEN** the change is applied
- **THEN** every source row is still readable under its original schema
