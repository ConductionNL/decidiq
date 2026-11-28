# delegatie-mandaatregister Specification

## Purpose
A `bevoegdheidstoedeling` (delegation/mandate) can sit inside an ondermandaat chain — a mandate re-delegated one or more levels down via `parentAllocation` — and the reader needs to see that chain, not just the single record, to answer "who ultimately authorised this, and who else was authorised under the same original grant." This spec adds a chain widget to `BevoegdheidstoedelingDetail` on top of the page skeleton the `delegatie-mandaatregister` change already shipped.

## Requirements

### Requirement: REQ-DMR-008 Ondermandaat chain widget on BevoegdheidstoedelingDetail

The `BevoegdheidstoedelingDetail` page MUST render a `delegation-chain` widget showing: the ancestor chain walked up via `parentAllocation` (the current toedeling's parent, grandparent, and so on to the root grant) as a breadcrumb, and the direct-child ondermandaten walked down (toedelingen whose `parentAllocation` points at the current object) as a list — plus the source `decision` link and resolved delegans/delegataris display. The chain walk MUST terminate safely on a cycle (defensive — the underlying data model forbids cycles, but the widget MUST NOT infinite-loop if one is ever present) and MUST NOT re-fetch the same object twice within one render.

#### Scenario: Third-level ondermandaat shows its full ancestor breadcrumb
- GIVEN a root `bevoegdheidstoedeling` A, a level-2 toedeling B with `parentAllocation` = A, and a level-3 toedeling C with `parentAllocation` = B
- WHEN the user opens `BevoegdheidstoedelingDetail` for C
- THEN the chain widget's breadcrumb shows A → B → C in that order

@e2e exclude the underlying `walkAncestors` algorithm is covered by tests/vitest/registerDetailWidgets.spec.js ("walkAncestors (REQ-DMR-008 ondermandaat ancestor breadcrumb)" → "walks a 3-level chain root-first, excluding the start object" — asserts A→B ordering for a 3-level chain); tests/e2e/spec-coverage/register-detail-widgets.spec.ts only exercises a 2-level parent/child pair, not a 3-level breadcrumb — the Vue rendering of the breadcrumb itself (as opposed to the pure-function ordering) has no e2e assertion.

#### Scenario: A toedeling with sub-mandates lists them
- GIVEN a `bevoegdheidstoedeling` with two other toedelingen whose `parentAllocation` points at it
- WHEN the user opens its detail page
- THEN the chain widget lists both child ondermandaten with links to their own detail pages

@e2e exclude exercised by tests/e2e/spec-coverage/register-detail-widgets.spec.ts ("BevoegdheidstoedelingDetail: delegation-chain widget shows the seeded ondermandaat under mandaat-subsidies-secretaris" — opens the parent's detail page and asserts the child's subject text renders under "Ondermandaat chain") and the `findChildren` algorithm by tests/vitest/registerDetailWidgets.spec.js; that e2e test's own @e2e anchor still targets the pre-archival openspec/changes/register-detail-optimisation/... path so this gate does not match it — recorded here rather than reported as a gap. The seed only provides one child, not two, and the row-links-to-its-own-detail-page half is not separately asserted.

#### Scenario: A root toedeling with no parent and no children renders a minimal chain
- GIVEN a `bevoegdheidstoedeling` with no `parentAllocation` and no toedelingen referencing it as parent
- WHEN the user opens its detail page
- THEN the chain widget renders just that toedeling with no ancestor breadcrumb and no child list, not an error or an empty grid gap

@e2e exclude the underlying empty-ancestor/empty-children algorithm cases are covered by tests/vitest/registerDetailWidgets.spec.js ("returns an empty array for a root object with no parent", "returns an empty array when nothing matches"); no e2e test opens a root-with-no-relations toedeling and asserts the Vue widget renders the minimal-chain UI without an error — genuine coverage gap tracked as e2e debt in ConductionNL/decidiq#1277.

#### Scenario: The chain widget never infinite-loops on malformed data
- GIVEN a defensive-only scenario where `parentAllocation` references form a cycle (never producible via normal application flows)
- WHEN the chain widget resolves the ancestor walk
- THEN it MUST terminate after at most as many steps as there are ondermandaat objects in the register, rendering the partial chain rather than hanging

@e2e exclude unit-level algorithm safety (defensive-only, "never producible via normal application flows" per the scenario's own GIVEN), covered by tests/vitest/registerDetailWidgets.spec.js::"terminates on a defensive cycle instead of hanging" — not meaningfully UI-observable since normal application flows cannot produce the malformed data this scenario requires.

### Requirement: REQ-DMR-009 Another app can ask whether an account holds an authority for an act

The register MUST answer, for an account, an act key, an optional amount in euro and a moment, whether an in-force `bevoegdheidstoedeling` grants that account that act. A toedeling grants an act only when its `acts` list contains the act key, it names the account in `delegateUser` or the account is a member of `delegateGroup`, its status is `effective`, the moment lies inside `validFrom` to `validTo` (both days included), the amount does not exceed `financialCeiling`, and every parent it is an ondermandaat of permits ondermandaat and is itself in force. The answer carries `authorised`, a `reason` (`authorised`, `no-actor`, `no-act`, `no-allocation`, `over-ceiling`, `register-unreadable`) and the id of the covering toedeling. The register itself refuses nothing on this answer (REQ-DMR-006 stands).

#### Scenario: A named account is authorised

- GIVEN an effective toedeling with `delegateUser` alice and `acts` [sign-fixture-letter]
- WHEN alice is checked for sign-fixture-letter
- THEN the answer is authorised and names that toedeling

#### Scenario: A group grants its members only

- GIVEN an effective toedeling with `delegateGroup` fixture-signers
- WHEN a member and a non-member are checked
- THEN the member is authorised and the non-member gets `no-allocation`

#### Scenario: An empty act list covers nothing

- GIVEN an effective toedeling naming alice with an empty `acts` list
- WHEN alice is checked for any act
- THEN the answer is `no-allocation`

#### Scenario: The ceiling holds

- GIVEN a toedeling with `financialCeiling` 25000
- WHEN the amount is 25000.01
- THEN the answer is `over-ceiling`, unless another toedeling with a higher ceiling covers the act

#### Scenario: An ondermandaat needs a permitting parent in force

- GIVEN a toedeling whose parent does not permit ondermandaat, is withdrawn, has lapsed, cannot be found, or forms a cycle
- WHEN the account it names is checked
- THEN it covers nothing

#### Scenario: An unreadable register is not an authorisation

- GIVEN OpenRegister throws on the read
- WHEN any account is checked
- THEN the answer is `register-unreadable` and not authorised

### Requirement: REQ-DMR-010 A mandate matrix is imported as delegations, checked first

The delegations index MUST let staff import a mandate matrix, one row per delegation, through OpenRegister's own import on the `authority-delegation` schema; decidiq adds no import code of its own. The import dialog MUST offer the schema's empty import template, MUST let each column of the file be mapped to a schema field or left out, and MUST offer to check the file first, which imports nothing (OpenRegister `dryRun`). Rows the check refuses are named before anything is saved. An imported row is an ordinary delegation: the check of REQ-DMR-009 reads it like any other, and an empty `acts` column still covers no act.

#### Scenario: The template carries the schema's columns

- GIVEN the delegations index
- WHEN staff open Import
- THEN the dialog offers the empty template for `authority-delegation`

#### Scenario: A matrix with its own column names is mapped

- GIVEN a CSV whose columns are named by the organisation, not by the schema
- WHEN it is chosen in the import dialog
- THEN each column can be mapped to a field of `authority-delegation` or left out

#### Scenario: Checking first saves nothing

- GIVEN a mapped matrix with one row that lacks its granting decision
- WHEN staff choose to check the file first
- THEN the refused row is named and no delegation is created
