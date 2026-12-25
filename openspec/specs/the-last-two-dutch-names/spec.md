# the-last-two-dutch-names Specification

## Purpose
Planning what a body will handle, and recording who may act for whom, are named for what they are.

## Requirements

### Requirement: The last two schemas are named in plain words

`PlannedAgendaItem` SHALL record something a body expects to handle in a future period. `AuthorityDelegation` SHALL record who may exercise which authority on whose behalf.

The app SHALL NOT declare a schema, or a property, named in one country's word for something every organisation does.

#### Scenario: A company records a delegation

@e2e exclude the declared schema is the whole behaviour, there is no screen to drive; proven by tests/Unit/Settings/TheLastTwoDutchNamesRegisterTest.php (testACompanyRecordsADelegationInPlainWords) (phpunit)

- **WHEN** a board delegates spending authority to a director
- **THEN** it is an authority delegation, with a delegating body and a delegate, in those words

### Requirement: The Dutch properties are renamed with their schema

`delegatingBody`, `delegatingDescription`, `delegateBody` and `restrictions` SHALL hold what `delegans`, `delegansDescription`, `delegatarisBody` and `beperkingen` held.

#### Scenario: A value lands on a declared property

@e2e exclude a repair step with no screen; proven by tests/Unit/Migration/MigrateTheLastTwoDutchNamesTest.php (testTheDutchPropertiesLandOnTheirPlainNames: values on delegatingBody, delegatingDescription, delegateBody and restrictions, no Dutch key, no schema violation) (phpunit)

- **WHEN** a delegation naming a delegans is migrated
- **THEN** its `delegatingBody` carries that value, and no property the target does not declare is written

### Requirement: The forward-agenda vocabularies are configuration

`expectedType` and `ownerType` SHALL be free strings.

They fixed four council document kinds and three council roles; what an organisation plans to handle, and who owns it, is its own vocabulary.

#### Scenario: Existing values stay valid

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/TheLastTwoDutchNamesRegisterTest.php (testExistingValuesStayValid: every retired expectedType/ownerType value validates unchanged) (phpunit)

- **WHEN** an item recorded under one of the retired enum values is read
- **THEN** it validates, and its value is unchanged

### Requirement: Existing records are carried across

A repair step SHALL copy every `termijnagenda-item` and `bevoegdheidstoedeling` row onto the renamed schema, resolving every reference to a uuid and renaming the four properties as it copies.

It SHALL be idempotent, keyed on the SOURCE object's identifier, and SHALL NOT edit or delete any source row.

#### Scenario: Rows survive the rename

@e2e exclude a repair step with no screen; proven by tests/Unit/Migration/MigrateTheLastTwoDutchNamesTest.php (testTheDutchPropertiesLandOnTheirPlainNames, testAPlannedItemKeepsItsValues, testASubDelegationPointsAtItsCopiedParent) (phpunit)

- **WHEN** the repair step runs on an instance holding these records
- **THEN** each is readable under the new schema with the same values, under the new property names

#### Scenario: Running twice changes nothing

@e2e exclude a repair step with no screen; proven by tests/Unit/Migration/MigrateTheLastTwoDutchNamesTest.php (testASecondRunCopiesNothing) (phpunit)

- **WHEN** the repair step runs a second time
- **THEN** no additional record is created

### Requirement: The superseded schemas are kept, not deleted

`TermijnagendaItem` and `Bevoegdheidstoedeling` SHALL remain declared with `active: false` and `hardDelete: false`.

#### Scenario: The old schemas still hold their rows

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/TheLastTwoDutchNamesRegisterTest.php (testTheOldSchemasStillHoldTheirRows: both superseded schemas declared, active false, hardDelete false) (phpunit)

- **WHEN** the change is applied
- **THEN** every source row is still readable under its original schema
