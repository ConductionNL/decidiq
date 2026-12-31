# example-set-cards Specification

## Purpose
The example sets, shown as what they are: a card each, carrying the description
and the object count the descriptors already declare, with more than one
loadable at a time. Extends [seed-profiles](../../../seed-profiles/). Standards:
ADR-042 (first-time setup contract), ADR-111 (demo data).

## Requirements

### Requirement: The wizard offers the sets the app ships

`SeedProfileService::listChoices()` SHALL return every answer the choice step
may offer: `none` first, then every shipped set in its declared order, then the
generated dataset when it ships.

Every entry SHALL carry a non-empty `label`, `description` and `icon`, and an
`objectCount`. A card renders all four, so an entry missing one renders a blank
card.

`none` SHALL NOT appear in `listProfiles()` and `isKnown('none')` SHALL be
false. Declining is an answer, not a descriptor, and the importer must never be
handed it.

`GET /api/setup/status` SHALL return the list as `profiles`, and
`src/manifest.json` SHALL declare `optionsSource: "profiles"` and no `options`
of its own.

#### Scenario: Declining leads the list

@e2e exclude a server list, not a page; proven by tests/Unit/Service/SeedProfileServiceTest.php (testTheOfferedListLeadsWithDecliningAndThenTheShippedSets: none first, then the sets in declared order) (phpunit)

- **WHEN** the choices are listed
- **THEN** the first entry SHALL be `none`
- **AND** the shipped sets SHALL follow in their declared order

#### Scenario: Declining is not importable

@e2e exclude a service answer; proven by tests/Unit/Service/SeedProfileServiceTest.php (testDecliningIsOfferedButIsNotAnImportableSet: isKnown('none') false, none not in listProfiles) (phpunit)

- **WHEN** `isKnown('none')` is asked
- **THEN** it SHALL answer false
- **AND** `none` SHALL NOT appear in `listProfiles()`

#### Scenario: The manifest keeps no second copy of the list

@e2e exclude a manifest check; proven by tests/Unit/Service/SeedProfileServiceTest.php (testTheWizardReadsTheOfferedSetsFromTheServer: optionsSource profiles, display cards, multiple true, no options) (phpunit)

- **WHEN** the `example-set` step is read from the manifest
- **THEN** it SHALL declare `optionsSource: "profiles"`, `display: "cards"` and
  `multiple: true`
- **AND** it SHALL NOT declare `options`

#### Scenario: Every set can say what it is

@e2e exclude a server list; proven by tests/Unit/Service/SeedProfileServiceTest.php (testTheOfferedListLeadsWithDecliningAndThenTheShippedSets: every entry has a label, description and icon) (phpunit)

- **WHEN** the choices are listed
- **THEN** each entry SHALL carry a non-empty label, description and icon

### Requirement: Several example sets can be loaded at once

The choice step SHALL accept more than one set. `POST /api/setup/config` SHALL
accept `example_profile` as a single value or as a list, SHALL reject the whole
pick when any entry names neither a shipped set nor `none`, and SHALL store the
accepted ids as a comma-separated list.

A repeated id SHALL be stored once. When `none` is picked alongside a set, the
set SHALL win and `none` SHALL be dropped: the cards are checkboxes, so both can
be ticked, and storing both would leave the load step reading two contradictory
instructions from one value.

A value that is not a scalar SHALL be refused with 400.

#### Scenario: Two sets are stored as a list

@e2e exclude a setup endpoint write; proven by tests/Unit/Controller/SetupControllerTest.php (testSeveralSetsArePersistedAsAList: municipality,works-council stored) (phpunit)

- **WHEN** an administrator posts `["municipality", "works-council"]`
- **THEN** `municipality,works-council` SHALL be stored

#### Scenario: One bad id refuses the whole pick

@e2e exclude a setup endpoint refusal; proven by tests/Unit/Controller/SetupControllerTest.php (testOneBadSetRejectsTheWholePickRatherThanStoringTheRest: 400 naming atlantis, nothing stored) (phpunit)

- **WHEN** an administrator posts `["municipality", "atlantis"]`
- **THEN** the response SHALL be 400 naming `atlantis`
- **AND** nothing SHALL be stored

#### Scenario: None alongside a set keeps the set

@e2e exclude the setup API answer and stored config; proven by tests/Unit/Controller/SetupControllerTest.php (testPickingNoneAlongsideASetKeepsTheSet) (phpunit)

- **WHEN** an administrator posts `["none", "municipality"]`
- **THEN** `municipality` SHALL be stored

### Requirement: Loading imports every set that was picked

`load-example-set` SHALL import each picked set in order and SHALL report the
total objects and the number of sets.

A set that throws SHALL fail the whole action with 500, SHALL name the sets that
already landed, and SHALL NOT record the step as decided. The sets that landed
SHALL be left in place: the import matches an existing object by slug before
creating one, so running the step again finishes the job rather than doubling
what arrived.

Running with nothing picked SHALL be refused with 400 rather than defaulting to
a set.

#### Scenario: Both picked sets are imported

@e2e exclude a setup action; proven by tests/Unit/Controller/SetupControllerTest.php (testEverySetPickedIsImported: both installed, the message names 244 objects and 2 sets) (phpunit)

- **GIVEN** `municipality,works-council` is stored
- **WHEN** the load action runs
- **THEN** both sets SHALL be imported
- **AND** the message SHALL name the combined object count and 2 sets

#### Scenario: A failure halfway through says what already landed

@e2e exclude a server failure path, not drivable from a page; proven by tests/Unit/Controller/SetupControllerTest.php (testAFailureHalfwayThroughSaysWhatAlreadyLanded) (phpunit)

- **GIVEN** two sets are picked and the second import throws
- **WHEN** the load action runs
- **THEN** the response SHALL be 500 naming the set that already landed
- **AND** the step SHALL NOT be recorded as decided

### Requirement: The setup wizard offers a ready set for each kind of organisation

The app SHALL ship a ready example set for a municipality, an association, a company and a works council, and the example-set step of the setup wizard SHALL offer each of them. Loading one SHALL fill the app with that organisation's bodies, meetings and decisions.

#### Scenario: An administrator starts an association
@e2e exclude the wizard step is a server-fed list over shipped files; proven by tests/Unit/Settings/ExampleSetAssociationContentTest.php (testTheAssociationSetFillsTheAppWithBodiesMeetingsAndDecisions: the four sets ship and the association set holds governance-body, meeting and decision objects) and tests/Unit/Service/SeedProfileServiceTest.php (testEveryShippedSetIsOffered) (phpunit)

@e2e exclude a server list and a seed descriptor, not a page; proven by tests/Unit/Service/SeedProfileServiceTest.php (testTheAssociationSetIsOfferedAndFillsTheAppWithBodiesMeetingsAndDecisions: the four sets are offered, the association descriptor carries bodies, meetings and decisions) (phpunit)

- **WHEN** an administrator opens the example-set step of the setup wizard on a fresh installation
- **THEN** sets for a municipality, an association, a company and a works council are offered
- **AND** loading the association set fills the app with an association's bodies, meetings and decisions
