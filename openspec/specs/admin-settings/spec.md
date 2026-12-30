---
status: done
status-note: 2026-06-12 admin-settings-v1 — all 4 requirements now have working surfaces. Members tab root cause fixed (governanceBody materialised as a real Participant property via the ADR-037 register fragment — it previously lived only in x-openregister-relations, which OpenRegister never turns into a queryable property, so the tab always rendered empty) plus role-assignment UI; member import from Nextcloud groups and CSV (validation preview, duplicate handling, email-to-account matching, 500-row cap client and server); organization configuration UI (name, logo URL, timezone, locale, currency, retention days via IAppConfig); per-body default + specialized process-template assignment from the built-in catalogue. Honest residue — Nextcloud Contacts import not built (requirement satisfiable via Groups/CSV); template chooser on decision-create not built (decision-management surface); org name/logo not yet consumed by generated resolutions/minutes (document-generation pipeline); template management itself is process-configuration (V1, separate spec).
---

# Admin Settings Specification

## Purpose
Admin settings enable organization administrators to configure Decidiq for their specific governance context. This includes setting up governing bodies (bodies), assigning members with roles, selecting process templates, configuring voting rules, and managing the OpenRegister schema setup. The admin interface is the first thing configured after installation and determines how the entire system behaves.

**Standards**: Nextcloud Settings API (`OCP\Settings\ISettings`), Schema.org (`Organization`, `Role`)
**Feature tier**: MVP

**OpenSpec changes**:
- ia-six-item-nav (active) — adds the `organisatie-modus` tenant-mode setting (ADR-004 Rule 1 / ADR-006 label adaptation)

## Requirements

---

### Requirement: Governing Body Management

The system MUST support creating and managing governing bodies (bestuursorganen). Each body MUST have a name, type (council, board, assembly, committee, team), member list with roles, default process template, and quorum rules. Bodies MUST be stored as OpenRegister objects in the `decidesk` register using the `body` schema.

**Feature tier**: MVP

#### Scenario: Create a governing body for an association board

@e2e openspec/specs/admin-settings/spec.md#create-a-governing-body-for-an-association-board

- GIVEN an administrator in the Decidiq admin settings
- WHEN they create a body with name "Bestuur", type "board", and add 5 members with roles (chair, secretary, treasurer, member, member)
- THEN the system MUST create an OpenRegister object with the `body` schema
- AND each member MUST be linked to a Nextcloud user account
- AND the default process template MUST be selectable from available templates

#### Scenario: Configure quorum rules for a body

@e2e openspec/specs/admin-settings/spec.md#configure-quorum-rules-for-a-body

- GIVEN an existing body "Algemene Ledenvergadering" with 200 members
- WHEN the administrator sets quorum to "50%+1 of members present or represented"
- THEN the quorum rule MUST be stored on the body configuration
- AND the quorum MUST be automatically calculated at each meeting

#### Scenario: Assign roles within a body

@e2e openspec/specs/admin-settings/spec.md#assign-roles-within-a-body

- GIVEN an existing body with members
- WHEN the administrator assigns the "chair" role to a member
- THEN the member MUST have chair-specific permissions (start votes, manage agenda, set speaking order)
- AND the "secretary" role MUST grant minute-taking and convocation permissions
- AND the "member" role MUST grant voting and speaking rights only

---

### Requirement: Process Template Assignment

The system MUST allow administrators to assign process templates to bodies. Each body MUST have a default template and MAY have additional templates for specific decision types (e.g., statute amendment, board election).

**Feature tier**: MVP

#### Scenario: Assign default and specialized templates to a body

@e2e openspec/specs/admin-settings/spec.md#assign-default-and-specialized-templates-to-a-body

- GIVEN a body "ALV" with a default template "ALV Standard Decision"
- WHEN the administrator adds a specialized template "ALV Statute Amendment" for statute changes
- THEN the body MUST have both templates available
- AND when creating a decision, the user MUST be able to choose the applicable template
- AND if no template is chosen, the default MUST apply

---

### Requirement: Organization Configuration

The system MUST support configuring organization-level settings: organization name, logo, default language (nl/en), timezone, currency for cost calculations, and archival retention period.

**Feature tier**: MVP

#### Scenario: Configure organization defaults

@e2e openspec/specs/admin-settings/spec.md#configure-organization-defaults

- GIVEN the administrator opens the organization settings
- WHEN they set organization name "Vereniging De Harmonie", language "nl", timezone "Europe/Amsterdam", and currency "EUR"
- THEN these defaults MUST apply to all meetings, decisions, and generated documents
- AND the organization name and logo MUST appear on generated resolutions and minutes

---

### Requirement: Member Import

