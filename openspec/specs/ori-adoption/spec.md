# ori-adoption Specification

_Decidiq as the sole home of raadsinformatie. Archived from `openspec/changes/archive/2026-11-25-ori-adoption`._

## Purpose

decidiq absorbs the raadsinformatie (council information) domain that procest
provisioned as the ORI OpenRegister register. Storage is Popolo-aligned on
decidiq's existing schemas; the Dutch ORI wire format survives only as an
adapter. Paired with procest change `ori-removal`, which ships second.

## Requirements

### Requirement: REQ-ORIA-001 — decidiq SHALL be the sole storage home of raadsinformatie

All council-information concepts formerly stored in the procest ORI register
(`vergadering`, `agendapunt`, `raadsdocument`, `stemming`, `raadslid`,
`fractie`) SHALL be storable losslessly in decidiq's Popolo-aligned schemas
(`Meeting`, `AgendaItem`, `DigitalDocument`, `VotingRound` + `Decision`,
`Person` + `Membership`, `GovernanceBody`) per the mapping table in
`design.md`. decidiq SHALL NOT introduce any Dutch-named schema or property
for this domain; Dutch identifiers are confined to the ORI adapter
(REQ-ORIA-004).

#### Scenario: Every ORI schema has a mapped Popolo home
- **GIVEN** the six ORI schemas in procest's `ori_register.json`
- **WHEN** each schema and each of its properties is checked against the mapping table
- **THEN** every property has a decidiq target (an existing property, an additive property from REQ-ORIA-002, or a documented derived/default) and none maps to a new Dutch-named identifier

### Requirement: REQ-ORIA-002 — Schema deltas SHALL be additive only

`decidesk_register.json` SHALL gain exactly the following, and nothing SHALL be
renamed or removed: `Meeting.meetingType` value `informational-session`;
`Meeting.lifecycle` value `cancelled`; `AgendaItem.documents` (array of
`DigitalDocument` refs); `DigitalDocument.classification`, `DigitalDocument.url`
(`format: uri`), `DigitalDocument.fileName`; `VotingRound.partyResults` (array
of `{party, value, seatCount}`), `VotingRound.subjectDecision` (`Decision`
ref); `GovernanceBody.bodyType` value `political-group`,
`GovernanceBody.seatCount` (integer), `GovernanceBody.coalitionRole` (enum
`coalition` | `opposition`).

#### Scenario: Existing objects remain valid

@e2e exclude a property of the register file, not of a page; proven by tests/Unit/Settings/OriAdoptionRegisterTest.php (testNoPropertyWasRemoved: every base property of the five schemas is still declared; testNewEnumValuesAreAcceptedBesideTheOldOnes: the old values regular/scheduled/legislative still validate) (phpunit)

- **GIVEN** a decidiq instance with existing Meeting/AgendaItem/VotingRound/GovernanceBody objects
- **WHEN** the updated register is imported via `ConfigurationService::importFromApp()`
- **THEN** every pre-existing object still validates against its schema and no property was removed or renamed

#### Scenario: New enum values are accepted

@e2e exclude a property of the register file, not of a page; proven by tests/Unit/Settings/OriAdoptionRegisterTest.php (testNewEnumValuesAreAcceptedBesideTheOldOnes) (phpunit)
- **GIVEN** the updated register is active
- **WHEN** a Meeting is written with `lifecycle: cancelled` and `meetingType: informational-session`, and a GovernanceBody with `bodyType: political-group`
- **THEN** both writes succeed with HTTP 201/200 and no validation error

### Requirement: REQ-ORIA-003 — The ORI importer SHALL migrate source objects idempotently, with dry-run and rollback

`occ decidiq:import-ori` SHALL read all objects from a source ORI-shaped
register (default slug `ori`), apply the mapping table (including enum-value
translations such as `aangenomen`→`adopted` — value renames are data
migrations executed here, nowhere else), and write decidiq objects in
dependency order (bodies → persons → meetings → documents → agenda items →
decisions/voting rounds). Each created object SHALL carry
`externalReference: ori:<source-uuid>`. The command SHALL support `--dry-run`
(no writes; per-schema source/target counts and a per-object mapping preview)
and `--rollback` (delete only objects carrying the `ori:` tag). Re-running
SHALL update tagged objects instead of duplicating them. The command SHALL
never modify or delete the source register.

#### Scenario: Dry run reports counts without writing

@e2e exclude an occ import with no screen; proven by tests/Unit/Service/Ori/OriImportServiceTest.php (testADryRunWritesNothingAndReportsCounts) (phpunit)
- **GIVEN** a source `ori` register containing N objects across the six schemas
- **WHEN** `occ decidiq:import-ori --dry-run` runs
- **THEN** it reports per-schema source counts and the target objects that would be created, and the decidesk register's object count is unchanged

