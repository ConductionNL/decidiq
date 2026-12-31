---
status: done
---

# decidesk-manifest-v1 Specification

## Purpose
Migrate `decidesk/src/manifest.json` from 20-of-20 `type: "custom"`
entries (each pointing at a per-page Vue file under `src/views/`) to
declarative built-in page types consumed by
`@conduction/nextcloud-vue`'s JSON manifest renderer.

The migration is FORWARD-compatible with three sibling
`@conduction/nextcloud-vue` changes that have been committed but are
not yet released:

- `manifest-page-type-extensions` — adds `logs | settings | chat |
  files` to the closed `pages[].type` enum.
- `manifest-abstract-sidebar` — opens `CnObjectSidebar` to
  registry-driven `tabs[]` and lets `CnIndexPage` auto-mount
  `CnIndexSidebar` from a `sidebar` config block.
- `manifest-config-defs` — adds JSON-Schema `$defs` for reusable
  config sub-objects.

This spec captures the migration deltas as `MODIFIED` requirements on
the existing `decidesk-app-manifest` capability.

## Requirements

### Requirement: REQ-DMV1-1 Index pages MUST be `type: "index"` with declarative config

Pages that render schema-backed list views — `GovernanceBodies`, `Meetings`, `Participants`, `AgendaItems`, `Motions`, `Minutes`, `Decisions`, `ActionItems` — MUST declare `type: "index"` (not
`"custom"`) in `src/manifest.json`. Each entry MUST declare
`config.register: "decidesk"`, `config.schema: <slug>`, and
`config.columns: string[]` listing the columns the page renders.
Each entry MUST drop its `component` field (renderer dispatches on
`type`, not on the custom-component registry).

#### Scenario: GovernanceBodies index validates and dispatches

@e2e exclude the page is an index page over governance-body with its columns, but the register is 'decidiq' since the rename and the columns are objects with a key and a label; proven by tests/vitest/manifestMigrationShape.spec.js (the list pages are declarative index pages) and tests/vitest/manifestPageDispatch.spec.js (node tests/validate-manifest.js exits 0) (vitest)

- GIVEN `src/manifest.json` page entry for `GovernanceBodies` with `type: "index"`, `config: { register: "decidesk", schema: "governance-body", columns: ["name","bodyType","domain","termEnd"] }`
- WHEN `validateManifest()` runs against the v1.1.0 schema
- THEN it MUST return `{ valid: true, errors: [] }`

#### Scenario: Migrated index has no component field

@e2e exclude a manifest shape with no screen of its own; proven by tests/vitest/manifestPageDispatch.spec.js (no index page, in src/manifest.json or after the manifest.d fragments, names a component) (vitest)

- GIVEN any of the eight migrated index pages
- WHEN inspecting its manifest entry
- THEN the entry MUST NOT include a `component` field

### Requirement: REQ-DMV1-2 Detail pages MUST be `type: "detail"` with `sidebarTabs`

Pages that render single-object detail views — `GovernanceBodyDetail`, `MeetingDetail`, `ParticipantDetail`, `AgendaItemDetail`, `MotionDetail`, `AmendmentDetail`, `MinutesDetail`, `DecisionDetail`, `ActionItemDetail` — MUST declare
`type: "detail"` (not `"custom"`). Each entry MUST declare
`config.register: "decidesk"` and `config.schema: <slug>`. Each
entry SHOULD declare `config.sidebarTabs: SidebarTab[]` per the
`manifest-abstract-sidebar` contract; tab definitions either
reference the built-in `audit` tab (`{ id: "audit", icon: "...",
widgets: [{ type: "audit-trail" }] }`) or name a custom component
through the `customComponents` registry.

#### Scenario: DecisionDetail dispatches via detail with sidebarTabs

@e2e exclude DecisionDetail is a detail page with register 'decidiq' and schema decision, but it declares no `sidebarTabs`: the manifest now uses `sidebar`, `widgets` and `layout`; proven in part by tests/vitest/manifestMigrationShape.spec.js (the detail pages are declarative detail pages) (vitest)