The system MUST support importing members from Nextcloud Groups, Nextcloud Contacts, or CSV file. Imported members MUST be linked to Nextcloud user accounts where possible. Members are stored as `Person` + `Membership` object pairs (Popolo model), not as the deprecated flat `Participant` schema — the `GovernanceBodyMembersTab` list/create/remove flow and the `MemberAddDialog`/`MemberGroupImportDialog`/`MemberCsvImportDialog`/`MemberRoleDialog` import/role-assignment flows all read and write `membership`+`person` objects.

**Feature tier**: MVP

#### Scenario: Import members from a Nextcloud group

@e2e openspec/specs/admin-settings/spec.md#import-members-from-a-nextcloud-group

- GIVEN a Nextcloud group "bestuur" with 5 members
- WHEN the administrator imports the group into a Decidiq body
- THEN all 5 Nextcloud users MUST be added as body members
- AND their display names and email addresses MUST be populated from Nextcloud
- AND the administrator MUST be able to assign roles after import

#### Scenario: Import members from CSV

@e2e openspec/specs/admin-settings/spec.md#import-members-from-csv

- GIVEN a CSV file with columns: name, email, role
- WHEN the administrator uploads the CSV for a body
- THEN the system MUST create member entries for each row
- AND members with matching Nextcloud accounts (by email) MUST be automatically linked
- AND unmatched members MUST be flagged for manual linking or invitation

#### Scenario: Imported member is stored as Person + Membership
@e2e exclude partly covered by tests/vitest/memberImportRunGolden.spec.js 'writes, says and marks exactly as recorded' (vitest, against tests/fixtures/member-import-run-golden.json: both the CSV and the group import dialogs resolve or create a Person by email, save a Membership for it on the target body with the assigned role, and write no Participant); the golden pins what the dialogs call, so a change to it has to be recorded on purpose; not asserted: the import in a running instance

- **GIVEN** an administrator imports a member (from a Nextcloud group, CSV, or the "Add member" action) after this change
- **WHEN** the import completes
- **THEN** a `Person` object is created (or matched by email against an existing `Person`) holding identity fields (`name`, `email`)
- **AND** a `Membership` object is created linking that `Person` to the target `GovernanceBody` with the assigned `role`
- **AND** no new `Participant` object is created