#### Scenario: Import is idempotent

@e2e exclude an occ import with no screen; proven by tests/Unit/Service/Ori/OriImportServiceTest.php (testASecondRunUpdatesInsteadOfDuplicating: the second run creates nothing and the count is unchanged) (phpunit)
- **GIVEN** a completed import run
- **WHEN** the command runs a second time against the same source
- **THEN** no duplicate objects are created (matched by the `ori:<source-uuid>` tag) and the final counts equal the first run's

#### Scenario: Dangling reference is reported, not dropped

@e2e exclude an occ import with no screen; proven by tests/Unit/Service/Ori/OriImportServiceTest.php (testADanglingReferenceIsReportedNotImported) and tests/Unit/Command/ImportOriCommandTest.php (testStrictWritesNothingWhenThePreviewFindsAProblem: strict mode fails the run) (phpunit)
- **GIVEN** a source `agendapunt` whose `vergadering` slug matches no source meeting
- **WHEN** the import runs
- **THEN** the object is reported as unresolvable (and fails the run in strict mode) instead of being silently skipped or imported with a null meeting

#### Scenario: Rollback removes only imported objects

@e2e exclude an import rollback with no screen; proven by tests/Unit/Service/Ori/OriImportServiceTest.php (testRollbackDeletesOnlyImportedObjectsAndNeverTheSource) (phpunit)
- **GIVEN** a completed import and pre-existing native decidiq objects
- **WHEN** `occ decidiq:import-ori --rollback` runs
- **THEN** exactly the objects tagged `ori:*` are deleted and every native object survives

#### Scenario: Party aggregates are preserved, not decomposed

@e2e exclude an occ import with no screen; proven by tests/Unit/Service/Ori/OriImportServiceTest.php (testDocumentsAgendaItemsAndVotes: the round carries partyResults and no vote objects are created) (phpunit)
- **GIVEN** a source `stemming` with `politicalGroupResults`
- **WHEN** it is imported
- **THEN** a `VotingRound` is created whose `partyResults` reproduces the aggregate per party, and no per-participant `Vote` objects are fabricated

### Requirement: REQ-ORIA-004 — ORI wire-format interop SHALL live in an adapter only

An `OriExportMapper` service SHALL render stored Popolo objects in the Dutch
ORI wire shape (Dutch statutory field names and enum values). It SHALL be the
only decidiq component emitting Dutch identifiers, and it SHALL be a stateless
projection — the ORI shape SHALL NOT be persisted. Public read-only feed
endpoints `/feed/ori/meetings.rss`, `/feed/ori/agenda-items.rss` and
`/feed/ori/documents.rss` SHALL serve the adapter's output (replacing procest's
retired `/apps/procest/feed/ori/*.rss` feeds), declared `#[PublicPage]` +
`#[NoCSRFRequired]`, and SHALL expose only objects whose visibility is public.

#### Scenario: Adapter emits ORI field names from Popolo storage

@e2e exclude a stateless projection with no screen; proven by tests/Unit/Service/Ori/OriExportMapperTest.php (testAMeetingRoundTripsToTheSameWireFields: the imported meeting is stored with lifecycle cancelled and meetingType informational-session, and the adapter renders status afgelast and type informatiebijeenkomst) (phpunit)

- **GIVEN** an imported Meeting with `lifecycle: cancelled`
- **WHEN** the ORI adapter renders it
- **THEN** the output uses the ORI wire vocabulary (e.g. status `afgelast`) while the stored object keeps its English identifiers

#### Scenario: Public feeds serve without a session
@e2e tests/e2e/ori-feeds.spec.ts
- **GIVEN** an anonymous client with no Nextcloud session
- **WHEN** it requests `/apps/decidiq/feed/ori/meetings.rss`
- **THEN** it receives HTTP 200 with an RSS document listing public meetings, and non-public objects are absent

### Requirement: REQ-ORIA-005 — The Voorbeeldstad demo dataset SHALL be re-seeded Popolo-aligned

The demo objects shipped in procest's `ori_register.json` (8 fracties, 33
raadsleden, 10 vergaderingen, 40 agendapunten, 15 raadsdocumenten, 6
stemmingen for the fictional municipality of Voorbeeldstad) SHALL be translated
through the same mapping table into a decidiq `register.d` seed fragment so
demo/dev environments keep a populated council. Seed objects SHALL use English
identifiers throughout (Dutch proper names and titles in *values* are data,
not identifiers, and are kept).

#### Scenario: Demo seed loads idempotently
- **GIVEN** a fresh decidiq install with the seed fragment present
- **WHEN** the register configuration is imported twice
- **THEN** the Voorbeeldstad bodies, persons, meetings, agenda items, documents and voting rounds exist exactly once