- GIVEN `pages[]` contains `{ id: "DecisionDetail", route: "/decisions/:id", type: "detail", title: "Decision", config: { register: "decidesk", schema: "decision", sidebarTabs: [...] } }`
- WHEN `validateManifest()` runs
- THEN it MUST return `{ valid: true, errors: [] }`

#### Scenario: AmendmentDetail uses its own schema

@e2e exclude not built as written: an amendment is a decision of decisionType amendment, so AmendmentDetail reads schema 'decision', not 'amendment', and the parent motion is no longer a `parentMotion` sidebar tab; the schema is pinned by tests/vitest/manifestMigrationShape.spec.js (an amendment is a decision of its own type) (vitest)

- GIVEN `pages[]` contains `{ id: "AmendmentDetail", route: "/amendments/:id", type: "detail", config: { register: "decidesk", schema: "amendment", sidebarTabs: [...] } }`
- WHEN `validateManifest()` runs
- THEN it MUST return `{ valid: true, errors: [] }`
- AND the parent-motion linkage MUST be expressed as a sidebar tab `parentMotion` resolving to a custom component, NOT as a renderer-level cross-schema feature

### Requirement: REQ-DMV1-3 Dashboard MUST be `type: "dashboard"` with widgets + layout

The `Dashboard` page MUST declare `type: "dashboard"` (not `"custom"`)
with `config.widgets: WidgetDef[]` and `config.layout: LayoutItem[]`.
The three KPI widgets — minutes-in-review, published-decisions,
open-action-items — MUST each have an entry in `config.widgets`
referencing the `decidesk` register and the relevant schema slug
(`minutes`, `decision`, `action-item`).

#### Scenario: Dashboard manifest entry validates

@e2e exclude the Dashboard is a dashboard page with 26 widgets and 25 layout cells, not three of each; proven by tests/vitest/manifestMigrationShape.spec.js (carries widgets and a layout that places only declared widgets) and tests/vitest/manifestPageDispatch.spec.js (the validator exits 0) (vitest)

- GIVEN `pages[]` contains `{ id: "Dashboard", route: "/", type: "dashboard", config: { widgets: [...3 entries...], layout: [...3 entries...] } }`
- WHEN `validateManifest()` runs
- THEN it MUST return `{ valid: true, errors: [] }`

#### Scenario: Each widget references the decidesk register

@e2e exclude not built as written: the register is named by the page and the app is called decidiq; the dashboard widgets are custom widgets that carry no `props.register`; no test can prove it until it is built

- GIVEN the Dashboard `config.widgets` array
- WHEN inspecting each widget's `props`
- THEN every widget MUST set `props.register === "decidesk"`

### Requirement: REQ-DMV1-4 Custom-fallback inventory MUST stay at exactly 2 entries

After this migration, exactly two pages MUST stay `type: "custom"`:
`LiveMeeting` (genuine realtime exception) and `Settings` (lib gap:
no `register-mapping` field type yet). Each surviving custom entry
MUST keep its `component` field intact (referencing
`LiveMeetingView` and `SettingsView` respectively).

#### Scenario: Exactly two custom pages

@e2e exclude no longer true: the manifest has five custom pages (MeetingsCalendar, AdhocMeetingNew, AnnotateDocument, LiveMeeting and MotionIntegrations) and no Settings page; the spec's count is stale and no test pins it

- GIVEN `src/manifest.json`
- WHEN counting `pages[*].type === "custom"`
- THEN the count MUST be exactly 2
- AND the two ids MUST be `LiveMeeting` and `Settings`

#### Scenario: LiveMeeting still points at LiveMeetingView

@e2e exclude a manifest shape with no screen of its own; proven by tests/vitest/manifestPageDispatch.spec.js (LiveMeeting is a custom page with component LiveMeetingView, which src/registry.js loads from views/LiveMeeting.vue) (vitest)

- GIVEN the `LiveMeeting` page entry
- WHEN inspecting its `component` field
- THEN it MUST equal `"LiveMeetingView"`

