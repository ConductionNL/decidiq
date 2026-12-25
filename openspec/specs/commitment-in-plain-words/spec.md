# commitment-in-plain-words Specification

## Purpose
A promise made to a governance body is named for what it is.

## Requirements

### Requirement: A commitment is named in plain words

`Commitment` SHALL record a promise made to a governance body in a meeting, tracked to settlement.

It SHALL use a qualified slug, because schema slugs are global on a shared OpenRegister and `commitment` belongs to another app.

The app SHALL NOT declare a schema named in one country's word for something every organisation does.

#### Scenario: A works council records a promise from the board
@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/PlainWordsCommitmentConfidentialityRegisterTest.php (testAWorksCouncilRecordsAPromiseFromTheBoard: the promise fits governance-commitment and toezegging is inactive) (phpunit)

- **WHEN** a director promises the works council a figure at a meeting
- **THEN** it is a commitment, and no Dutch-named schema is involved

### Requirement: Nothing live references the retired schema

`Raadsinformatiebrief.settledCommitment` and `TermijnagendaItem.originCommitment` SHALL reference the renamed schema.

A reference on an ALREADY RETIRED schema need not be repointed.

#### Scenario: A letter still resolves the commitment it settles
@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/PlainWordsCommitmentConfidentialityRegisterTest.php (testALetterStillResolvesTheCommitmentItSettles: settledCommitment and originCommitment reference governance-commitment, a live schema) (phpunit)

- **WHEN** a letter naming a settled commitment is read
- **THEN** its reference resolves to a live schema

### Requirement: Existing commitments are carried across

A repair step SHALL copy every `toezegging` row onto the renamed schema, resolving every reference to a uuid before writing it.

It SHALL be idempotent, keyed on the SOURCE object's identifier, and SHALL NOT edit or delete any source row.

#### Scenario: Rows survive the rename

@e2e exclude a repair step, not a page; proven by tests/Unit/Migration/MigrateCommitmentsTest.php (testTheValuesSurviveAndReferencesAreResolved) (phpunit)

- **WHEN** the repair step runs on an instance holding commitments
- **THEN** each is readable under the new schema with the same values

#### Scenario: Running twice changes nothing
@e2e exclude a repair step with no screen; proven by tests/Unit/Migration/MigrateCommitmentsTest.php (testASecondRunCopiesNothing: a row already carried across, keyed on the declared migratedFromObject, is not copied again) (phpunit)

- **WHEN** the repair step runs a second time
- **THEN** no additional commitment is created

### Requirement: The superseded schema is kept, not deleted

`Toezegging` SHALL remain declared with `active: false` and `hardDelete: false`.

#### Scenario: The old schema still holds its rows

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/SupersededSchemasKeptRegisterTest.php (testTheSupersededSchemasStillHoldTheirRows with data set commitment-in-plain-words: declared, inactive, never hard-deleted) (phpunit)

- **WHEN** the change is applied
- **THEN** every source row is still readable under its original schema
