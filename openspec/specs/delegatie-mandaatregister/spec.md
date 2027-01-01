# delegatie-mandaatregister Specification

## Purpose

A queryable delegatie- en mandaatregister: `Bevoegdheidstoedeling` objects recording who may exercise which authority on whose behalf — delegatie, mandaat, volmacht, or machtiging (Awb afdeling 10.1.1/10.1.2) — with delegans and delegataris, scope and limits, wettelijke grondslag, a trace to the authorizing delegatie-/mandaatbesluit (`Decision`), a validity window, ondermandaat chains, register views (per delegans, per delegataris, in-force-on-date, search, CSV export), live public publication via OpenRegister's published-predicate, an assistive bevoegdheidsgrondslag link from Decision details, and declarative expiry notifications. The register stores *relations*, not documents: publication of the delegatiebesluit text itself (CVDR/DROP) belongs to the verordeningenregister capability. The register documents authority; it never enforces it.

**Standards**: Awb afdeling 10.1.1 (mandaat) / 10.1.2 (delegatie), BW Boek 3 titel 3 (volmacht), Schema.org (`AuthorizeAction` via the register's `x-schema-org` marker convention), OpenRaadsinformatie (`Besluit` linkage)
**Feature tier**: V1
**Legal reference**: Awb art. 10:3-10:12 (mandaat), 10:13-10:21 (delegatie); mandaatregister raadpleegbaarheid

A `bevoegdheidstoedeling` (delegation/mandate) can sit inside an ondermandaat chain — a mandate re-delegated one or more levels down via `parentAllocation` — and the reader needs to see that chain, not just the single record, to answer "who ultimately authorised this, and who else was authorised under the same original grant." This spec adds a chain widget to `BevoegdheidstoedelingDetail` on top of the page skeleton the `delegatie-mandaatregister` change already shipped.

## Requirements

### Requirement: REQ-DMR-001 Bevoegdheidstoedeling schema

The system MUST provide a `Bevoegdheidstoedeling` OpenRegister schema in the decidesk register, shipped as fragment `lib/Settings/register.d/54-delegatie-mandaatregister.json` (ADR-037 — the base `decidesk_register.json` is never edited for the new schema), carrying: `type` (required enum: `delegatie`, `mandaat`, `volmacht`, `machtiging`); the delegans/mandaatgever as `delegans` (UUID reference to a GovernanceBody) and/or `delegansOmschrijving` (role description, e.g. "burgemeester") — at least one MUST be present; the delegataris/gemandateerde as `delegatarisBody` (GovernanceBody reference), `delegatarisFunctie` (function/role description, e.g. "afdelingshoofd Samenleving"), and/or `delegatarisPersoon` (Person reference) — at least one MUST be present; `onderwerp` (subject/scope description, required); limits `financieelPlafond` (monetary amount, optional), `beperkingen` (subject constraints text, optional), and `ondermandaatToegestaan` (boolean, default false); `wettelijkeGrondslag` (array of legal-basis citations, same shape as the verordeningenregister capability, e.g. "Awb art. 10:3"); `besluit` (required UUID reference to the authorizing `Decision` — the delegatie-/mandaatbesluit); `geldigVanaf` (date, required) and `geldigTot` (date, optional); and `ingetrokkenDoor` (optional UUID reference to the revoking `Decision`). Every property MUST carry a `title`; the manifest and all widget/filter sources MUST reference the schema by its slug `bevoegdheidstoedeling`.

#### Scenario: Register a mandaat traced to its mandaatbesluit

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/DelegationScenariosRegisterTest.php (testAMandateTracedToItsGrantingDecisionFits: the mandate payload fits, body and decision are UUID references) (phpunit)

- GIVEN the governance body "College van B&W" and a seed Decision "Algemeen mandaatbesluit 2026"
- WHEN staff create a Bevoegdheidstoedeling with type `mandaat`, delegans = College van B&W, delegatarisFunctie "gemeentesecretaris", onderwerp "afdoening subsidieaanvragen", financieelPlafond 25000, besluit = that Decision, geldigVanaf 2026-01-01
- THEN a `bevoegdheidstoedeling` object MUST be created in the decidesk register referencing the GovernanceBody and Decision by UUID

#### Scenario: Missing authorizing decision refused

@e2e exclude schema validation OpenRegister enforces, not a page; proven by tests/Unit/Settings/AuthorityDelegationRegisterTest.php (testADelegationNeedsItsGrantingDecision: decision is required and a uuid reference) (phpunit)

- GIVEN a staff user creating a Bevoegdheidstoedeling
- WHEN they submit without a `besluit` reference or without any delegataris field
- THEN OpenRegister schema validation MUST reject the request and no object is created

#### Scenario: Register fragment is additive

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/DelegationScenariosRegisterTest.php (testTheDelegationSchemaComesOnlyFromFragments: the base register declares no delegation schema; fragment 54 and its rename in 86 carry it) (phpunit)

- GIVEN a decidiq installation upgrading to this change
- WHEN the register configuration is loaded
- THEN the Bevoegdheidstoedeling schema is registered from fragment `54-delegatie-mandaatregister.json`
- AND no existing schema definition in `decidesk_register.json` is removed or restructured

### Requirement: REQ-DMR-002 Declarative status lifecycle with intrekking traced to a revoking decision

The `Bevoegdheidstoedeling` schema MUST declare its status workflow exclusively via the canonical `x-openregister-lifecycle` dialect (ADR-031; keys `field`/`initial`/`states`/`terminal`/`transitions`, keyword `initial` — never `initialState`/`default`): field `status`, initial `concept`, states `concept → van-kracht → ingetrokken | vervallen`, with `ingetrokken` and `vervallen` terminal. Transitions outside the declared map MUST be rejected by OpenRegister; the app SHALL NOT implement a parallel state machine. The intrekking UI action MUST require selecting the revoking Decision and MUST store it in `ingetrokkenDoor` in the same save, so every `ingetrokken` toedeling traces to the besluit that revoked it. `vervallen` records lapse by time (geldigTot passed) or by the underlying besluit expiring, without a revoking decision.

#### Scenario: Toedeling comes into force and is later revoked

@e2e exclude a declared lifecycle, not a page; proven by tests/Unit/Settings/DelegationScenariosRegisterTest.php (testADelegationComesIntoForceAndIsRevokedByADecision) and tests/Unit/Settings/AuthorityDelegationRegisterTest.php (testRevokeAsksForTheRevokingDecisionAndSavesItWithTheMove) (phpunit)

- GIVEN a Bevoegdheidstoedeling in status `concept`
- WHEN staff set it to `van-kracht`, and later revoke it selecting the Decision "Intrekkingsbesluit mandaat inkoop 2026"
- THEN the object transitions `concept → van-kracht → ingetrokken`
- AND `ingetrokkenDoor` references that revoking Decision by UUID

#### Scenario: Undeclared transition rejected declaratively

@e2e exclude the declared lifecycle map OpenRegister enforces, not a page; proven by tests/Unit/Settings/AuthorityDelegationRegisterTest.php (testTheLifecycleEndsInWithdrawnOrLapsed: withdrawn and lapsed are terminal and no transition leaves them) (phpunit)

- GIVEN a Bevoegdheidstoedeling in status `ingetrokken`
- WHEN any user attempts to set the status back to `van-kracht`
- THEN OpenRegister MUST reject the transition per the declared transition map (no app-side guard code involved)

### Requirement: REQ-DMR-003 Ondermandaat chains are permitted, displayed, and cycle-free

A `Bevoegdheidstoedeling` MAY reference its parent toedeling via `parentToedeling` (UUID self-reference, optional). The system MUST accept a `parentToedeling` only when the referenced parent exists and has `ondermandaatToegestaan: true`; the guard MUST be enforced server-side on save, MUST fail closed, and MUST reject any chain in which walking the parent references revisits a node (self-parent and longer cycles alike). The detail view MUST display the chain: the toedeling's depth (hoofdmandaat = depth 0) and its ancestors up to the root, and the register views MUST allow following the chain in both directions (parent link, list of ondermandaten).

#### Scenario: Ondermandaat under a permitting parent

@e2e tests/e2e/delegatie-mandaatregister.spec.ts
- GIVEN a van-kracht mandaat to the gemeentesecretaris with `ondermandaatToegestaan: true`
- WHEN staff create an ondermandaat with `parentToedeling` set to it, delegatarisFunctie "afdelingshoofd Samenleving", and financieelPlafond 5000
- THEN the ondermandaat is created and its detail page shows depth 1 with the parent chain to the hoofdmandaat

#### Scenario: Parent forbids ondermandaat

@e2e exclude a save guard, not a page; proven by tests/Unit/Service/OndermandaatGuardServiceTest.php (testAParentThatForbidsOndermandaatIsRefusedByName) (phpunit)

- GIVEN a toedeling with `ondermandaatToegestaan: false`
- WHEN staff attempt to create a toedeling with `parentToedeling` referencing it
- THEN the save MUST be rejected with an error naming the parent's ondermandaat prohibition
- AND no object is created

#### Scenario: Cycle refused

@e2e exclude a save guard, not a page; proven by tests/Unit/Service/OndermandaatGuardServiceTest.php (testASelfParentAndALongerCycleAreRefused) (phpunit)

- GIVEN toedeling A with parent B, and B with parent A attempted (or A referencing itself)
- WHEN the save runs
- THEN the guard MUST reject the write with a cycle error
- AND the stored objects are unchanged

### Requirement: REQ-DMR-004 Register views — per delegans, per delegataris, in-force-on-date, search, CSV export

The system MUST provide a Bevoegdheidstoedelingen index page and detail page as manifest pages in a `src/manifest.d/` fragment (ADR-037; `register: decidesk`, `schema: bevoegdheidstoedeling`, slug references only). The index MUST support: filtering per delegans (GovernanceBody or role description), per delegataris (body, function, or person), per `type`, and per `status`; a "geldig op" date filter answering "which toedelingen are in force on date X" as a pure query — status `van-kracht` AND `geldigVanaf <= X` AND (`geldigTot` empty OR `geldigTot >= X`) — with no per-row resolution service; full-text search over onderwerp, beperkingen, and delegataris description; and CSV export via `ExportService` + `CnMassExportDialog` including type, delegans, delegataris, onderwerp, financieelPlafond, wettelijke grondslag, besluit, geldigheid, and status.

#### Scenario: Who may decide what on a given date

@e2e tests/e2e/delegatie-mandaatregister.spec.ts
- GIVEN toedelingen with geldigVanaf/geldigTot windows around 2026-06-01, of which one is `ingetrokken`
- WHEN a staff user sets the "geldig op" filter to 2026-06-01
- THEN exactly the `van-kracht` toedelingen whose validity window covers that date are listed
- AND the ingetrokken toedeling is absent

#### Scenario: Per-delegataris view and export

- GIVEN five toedelingen of which two name the delegatarisFunctie "gemeentesecretaris"
- WHEN the user filters on that delegataris and exports via the mass-export dialog
- THEN the list shows the two toedelingen and the CSV contains their type, delegans, onderwerp, financieelPlafond, besluit reference, geldigheid, and status

### Requirement: REQ-DMR-005 Public register via the OR published-predicate on the live object

The system MUST make the public delegatie- en mandaatregister available through OpenRegister's anonymous RBAC published-predicate surface, following the toezeggingen-register predicate-on-live-object pattern: the `Bevoegdheidstoedeling` schema declares an `authorization.read` rule granting the `public` group read access while `publicatiedatum <= $now`, and staff publish a toedeling by setting `publicatiedatum` (withdraw by setting `depublicatiedatum`). Because the predicate sits on the live object, the public register MUST reflect status changes (an intrekking, a vervallen lapse) without any republication step. The schema SHALL NOT carry internal-only fields (no confidential remarks property), so the whole object is publishable by construction; this constraint MUST be recorded in the schema `description`. The system SHALL NOT serve app-local anonymous pages and SHALL NOT introduce a derived publication payload for this register. Publication MUST never happen without an explicit staff action.

#### Scenario: Published toedeling is anonymously readable

@e2e exclude the public read rule is register configuration OpenRegister enforces; proven by tests/Unit/Settings/AuthorityDelegationRegisterTest.php (testThePublicReadsAPublishedToedelingUntilItIsWithdrawn) (phpunit)

- GIVEN a Bevoegdheidstoedeling published by staff (publicatiedatum in the past)
- WHEN an unauthenticated client reads the OR published-predicate surface
- THEN the toedeling is returned with type, delegans, delegataris, onderwerp, limits, grondslag, geldigheid, and status

#### Scenario: Intrekking is live on the public register

@e2e exclude the public read rule is register configuration OpenRegister enforces on the live object; proven by tests/Unit/Settings/AuthorityDelegationRegisterTest.php (testThePublicReadsAPublishedToedelingUntilItIsWithdrawn: the rule matches on publication dates only, never on status, so a status change shows on the next read) (phpunit)

- GIVEN a published toedeling in status `van-kracht`
- WHEN staff revoke it (status `ingetrokken`, `ingetrokkenDoor` set)
- THEN the next anonymous read shows status `ingetrokken` without any republish step

#### Scenario: Unpublished toedeling is not public

@e2e exclude the public read rule is register configuration OpenRegister enforces; proven by tests/Unit/Settings/AuthorityDelegationRegisterTest.php (testThePublicReadsAPublishedToedelingUntilItIsWithdrawn) (phpunit)

- GIVEN a Bevoegdheidstoedeling without `publicatiedatum`
- WHEN an unauthenticated client queries the published surface
- THEN the toedeling is not returned

### Requirement: REQ-DMR-006 Assistive bevoegdheidsgrondslag link on Decision — never enforcement

The existing `Decision` schema MUST gain a nullable `bevoegdheidsgrondslag` property (UUID reference to a `Bevoegdheidstoedeling`), and the Decision detail page MUST display it, when set, as "genomen krachtens" with a link to the toedeling's detail page. The linkage is assistive documentation only: the system SHALL NOT block, warn on, or otherwise gate any Decision creation, transition, or enactment on the presence, validity window, limits, or status of a referenced (or absent) toedeling. The toedeling detail page SHOULD list decisions that reference it (reverse lookup).

#### Scenario: Decision records the mandate it was taken under

@e2e tests/e2e/delegatie-mandaatregister.spec.ts
- GIVEN a van-kracht mandaat "afdoening subsidieaanvragen" and a Decision taken by the gemandateerde
- WHEN staff set the Decision's bevoegdheidsgrondslag to that toedeling
- THEN the Decision detail shows the toedeling as "genomen krachtens" linking to its detail page

#### Scenario: No enforcement without or outside a mandate

@e2e exclude absence of a guard, not a page; proven by tests/Unit/Settings/DelegationScenariosRegisterTest.php (testADecisionIsNeverGatedOnItsAuthorityBasis: optional, no lifecycle guard, no lib reader) (phpunit)

- GIVEN a Decision with no bevoegdheidsgrondslag, and another Decision referencing an `ingetrokken` toedeling
- WHEN either Decision is created, transitioned, or enacted
- THEN no block, error, or warning is raised on account of the bevoegdheidsgrondslag
- AND both flows behave identically to a Decision without the property

### Requirement: REQ-DMR-007 Declarative geldigheid-expiry notifications

Expiry reminders MUST be declared exclusively via the canonical `x-openregister-notifications` dialect (ADR-031) on the `Bevoegdheidstoedeling` schema: scheduled triggers that notify the responsible staff group when a toedeling in status `van-kracht` approaches its `geldigTot` (provisional windows: 60 days and 14 days before), with Dutch and English subjects. No notification MUST be sent for toedelingen without `geldigTot` or in a terminal status. The app SHALL NOT dispatch these notifications imperatively and SHALL NOT introduce a bespoke reminder BackgroundJob.

#### Scenario: Expiry rappel fires

@e2e exclude a scheduled notification declared in the register, not a page; proven by tests/Unit/Settings/AuthorityDelegationRegisterTest.php (testTheExpiryRemindersWatchTheEndDate) (phpunit)

- GIVEN a `van-kracht` toedeling whose geldigTot is 10 days from now
- WHEN the scheduled notification trigger evaluates
- THEN the responsible staff recipients receive a Nextcloud notification naming the toedeling and its expiry date

#### Scenario: Terminal and open-ended toedelingen stay silent

@e2e exclude a scheduled notification declared in the register, not a page; proven by tests/Unit/Settings/AuthorityDelegationRegisterTest.php (testTheExpiryRemindersWatchTheEndDate: the trigger needs status effective and a validTo within the window, so a withdrawn or open-ended one never matches) (phpunit)

- GIVEN an `ingetrokken` toedeling with geldigTot 10 days from now and a `van-kracht` toedeling without geldigTot
- WHEN the scheduled notification trigger evaluates
- THEN no notification is sent for either

### Requirement: REQ-DMR-008 Ondermandaat chain widget on BevoegdheidstoedelingDetail

The `BevoegdheidstoedelingDetail` page MUST render a `delegation-chain` widget showing: the ancestor chain walked up via `parentAllocation` (the current toedeling's parent, grandparent, and so on to the root grant) as a breadcrumb, and the direct-child ondermandaten walked down (toedelingen whose `parentAllocation` points at the current object) as a list — plus the source `decision` link and resolved delegans/delegataris display. The chain walk MUST terminate safely on a cycle (defensive — the underlying data model forbids cycles, but the widget MUST NOT infinite-loop if one is ever present) and MUST NOT re-fetch the same object twice within one render.

#### Scenario: Third-level ondermandaat shows its full ancestor breadcrumb
@e2e tests/e2e/delegation-chain-widget.spec.ts
- GIVEN a root `bevoegdheidstoedeling` A, a level-2 toedeling B with `parentAllocation` = A, and a level-3 toedeling C with `parentAllocation` = B
- WHEN the user opens `BevoegdheidstoedelingDetail` for C
- THEN the chain widget's breadcrumb shows A → B → C in that order


#### Scenario: A toedeling with sub-mandates lists them
@e2e tests/e2e/delegation-chain-widget.spec.ts
- GIVEN a `bevoegdheidstoedeling` with two other toedelingen whose `parentAllocation` points at it
- WHEN the user opens its detail page
- THEN the chain widget lists both child ondermandaten with links to their own detail pages


#### Scenario: A root toedeling with no parent and no children renders a minimal chain
@e2e tests/e2e/delegation-chain-widget.spec.ts
- GIVEN a `bevoegdheidstoedeling` with no `parentAllocation` and no toedelingen referencing it as parent
- WHEN the user opens its detail page
- THEN the chain widget renders just that toedeling with no ancestor breadcrumb and no child list, not an error or an empty grid gap

#### Scenario: The chain widget never infinite-loops on malformed data
- GIVEN a defensive-only scenario where `parentAllocation` references form a cycle (never producible via normal application flows)
- WHEN the chain widget resolves the ancestor walk
- THEN it MUST terminate after at most as many steps as there are ondermandaat objects in the register, rendering the partial chain rather than hanging

@e2e exclude unit-level algorithm safety (defensive-only, "never producible via normal application flows" per the scenario's own GIVEN), covered by tests/vitest/registerDetailWidgets.spec.js::"terminates on a defensive cycle instead of hanging" — not meaningfully UI-observable since normal application flows cannot produce the malformed data this scenario requires.

### Requirement: REQ-DMR-009 Another app can ask whether an account holds an authority for an act

The register MUST answer, for an account, an act key, an optional amount in euro and a moment, whether an in-force `bevoegdheidstoedeling` grants that account that act. A toedeling grants an act only when its `acts` list contains the act key, it names the account in `delegateUser` or the account is a member of `delegateGroup`, its status is `effective`, the moment lies inside `validFrom` to `validTo` (both days included), the amount does not exceed `financialCeiling`, and every parent it is an ondermandaat of permits ondermandaat and is itself in force. The answer carries `authorised`, a `reason` (`authorised`, `no-actor`, `no-act`, `no-allocation`, `over-ceiling`, `register-unreadable`) and the id of the covering toedeling. The register itself refuses nothing on this answer (REQ-DMR-006 stands).

#### Scenario: A named account is authorised

@e2e exclude authority check with no screen of its own; proven by tests/Unit/Service/DelegatedAuthorityCheckTest.php (testANamedAccountIsAuthorised) (phpunit)

- GIVEN an effective toedeling with `delegateUser` alice and `acts` [sign-fixture-letter]
- WHEN alice is checked for sign-fixture-letter
- THEN the answer is authorised and names that toedeling

#### Scenario: A group grants its members only

@e2e exclude authority check with no screen of its own; proven by tests/Unit/Service/DelegatedAuthorityCheckTest.php (testAGroupGrantsItsMembersOnly) (phpunit)

- GIVEN an effective toedeling with `delegateGroup` fixture-signers
- WHEN a member and a non-member are checked
- THEN the member is authorised and the non-member gets `no-allocation`

#### Scenario: An empty act list covers nothing

@e2e exclude a server-side check with no screen; proven by tests/Unit/Service/DelegatedAuthorityCheckTest.php (testAnUncoveredActIsRefused: beside a row with an empty acts list, an act no row names answers no-allocation) (phpunit)

- GIVEN an effective toedeling naming alice with an empty `acts` list
- WHEN alice is checked for any act
- THEN the answer is `no-allocation`

#### Scenario: The ceiling holds

@e2e exclude authority check with no screen of its own; proven by tests/Unit/Service/DelegatedAuthorityCheckTest.php (testTheFinancialCeilingHolds) (phpunit)

- GIVEN a toedeling with `financialCeiling` 25000
- WHEN the amount is 25000.01
- THEN the answer is `over-ceiling`, unless another toedeling with a higher ceiling covers the act

#### Scenario: An ondermandaat needs a permitting parent in force

@e2e exclude authority check with no screen of its own; proven by tests/Unit/Service/DelegatedAuthorityCheckTest.php (testAnOndermandaatNeedsAPermittingParentInForce) (phpunit)

- GIVEN a toedeling whose parent does not permit ondermandaat, is withdrawn, has lapsed, cannot be found, or forms a cycle
- WHEN the account it names is checked
- THEN it covers nothing

#### Scenario: An unreadable register is not an authorisation

@e2e exclude failure path of the authority check, not drivable from a page; proven by tests/Unit/Service/DelegatedAuthorityCheckTest.php (testAnUnreadableRegisterIsNotAnAuthorisation) (phpunit)

- GIVEN OpenRegister throws on the read
- WHEN any account is checked
- THEN the answer is `register-unreadable` and not authorised

### Requirement: REQ-DMR-010 A mandate matrix is imported as delegations, checked first

The delegations index MUST let staff import a mandate matrix, one row per delegation, through OpenRegister's own import on the `authority-delegation` schema; decidiq adds no import code of its own. The import dialog MUST offer the schema's empty import template, MUST let each column of the file be mapped to a schema field or left out, and MUST offer to check the file first, which imports nothing (OpenRegister `dryRun`). Rows the check refuses are named before anything is saved. An imported row is an ordinary delegation: the check of REQ-DMR-009 reads it like any other, and an empty `acts` column still covers no act.

#### Scenario: The template carries the schema's columns

@e2e tests/e2e/delegatie-mandaatregister-import.spec.ts
- GIVEN the delegations index
- WHEN staff open Import
- THEN the dialog offers the empty template for `authority-delegation`

#### Scenario: A matrix with its own column names is mapped

@e2e tests/e2e/delegatie-mandaatregister-import.spec.ts
- GIVEN a CSV whose columns are named by the organisation, not by the schema
- WHEN it is chosen in the import dialog
- THEN each column can be mapped to a field of `authority-delegation` or left out

#### Scenario: Checking first saves nothing

@e2e tests/e2e/delegatie-mandaatregister-import.spec.ts
- GIVEN a mapped matrix with one row that lacks its granting decision
- WHEN staff choose to check the file first
- THEN the refused row is named and no delegation is created

### Requirement: REQ-DMR-011 Another app can list the authorities an account holds

The register MUST list, for an account and a moment, every in-force delegation that names the account in `delegateUser` or through membership of `delegateGroup`, with its id, its `acts`, its `financialCeiling` and its `validTo`. A delegation is in force under the same rules REQ-DMR-009 applies (status `effective`, the moment inside its window, every ondermandaat parent permitting and in force). A delegation with an empty `acts` list is not listed, because it covers no act. An unreadable register answers that it could not be read, never an empty list.

#### Scenario: The account's in-force delegations are listed

@e2e exclude service answer with no screen of its own; proven by tests/Unit/Service/AuthorityHoldersTest.php (testTheAccountsInForceDelegationsAreListed) (phpunit)

- GIVEN an effective delegation naming alice for [sign-fixture-letter] with ceiling 25000, a withdrawn one naming alice, and an effective one naming bob
- WHEN the authorities alice holds are listed
- THEN only the first is listed, with its acts and ceiling

#### Scenario: A group delegation is listed for its members

@e2e exclude service answer with no screen of its own; proven by tests/Unit/Service/AuthorityHoldersTest.php (testAGroupDelegationIsListedForItsMembers) (phpunit)

- GIVEN an effective delegation for the group fixture-signers
- WHEN the authorities of a member and of a non-member are listed
- THEN the member's list holds it and the non-member's does not

#### Scenario: An unreadable register is not an empty list

@e2e exclude failure path, not drivable from a page; proven by tests/Unit/Service/AuthorityHoldersTest.php (testAnUnreadableRegisterIsNotAnEmptyList) (phpunit)

- GIVEN OpenRegister throws on the read
- WHEN the authorities of any account are listed
- THEN the answer says the register could not be read

### Requirement: REQ-DMR-012 Another app can ask who holds an authority for an act

The register MUST answer, for an act key, an optional amount in euro and a moment, which accounts and which groups hold an in-force delegation that covers the act within its ceiling, and the ids of those delegations, under the rules of REQ-DMR-009. An asking app uses the answer to route an act its requester may not perform to someone who may. A delegation over its ceiling for the amount does not count. An unreadable register answers that it could not be read.

#### Scenario: The holders of an act are named

@e2e exclude service answer with no screen of its own; proven by tests/Unit/Service/AuthorityHoldersTest.php (testTheHoldersOfAnActAreNamed) (phpunit)

- GIVEN effective delegations for sign-fixture-letter naming alice (ceiling 1000) and the group fixture-signers (no ceiling), and one naming carol for another act
- WHEN the holders of sign-fixture-letter for 5000 are asked
- THEN the answer names the group fixture-signers and not alice or carol

#### Scenario: A lapsed ondermandaat holds nothing

@e2e exclude service answer with no screen of its own; proven by tests/Unit/Service/AuthorityHoldersTest.php (testALapsedOndermandaatHoldsNothing) (phpunit)

- GIVEN a delegation for the act whose parent is withdrawn
- WHEN the holders of the act are asked
- THEN the account it names is not among them

### Requirement: REQ-DMR-013 Each use of an authority is recorded, append-only

The register MUST record a use of an authority, by an account for an act on a subject (with an optional amount and the asking app), only when the check of REQ-DMR-009 authorises that account for that act and amount at that moment; the record names the covering delegation and the moment. A use the check does not authorise is not recorded, and the answer carries the check's reason. Recorded uses are never changed or deleted: the `authority-use` schema opens no write on the object API, and only the register writes it. The secretariat and administrators read the log; the register lists the uses per subject and per delegation.

#### Scenario: An authorised use is recorded

@e2e exclude server-side log write; proven by tests/Unit/Service/AuthorityUseLogTest.php (testAnAuthorisedUseIsRecorded) (phpunit)

- GIVEN alice holds an effective delegation for sign-fixture-letter
- WHEN alice's use of sign-fixture-letter on subject S is recorded
- THEN one `authority-use` row names alice, the act, S and the delegation, and the uses of S list it

#### Scenario: An unauthorised use is not recorded

@e2e exclude server-side log write; proven by tests/Unit/Service/AuthorityUseLogTest.php (testAnUnauthorisedUseIsNotRecorded) (phpunit)

- GIVEN bob holds no delegation for sign-fixture-letter
- WHEN bob's use is recorded
- THEN nothing is written and the answer is `no-allocation`

#### Scenario: The log is not writable through the object API

@e2e exclude a property of the register file, not of a page; proven by tests/Unit/Service/AuthorityUseLogTest.php (testTheLogIsNotWritableThroughTheObjectApi) (phpunit)

- GIVEN the `authority-use` schema
- WHEN its authorization is read
- THEN it grants read to the secretariat and administrators and no create, update or delete

## Non-Functional Requirements

- **Performance:** the index, the "geldig op" filter, and the chain display answer from indexed OR list queries; rendering a 200-row register or one detail chain MUST NOT trigger per-row N+1 object fetches.
- **Accessibility:** list, detail, and public pages MUST meet WCAG 2.1 AA; the ondermandaat chain display MUST be navigable by keyboard and announced by screen readers.
- **Internationalization:** Dutch and English MUST be supported (ADR-005); Dutch legal terms (mandaat, delegatie, volmacht, machtiging, ondermandaat, geldig op) remain untranslated domain vocabulary in both locales; i18n keys in English.

## Acceptance Criteria

- [ ] Register fragment `54-delegatie-mandaatregister.json` imports cleanly on a fresh instance with schema, lifecycle, relations, publication predicate, and notifications
- [ ] A toedeling cannot be created without besluit/delegataris; undeclared lifecycle transitions are rejected by OR alone
- [ ] Ondermandaat guard rejects forbidden parents, self-parents, and cycles server-side
- [ ] "Geldig op" filter returns exactly the in-force set for boundary dates (day of geldigVanaf, day of geldigTot)
- [ ] Published toedelingen are anonymously readable and reflect intrekking live; unpublished ones are not returned
- [ ] Decision detail shows the assistive bevoegdheidsgrondslag link; no flow blocks on its absence or invalidity
- [ ] Expiry notifications fire declaratively and never for terminal or open-ended toedelingen
- [ ] Seed data provides a delegatie, a mandaat with a published ondermandaat chain, a concept volmacht, and an ingetrokken machtiging traced to a revoking decision

## Notes

- Fragment number 54 is assigned to this change (ADR-037); 40–53 and 55–65 belong to sibling changes.
- Boundary with `verordeningenregister`: that sibling owns regeling-type *document* publication (CVDR/DROP, consolidated texts, wijzigingsbesluit versioning). A delegatie-/mandaatbesluit publishes its text there when it qualifies as a regeling; this register holds the queryable *relations* the besluit establishes and shares the `wettelijkeGrondslag` citation vocabulary.
- Adjacency with `urgent-decision-procedure`: spoedbevoegdheid (who may trigger an urgent procedure) is per-body `urgencyPolicy` configuration, not a Bevoegdheidstoedeling; a spoedbesluit MAY reference a toedeling via REQ-DMR-006 like any other Decision.
- Deliberately no MODIFIED delta on public-publication's eligibility-gates requirement: this register uses the predicate-on-live-object pattern (toezeggingen-register D4), and the carve-out lives in this capability's own ADDED requirements.
- ORI defines no delegation/mandate type; the schema uses the register's `x-schema-org` marker convention (`schema:AuthorizeAction`) with agent = delegans, participant = delegataris, object = the authorizing Decision.
