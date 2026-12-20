---
status: done
---

# app-foundation Specification

**Status**: in-progress
**Scope**: decidiq
**OpenSpec changes**:
- ia-six-item-nav (active) — updates the MainMenu requirement to ADR-004's six-item IA

## Purpose
Establishes the foundational app scaffolding: importing the Decidiq OpenRegister register and its entity schemas on install and upgrade, loading Dutch-language seed data so the app is usable immediately, an admin settings page with register mapping and re-import, an OpenRegister dependency check with an empty state, and the six-item navigation menu and KPI dashboard.

## Requirements

### Requirement: Register import on install
The app SHALL import the Decidiq OpenRegister register and all entity schemas from `lib/Settings/decidesk_register.json` during installation and upgrades via an `IRepairStep`.

#### Scenario: Fresh install imports register
- **WHEN** the Nextcloud admin installs the Decidiq app for the first time
- **THEN** the repair step runs `ConfigurationService::importFromApp('decidesk')` and all 17 entity schemas are available in OpenRegister

#### Scenario: Upgrade preserves existing data
- **WHEN** the app is upgraded to a new version
- **THEN** the repair step re-imports schemas without deleting existing objects

### Requirement: Seed data loaded on install
The app SHALL load 3–5 Dutch-language example objects per core entity (GovernanceBody, Meeting, Participant, AgendaItem) on first install so the app is usable immediately.

#### Scenario: Seed data available after install
- **WHEN** a fresh install completes
- **THEN** at least 3 GovernanceBody, 4 Meeting, 5 Participant, and 5 AgendaItem objects are present in OpenRegister

#### Scenario: Seed data not duplicated on reinstall
- **WHEN** the repair step runs again on an existing installation
- **THEN** existing seed objects are upserted (not duplicated) based on their deterministic slug

### Requirement: Settings page for administrators
The app SHALL provide an admin settings page that displays the app version, allows register mapping configuration, and provides a re-import button.

#### Scenario: Admin opens settings page
- **WHEN** an admin navigates to the Decidiq settings page
- **THEN** `CnVersionInfoCard` is displayed first, followed by `CnRegisterMapping` and a re-import button

#### Scenario: Re-import register
- **WHEN** the admin clicks the re-import button
- **THEN** the frontend calls `POST /api/settings/load` and the register is re-imported from the JSON file

#### Scenario: Non-admin cannot see settings
- **WHEN** a non-admin user accesses the settings page
- **THEN** the settings page is not accessible and returns HTTP 403

### Requirement: OpenRegister dependency check
The app SHALL detect whether OpenRegister is installed and configured, and display an empty state if it is not.

#### Scenario: OpenRegister missing
- **WHEN** the frontend loads and `openRegisters` is `false` in the settings response
- **THEN** `NcEmptyContent` is shown with a message instructing the admin to install OpenRegister

#### Scenario: OpenRegister present
- **WHEN** the frontend loads and `openRegisters` is `true`
- **THEN** the main app content renders with navigation and routing

### Requirement: App navigation via MainMenu
The app SHALL provide a left-side navigation menu following ADR-004's six-item
information architecture: a Dashboard landing item plus the six canonical working
items — Meetings, Decisions, Action items, Motions, Bodies (the GovernanceBodies
surface), and Beheer (the settings/admin door). The menu SHALL NOT include
Minutes, Workspaces, or Engagement as top-level items; those surfaces are demoted
(Minutes lives as a tab in MeetingDetail, Workspaces under Bodies, Engagement
under Beheer) while their routes remain reachable.

#### Scenario: Navigation renders the six-item IA
- WHEN the app is fully loaded
- THEN the MainMenu shows Dashboard (`/`), Meetings (`/meetings`), Decisions (`/decisions`), Action items (`/action-items`), Motions (`/motions`), and Bodies (`/governance-bodies`)
- AND Beheer (Settings) appears in the settings section
- AND Minutes, Workspaces, and Engagement are NOT shown as top-level menu items

#### Scenario: Active route is highlighted
- WHEN the user is on the Meetings list page
- THEN the Meetings navigation item is styled as active

### Requirement: Dashboard with KPI metrics
The app SHALL display a dashboard page with KPI stats blocks and a meeting lifecycle distribution chart.

#### Scenario: Dashboard loads KPI data
- **WHEN** the user navigates to the Dashboard
- **THEN** `CnStatsBlock` cards display the total count of: GovernanceBody objects, Meeting objects, Participant objects, and upcoming (scheduled) meetings

#### Scenario: Dashboard chart shows meeting lifecycle distribution
- **WHEN** the dashboard data is loaded
- **THEN** a `CnChartWidget` (donut or bar) shows the count of meetings per lifecycle state (draft, scheduled, opened, closed, etc.)

#### Scenario: Dashboard data loads in parallel
- **WHEN** the Dashboard component is created
- **THEN** all entity count requests are issued in parallel via `Promise.all` and the page does not load sequentially

### Requirement: App-Store licence metadata matches the repository licence
The `appinfo/info.xml` `<licence>` element SHALL declare the same licence the app is actually
shipped under, expressed as the SPDX identifier `EUPL-1.2`. It SHALL agree with the `LICENSE` file,
`REUSE.toml`, `publiccode.yml`, the `SPDX-License-Identifier` in every `lib/**` file docblock, and
the `<description>` licence sentence. The `<licence>` element SHALL NOT declare a licence
(e.g. `agpl`) that contradicts those sources.

#### Scenario: info.xml licence equals the repository licence

@e2e exclude app store metadata, not a page; proven by tests/Unit/AppInfo/InfoXmlLicenceTest.php (testTheLicenceIsTheRepositoryLicence) (phpunit)

- **GIVEN** the repository ships under EUPL-1.2 (`LICENSE`, `REUSE.toml`, `publiccode.yml`, SPDX
  headers)
- **WHEN** `appinfo/info.xml` is read
- **THEN** its `<licence>` element is `EUPL-1.2`
- **AND** it does not declare `agpl` or any other licence that contradicts the repository.

#### Scenario: description and metadata agree

@e2e exclude app store metadata, not a page; proven by tests/Unit/AppInfo/InfoXmlLicenceTest.php (testEveryDescriptionNamesTheDeclaredLicence) (phpunit)

- **GIVEN** the `info.xml` `<description>` states the app is EUPL-1.2 licensed
- **WHEN** the `<licence>` element is compared to that statement
- **THEN** the two agree (both EUPL-1.2).

### Requirement: Pages follow the member's Nextcloud language

Every decidiq page SHALL show its labels, messages and dates in the language the member set in their Nextcloud personal settings. decidiq SHALL ship complete Dutch and English catalogues, SHALL take every UI string through the Nextcloud translation function, and SHALL fall back to English for a string a catalogue lacks.

#### Scenario: A member who reads English

- GIVEN member Priya set English as her Nextcloud language
- WHEN she opens the meetings page
- THEN its labels and buttons read in English

#### Scenario: A string missing from a partial catalogue

- GIVEN a member whose language is German, and a label the German catalogue lacks
- WHEN the page renders
- THEN that label reads in English and the rest in German