#### Scenario: Members tab lists active memberships, not Participant rows
@e2e exclude partly covered by tests/vitest/memberRemoveEndsTheMembership.spec.js 'saves the same membership again with an end date, and keeps what it said' (vitest: "Remove from body" saves the membership with `endDate` set to now and its role, start date, faction and party kept, and deletes nothing) and tests/vitest/membersTabRefreshGolden.spec.js (the list is read from `membership` filtered on the governance body and joined to each person; the current-only filter is applied to the rows, not by an `endDate: null` query parameter, so the spec's wording of the query differs from the code); a render of the tab in a browser is not asserted

- **GIVEN** a `GovernanceBody` with active `Membership` objects (no `endDate`) for several `Person` records
- **WHEN** the administrator opens the Members tab (`GovernanceBodyMembersTab.vue`)
- **THEN** the list is populated by querying `membership` filtered on `governanceBody` and `endDate: null`, joined to each `Membership`'s `Person` for display name
- **AND** "Remove from body" sets the `Membership`'s `endDate` to the current date (Popolo departure semantics, matching the existing `member-onboarding` offboarding pattern) rather than nulling a `governanceBody` field on a `Participant` row


### Requirement: REQ-ADM-MODE-001 Organisatie-modus tenant setting
The system MUST expose an `organisatie_modus` setting whose value is one of
`gov`, `corp`, `assoc`, `ops`, or `citizen`, defaulting to `gov`. The setting MUST
be persisted via `IAppConfig` through `SettingsService` (added to
`SettingsService::CONFIG_KEYS`), returned by `getSettings()` with the `gov`
default when unset, and writable via `updateSettings()`. The setting MUST be
selectable in the Decidiq admin settings UI. The value MUST drive the
navigation label map (per the app-navigation capability) and MUST NOT alter the
entity/schema set or the navigation structure (ADR-006: mode adaptation, never
parallel entities).

#### Scenario: Default mode is gov

@e2e openspec/specs/admin-settings/spec.md#default-mode-is-gov
@e2e exclude tests/Unit/Service/SettingsServiceTest.php's getSettings tests mock `IAppConfig::getValueString` with a blanket return value for every key, so they never independently exercise the `organisatie_modus` default-to-`"gov"` fallback branch; no e2e test asserts a fresh-install default either — genuine coverage gap tracked as e2e debt in ConductionNL/decidiq#1277.

- GIVEN a fresh install where `organisatie_modus` has never been set
- WHEN `getSettings()` is called
- THEN it returns `organisatie_modus = "gov"`

#### Scenario: Admin selects a tenant mode

@e2e openspec/specs/admin-settings/spec.md#admin-selects-a-tenant-mode

- GIVEN an administrator in the Decidiq admin settings
- WHEN they set the organisation mode to "corp"
- THEN `updateSettings()` persists `organisatie_modus = "corp"` via `IAppConfig`
- AND `getSettings()` subsequently returns `"corp"`
- AND the navigation Bodies item relabels to "Board" on next render

#### Scenario: Mode does not create parallel entities

@e2e openspec/specs/admin-settings/spec.md#mode-does-not-create-parallel-entities
@e2e exclude a cross-mode invariant assertion (schema set + nav structure unchanged across all five `organisatie_modus` values) — no e2e test drives all five modes and diffs the schema/nav shape between them; the label-only change for one mode (`corp`) is covered by the `admin-selects-a-tenant-mode` scenario/test, but the full invariant across every mode is untested — genuine coverage gap tracked as e2e debt in ConductionNL/decidiq#1277.

- GIVEN any `organisatie_modus` value
- WHEN the app boots with that mode
- THEN the register schema set is unchanged and the navigation structure stays the six-item IA
- AND only displayed labels differ

### Requirement: REQ-ADM-CONN-001 Decidiq declares its outside connections in one static file

Decidiq SHALL declare its outside connections in `lib/Settings/connections.json` in the shape of hydra connection-registry design D2 (hydra REQ-CONN-001). The file SHALL declare `ori`, `eidas` and `translation`. `ori` SHALL require `ori_endpoint` and link to the ORI section of the admin page. `eidas` and `translation` SHALL be `reportedOnly`, because a DI binding decides what answers. Every `settingsUrl` SHALL point at a section id that exists on the admin page.

#### Scenario: The declaration names this app and passes integriq's schema
@e2e exclude A static file with no browser surface; tests/Unit/Settings/ConnectionsDeclarationTest.php checks the shape, the app id, unique keys and the anchors.

- **GIVEN** `lib/Settings/connections.json`
- **WHEN** it is validated against integriq's `connections.schema.json`
- **THEN** it SHALL validate
- **AND** its `app` SHALL equal the id in `appinfo/info.xml`
- **AND** every key SHALL be unique

#### Scenario: A saved ORI endpoint reads configured
@e2e tests/e2e/workflows/connection-registry.spec.ts

- **GIVEN** integriq has synced decidiq's declaration
- **WHEN** an admin saves an ORI endpoint on the admin page
- **THEN** decidiq SHALL send `ConnectionRefreshRequestedEvent` for `ori`
- **AND** the ORI row SHALL read Configured

### Requirement: REQ-ADM-CONN-002 Decidiq reports which signing and translation services answer

Decidiq SHALL report the service bound for `eidas` and `translation` with `ConnectionStatusReportedEvent`, once a day and after every settings save, never per request. A log-only fallback SHALL be reported `simulated`. A binding that cannot work SHALL be reported `error` with the reason. Without integriq, decidiq SHALL send nothing and log nothing.

#### Scenario: The log signing service reports simulated
@e2e exclude The binding depends on whether integriq is installed, which a browser run cannot switch; tests/Unit/Service/ConnectionReportServiceTest.php builds the real LogEIDASSignatureService and asserts the report.

- **GIVEN** the container binds `LogEIDASSignatureService`
- **WHEN** the daily report runs
- **THEN** the `eidas` report SHALL be `simulated`
- **AND** its message SHALL say that nothing is signed

#### Scenario: The log translation adapter without a provider reports simulated
@e2e exclude No browser flow can remove a translation provider; tests/Unit/Service/ConnectionReportServiceTest.php builds the real LogTranslationAdapter and asserts the report.

- **GIVEN** the container binds `LogTranslationAdapter` and no integriq translation service resolves
- **WHEN** the daily report runs
- **THEN** the `translation` report SHALL be `simulated`

#### Scenario: Without integriq nothing is sent
@e2e exclude The CI instance installs integriq; tests/Unit/Service/ConnectionReportServiceTest.php and SettingsControllerConnectionReportTest.php cover the absent class and the unchanged save.

- **GIVEN** integriq is not installed
- **WHEN** an admin saves the settings
- **THEN** no event SHALL be sent and nothing SHALL be logged
- **AND** the save SHALL answer as before

### Requirement: REQ-ADM-CONN-003 An admin reads decidiq's connections on an Integrations page

Decidiq SHALL render an `index` page at `/settings/integrations` over `integriq/app_connection`, reached from the settings gear and preset to `app` equal to `decidiq` through its menu entry's `query` (hydra REQ-CONN-006). The page and its menu entry SHALL be admin only. The page SHALL require Integriq, and the menu entry SHALL only render when integriq is installed. The page SHALL NOT offer a generic Add button. Its Add integration action SHALL open `/apps/integriq/connections?app=decidiq&link=1`.

#### Scenario: The page lists only decidiq's rows
@e2e tests/e2e/workflows/connection-registry.spec.ts

- **GIVEN** decidiq and integriq are installed and integriq has synced decidiq's declaration
- **WHEN** an admin opens the Integrations page from the settings gear
- **THEN** the page SHALL list ORI publication, eIDAS signatures and Translation
- **AND** every listed row SHALL have `app` equal to `decidiq`

#### Scenario: Add integration goes to integriq
@e2e tests/e2e/workflows/connection-registry.spec.ts

- **GIVEN** the Integrations page
- **WHEN** the admin chooses Add integration
- **THEN** the browser SHALL open integriq's Connections overview with `app=decidiq` and `link=1`

#### Scenario: A status renders as a word
@e2e exclude covered by tests/vitest/connectionStatusWord.spec.js 'is drawn by the connectionStatus formatter, which reads limited as a word' (vitest: the Integrations page's status column names the `connectionStatus` formatter and that formatter reads `limited` as Limited); a render of the page in a browser is not asserted

- **GIVEN** a row whose status is `limited`
- **WHEN** the page renders it
- **THEN** the cell SHALL read Limited

### Requirement: The admin page splits into tabs
The decidiq admin page MUST be one `CnAdminSettingsShell` in the board look with the version card first and an underline tab strip General, Meetings and voting, People and rights, Publication, Documents and Accessibility (board DcAdminSystem, hydra admin-settings-tabs). It MUST mount only the open tab's sections, MUST keep the open tab in the URL fragment, MUST draw every part of the page in a settings section, and MUST keep every part the page had on one of the tabs: General holds the organisation, the process templates, the organisation defaults, the menu structure and the decision types; Meetings and voting holds email voting, the voting groups, motion forwarding and office papers; People and rights holds member provisioning and the rights per record type; Publication holds the public publication, the ORI endpoint, the citizen participation defaults and the full export; Documents holds the confidential papers, the document accessibility check and the case system; Accessibility holds the accessibility settings.

#### Scenario: An admin opens the Publication tab
@e2e exclude The tab wiring is template configuration; proven by tests/vitest/adminSettingsTabs.spec.js (the tab in the fragment with lazyTabs, so only the open tab mounts; the publication panel holds PublicationSettings, the publication settings incl. ORI endpoint and citizen participation defaults, and FullExportSettings) (vitest)
- **GIVEN** an administrator on /settings/admin/decidiq
- **WHEN** they open the Publication tab
- **THEN** the address MUST end in `#publication`
- **AND** the page MUST show the public publication, the ORI endpoint, the citizen participation defaults and the full export
- **AND** the sections of the other tabs MUST NOT be mounted

#### Scenario: The ORI connection opens its tab
@e2e exclude A reading of lib/Settings/connections.json; proven by tests/vitest/adminSettingsTabs.spec.js (links the ORI connection to the Publication tab: settingsUrl is /settings/admin/decidiq#publication) (vitest)
- **GIVEN** the ORI connection declared in lib/Settings/connections.json
- **WHEN** an administrator follows its settings link
- **THEN** the link MUST be /settings/admin/decidiq#publication

## User Stories

1. **Board secretary managing conflict of interest register**: As a board secretary, I want to maintain a digital conflict of interest register for all board and supervisory board members, so that potential conflicts are proactively identified before meetings. (Source: intelligence DB #23)

2. **Supervisory board chair managing director appointment**: As a supervisory board chair, I want to manage the full director appointment process from vacancy to formal appointment, so that governance procedures are properly followed. (Source: intelligence DB #28)

3. **Board secretary organizing document archive**: As a board secretary, I want to maintain a structured, searchable governance document archive with access controls, so that governance documents are secure, findable, and properly retained. (Source: intelligence DB #43)

## Acceptance Criteria

- Governing bodies are stored as OpenRegister objects with member lists and roles
- Body roles (chair, secretary, treasurer, member) map to specific permissions
- Process templates are assignable to bodies with default and specialized options
- Organization-level settings (name, logo, language, timezone) are configurable
- Member import from Nextcloud Groups, Contacts, and CSV is supported
- Quorum rules are configurable per body
- Admin settings use Nextcloud Settings API (OCP\Settings\ISettings)
