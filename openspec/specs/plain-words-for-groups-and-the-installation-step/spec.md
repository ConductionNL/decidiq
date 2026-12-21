# plain-words-for-groups-and-the-installation-step Specification

## Purpose
The groups an organisation is notified through, and the steps it works through, are named for what they are.

## Requirements

### Requirement: Notification groups are named for what they do

No schema SHALL name a recipient group in one country's word for an office.

`decidiq-secretariat` SHALL receive what `griffie` received, and `decidiq-integrity` SHALL receive what `decidesk-integriteit` received.

#### Scenario: A company board is notified

- **WHEN** a director is onboarded and the created notification fires
- **THEN** it addresses the secretariat group, in that word
@e2e exclude a register notification rule with no screen; proven by tests/Unit/Settings/OnboardingSecretariatNotificationRegisterTest.php (testTheCreatedNotificationAddressesTheSecretariatGroup: the created rule's group recipient is decidiq-secretariat, no griffie group) (phpunit)

### Requirement: A renamed group keeps its members and its predecessor

The repair step SHALL copy every member of the old group into the renamed one, SHALL be safe to run again, and SHALL NOT remove a member from, empty, or delete the old group.

An admin's own automation may still name the old group. Renaming the app's declaration must not break it.

#### Scenario: The step runs twice

- **WHEN** the step runs again after a completed run
- **THEN** no membership is added a second time, and the old group is untouched
@e2e exclude a repair step with no screen; proven by tests/Unit/Repair/MigrateGovernanceGroupNamesTest.php (testRerunCopiesNothing: members already in the renamed group are not added again; testCopiesMembersAndNeverTouchesTheOldGroup: the old group is never emptied or deleted) (phpunit)

### Requirement: Stored steps follow the renamed value

Every stored member onboarding step carrying `swearing-in` SHALL be rewritten to `installation`.

The `stepType` vocabulary constrains, so a stored value the schema no longer offers is an invalid record rather than an old-fashioned one.

#### Scenario: A record predating the rename

- **WHEN** a member onboarding holds a step typed `swearing-in`
- **THEN** that step reads `installation` afterwards, and every other step is unchanged
@e2e exclude a repair step with no screen; proven by tests/Unit/Migration/RenameStepTypesTest.php (testLegacyStepTypesAreRenamedInBothSchemas: swearing-in reads installation afterwards, account-linking and the rest of the record are kept) (phpunit)