### Requirement: REQ-DMV1-5 The manifest version MUST bump to 1.0.0

`src/manifest.json`'s top-level `version` field MUST bump from
`"0.4.0"` to `"1.0.0"` to mark this migration. The
`$schema` URL MUST remain pointed at the canonical
`https://github.com/ConductionNL/nextcloud-vue/raw/main/src/schemas/app-manifest.schema.json`
URL (the schema is versioned via its own `version` field, not via
URL rotation).

#### Scenario: Version is 1.0.0

@e2e exclude no longer true: the manifest version is 2.1.0 and its $schema is the v2 schema URL; the validator run in tests/vitest/manifestPageDispatch.spec.js checks it against that schema (vitest), and no test pins a number that moves with each release

- GIVEN `src/manifest.json`
- WHEN reading `manifest.version`
- THEN it MUST equal `"1.0.0"`

### Requirement: REQ-DMV1-6 Page id, route, and title MUST round-trip

Every page entry's `id`, `route`, and `title` MUST be preserved
unchanged across the migration. No page is renamed, dropped, or
re-routed. Only `type`, `config`, and `component` change.

#### Scenario: All 20 page ids are preserved

@e2e exclude a comparison with the pre-migration manifest, which the repository does not keep; the manifest has 36 pages today; no test can prove it

- GIVEN the pre-migration manifest with 20 page entries
- AND the post-migration manifest
- WHEN comparing `pages[*].id` arrays
- THEN they MUST be equal as multisets

#### Scenario: All 20 page routes are preserved

@e2e exclude a comparison with the pre-migration manifest, which the repository does not keep; the manifest has 36 pages today; no test can prove it

- GIVEN the pre-migration manifest
- AND the post-migration manifest
- WHEN comparing `pages[*].route` arrays
- THEN they MUST be equal as multisets

### Requirement: REQ-DMV1-7 Manifest MUST validate against the v1.1.0 schema

`src/manifest.json` MUST validate without errors against the
`@conduction/nextcloud-vue` app-manifest schema at version `1.1.0`
(post `manifest-page-type-extensions` merge). Validation MUST be
runnable from the repo with `node tests/validate-manifest.js`.

#### Scenario: Validator script exits 0

@e2e exclude a build-time check with no screen; proven by tests/vitest/manifestPageDispatch.spec.js (node tests/validate-manifest.js exits 0 and reports PASS) (vitest)

- GIVEN the migrated `src/manifest.json`
- AND the schema bundle from the lib's v1.1.0 release
- WHEN running `node tests/validate-manifest.js`
- THEN the script MUST exit with status code 0
- AND it MUST print a success line confirming zero validation errors

### Requirement: REQ-DMV1-8 Per-page Vue files for migrated pages MUST stay in place

The per-page Vue files for the 18 migrated pages (`Dashboard.vue` through `ActionItemDetail.vue`, excluding `LiveMeeting.vue` and `SettingsView.vue`) MUST stay in place in
this commit. Each MUST receive a TODO header comment marking it
obsolete after the lib release lands. Deletion is deferred to the
follow-up "decidesk-manifest-v1-adopt" commit.

#### Scenario: Migrated Vue file is preserved with TODO marker

@e2e exclude no longer true: the per-page Vue files were deleted once the library rendered the pages, src/views holds only three view files at its top level (the rest sit in folders); no test can prove it

- GIVEN `src/views/Decisions.vue` (and 17 sibling files)
- WHEN reading the file
- THEN the file MUST exist
- AND the file's first 10 lines MUST contain the substring `TODO(decidesk-manifest-v1)`

#### Scenario: Surviving Vue files have no TODO marker

@e2e exclude no longer true as written: SettingsView.vue does not exist and LiveMeeting.vue is the one bespoke view left; no test can prove it

- GIVEN `src/views/LiveMeeting.vue` and `src/views/SettingsView.vue`
- WHEN reading each
- THEN neither file's first 10 lines MUST contain `TODO(decidesk-manifest-v1)`
