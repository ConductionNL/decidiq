# embargo-geheimhouding Specification

## Purpose

Gives decidiq the juridical geheimhouding and embargo layer on top of its existing confidentiality classifiers: a formal `Geheimhouding` record with a structured, configurable legal ground (Gemeentewet art. 87-89 with pre-2023 article labels, Woo art. 5.1), a bekrachtiging workflow where the ground requires it, an opheffing workflow whose lifting besluit routes the object into the normal publication machinery, a member-facing embargo with scheduled timed release, a geheimhoudingenregister per body, a view audit trail for stukken under geheimhouding, and declarative notifications. It builds ON the existing classifiers — `AgendaItem.confidentiality` (meeting-pack-board-book), `Decision.isPublished` (p3-citizen-participation), the public-publication deny-list and future-`publicatiedatum` primitive, the commissievergaderingen besloten access + audit precedent (REQ-CVG-010), and the records-management classification vocabulary (REQ-RMA-009) — and never introduces a parallel confidentiality vocabulary.

**Standards**: Gemeentewet art. 87-89 (geheimhouding, post Wet bevorderen integriteit en functioneren decentraal bestuur 2023; voorheen art. 25/55/86), Woo art. 5.1 (uitzonderingsgronden), Schema.org (`Action` for Geheimhouding, `DefinedTerm`/`DefinedTermSet` for grounds, `DigitalDocument` + `DigitalDocumentPermission` semantics for embargo), OpenRaadsinformatie (Geheimhouding records are never exposed on ORI; post-opheffing publications keep the existing `legalBasis` → `classification` mapping)
**Feature tier**: V1
**Legal reference**: Gemeentewet art. 87 (kring van geheimhouding), art. 88 (oplegging), art. 89 (opheffing); Woo art. 5.1 lid 1 (absolute gronden) en lid 2 (relatieve gronden)

A `geheimhouding` record moves through a legally meaningful lifecycle — imposed, awaiting/passed bekrachtiging (ratification), then dissolved — and a griffie needs to see that progression and its legal ground at a glance. This spec adds a status-timeline widget to `GeheimhoudingDetail` on top of the page skeleton the `embargo-geheimhouding` change already shipped, and fixes a genuine key-naming defect on the `Geheimhoudingen` index.

## Requirements

### Requirement: REQ-EMB-001 Geheimhouding record with structured legal ground

The system MUST support a `Geheimhouding` OpenRegister object (Schema.org `Action`: agent = imposing organ, object = target, startTime = imposedAt, endTime = liftedAt) attachable to exactly one target: a `DigitalDocument`, an `AgendaItem`, or a `Decision` (`scope` enum: `document` | `item` | `decision`, plus the target UUID). The record MUST carry: a reference to a `GeheimhoudingGrond` (structured legal ground — never free text), `imposedBy` (enum: `body` | `chair` | `college`, plus the `GovernanceBody` UUID), `imposedAt` (datetime), and a lifecycle declared exclusively via the canonical `x-openregister-lifecycle` dialect (ADR-031, keyword `initial`): field `lifecycle`, initial `opgelegd`, transitions `opgelegd → bekrachtigd → opgeheven` and `opgelegd → opgeheven` (permitted only when the ground does not require bekrachtiging), with `opgeheven` terminal. The app SHALL NOT implement an imperative state machine for this lifecycle.

Imposing a geheimhouding MUST drive the target's EXISTING classifier instead of a new vocabulary: on an `AgendaItem` target it MUST set `confidentiality: confidential` (meeting-pack-board-book REQ-005 enum); on a `Decision` target it MUST set `isPublished: "confidential"` (p3-citizen-participation enum); on a `DigitalDocument` target the document MUST be excluded from publication surfaces while the geheimhouding is active. For new geheimhouding records the structured ground supersedes the free-text `Decision.legalBasis` field; existing free-text `legalBasis` values MUST remain untouched (compatibility: the free-text field stays valid for non-geheimhouding legal citations).

#### Scenario: College imposes geheimhouding on a document for the raad

@e2e exclude server-side write and publication filter with no screen of their own; proven by tests/Unit/Service/ConfidentialityImposerTest.php (testImposingOnAPaperRecordsTheRestriction: an imposed restriction on the document with ground, imposing body and timestamp) and tests/Unit/Service/PublicationConfidentialityTest.php (testAConfidentialItemReachesNoPublicSurface: neither the item nor its papers reach any public surface)

- GIVEN a `DigitalDocument` attached to an agenda item of an upcoming council meeting
- WHEN the griffier records a geheimhouding with ground "Gemeentewet art. 87-89", imposedBy `college`, scope `document`
- THEN a `Geheimhouding` object MUST exist in state `opgelegd` referencing the document UUID, the ground, the college's governance body, and the imposition timestamp
- AND the document MUST be excluded from every publication surface while the geheimhouding is active

#### Scenario: Imposing on an agenda item drives the existing confidentiality enum

@e2e exclude server-side write with no screen of its own; proven by tests/Unit/Service/ConfidentialityImposerTest.php (testImposingOnAnAgendaItemClosesIt) asserting the item's existing confidentiality field becomes confidential (phpunit)

- GIVEN an `AgendaItem` with `confidentiality: internal`
- WHEN a geheimhouding with scope `item` is imposed on it
- THEN the agenda item's `confidentiality` MUST become `confidential`
- AND no new confidentiality field MUST be introduced on the agenda item

#### Scenario: Lifecycle transitions are guarded declaratively

@e2e exclude a save guard and the declared lifecycle map, not a page; proven by tests/Unit/Listener/LiftAfterRatificationGuardTest.php (testAGroundNeedingRatificationRefusesTheDirectLift) and tests/Unit/Settings/ConfidentialityRegisterTest.php (testTheDirectLiftIsGuardedOnUpdate) (phpunit)

- GIVEN a geheimhouding in state `opgelegd` whose ground requires bekrachtiging
- WHEN a direct transition to `opgeheven` is attempted
- THEN OpenRegister MUST reject the transition per the declared lifecycle map

### Requirement: REQ-EMB-002 Configurable ground list with dual Gemeentewet article labels

The system MUST provide a `GeheimhoudingGrond` OpenRegister object (Schema.org `DefinedTerm` in the `DefinedTermSet` "geheimhoudingsgronden") with: `name`, `citation` (statutory article reference), `legacyCitation` (optional pre-2023 article reference), `category` (enum: `gemeentewet` | `woo-absoluut` | `woo-relatief` | `overig`), `requiresBekrachtiging` (boolean), `description`, and `active` (boolean). Grounds MUST be data, not code: administrators MUST be able to add, edit, and deactivate grounds; deactivated grounds MUST remain resolvable on existing geheimhouding records but MUST NOT be selectable for new ones. The system MUST ship seed grounds covering the Gemeentewet geheimhoudingsartikelen carrying BOTH the post-2023 labels (art. 87, 88, 89 — Wet bevorderen integriteit en functioneren decentraal bestuur) AND the pre-2023 labels (voorheen art. 25/55/86) in `legacyCitation`, plus the Woo art. 5.1 lid 1 (absolute) and lid 2 (relatieve) uitzonderingsgronden. Whether bekrachtiging is required MUST be a property of the configured ground, never hardcoded (the 2023 regime changed the bekrachtigingsvereiste; municipalities and other governance domains differ).

#### Scenario: Seeded grounds carry both article labelings

@e2e exclude seed data with no screen of its own; proven by tests/Unit/Settings/ConfidentialityRegisterTest.php (testTheExampleSetsSeedEveryState: every Gemeentewet ground carries citation art. 87-89 with its legacy label, Woo art. 5.1 grounds exist in both categories) (phpunit)

- GIVEN a clean install with seeds imported
- WHEN the ground list is opened in the impose dialog
- THEN a Gemeentewet ground MUST show citation "Gemeentewet art. 87-89" together with its legacy label "voorheen art. 25/55/86"
- AND Woo art. 5.1 grounds MUST be present in both the absolute and relative categories

#### Scenario: Deactivated ground stays resolvable on old records

- GIVEN a geheimhouding referencing ground X
- WHEN an administrator deactivates ground X
- THEN the existing geheimhouding MUST still render ground X's name and citation
- AND ground X MUST NOT appear in the ground picker for new geheimhoudingen

### Requirement: REQ-EMB-003 Bekrachtiging workflow with fail-visible overdue flag

Where the referenced ground has `requiresBekrachtiging: true`, the system MUST place the geheimhouding on the agenda of the next scheduled meeting of the confirming body: an `AgendaItem` referencing the geheimhouding MUST be created on that meeting (with `confidentiality` respecting the underlying stukken), and the `bekrachtigingDeadline` MUST be recorded on the geheimhouding (defaulting to that meeting's date, manually overridable). Recording the bekrachtiging MUST link the `bekrachtigingsbesluit` (a `Decision` UUID of the confirming body) and transition the lifecycle to `bekrachtigd`. When the deadline passes without a recorded bekrachtigingsbesluit, the system MUST flag the geheimhouding as overdue — fail-visible in the register overview and via notification — and MUST NOT auto-lift, auto-expire, or otherwise change the legal state on the deadline alone (legally cautious: the system reports, the organ decides). The one exception is the lapse after a closed meeting that carried the ratification item and recorded no ratification, specified in `confidentiality-term-and-lapse` REQ-EMB-021 (decision 100, board DcConfidentiality).

#### Scenario: Geheimhouding lands on the confirming body's next agenda

@e2e exclude server-side placement with no screen of its own; proven by tests/Unit/Service/ConfidentialityRatifierTest.php (testTheRestrictionLandsOnTheRatifyingBodysNextAgenda) asserting the item on the next meeting and the deadline at its date (phpunit)

- GIVEN a geheimhouding whose ground requires bekrachtiging by the raad
- WHEN it is recorded in state `opgelegd`
- THEN an agenda item referencing the geheimhouding MUST exist on the raad's next scheduled meeting
- AND the geheimhouding's `bekrachtigingDeadline` MUST equal that meeting's date

#### Scenario: Bekrachtigingsbesluit recorded

@e2e exclude lifecycle write, not a page; proven by tests/Unit/Service/ConfidentialityRatifierTest.php (testTheRatificationIsRecorded) asserting the ratified state, decision UUID and timestamp (phpunit)

- GIVEN the confirming body decides to bekrachtig the geheimhouding
- WHEN the griffier links the bekrachtigingsbesluit `Decision`
- THEN the geheimhouding MUST transition to `bekrachtigd` and store the decision UUID and timestamp

#### Scenario: Overdue bekrachtiging is flagged, never auto-lifted

- GIVEN a geheimhouding whose `bekrachtigingDeadline` passed without a linked besluit
- WHEN the register overview is viewed
- THEN the geheimhouding MUST appear as overdue in the awaiting-bekrachtiging KPI
- AND its lifecycle MUST still be `opgelegd` and the target MUST remain confidential

### Requirement: REQ-EMB-004 Opheffing workflow routing into the normal publication machinery

Lifting a geheimhouding MUST require an opheffingsbesluit by the imposing or confirming body: the system MUST record the `opheffingsbesluit` (a `Decision` UUID), the lifting date, and optional conditions (free text, e.g. "openbaar na afronding onderhandelingen"), and transition the lifecycle to `opgeheven`. On opheffing the target object MUST flow into the NORMAL publication machinery (public-publication spec): the target becomes ELIGIBLE for publication again but MUST NOT be published automatically — a griffie member confirms publication through the existing publish flow. The system MUST restore no classifier silently: the target's classifier (`confidentiality` / `isPublished`) is updated as part of the recorded opheffing action, with the actor in the audit trail.

#### Scenario: Opheffing recorded with conditions

@e2e exclude lifecycle write, not a page; proven by tests/Unit/Service/ConfidentialityLifterTest.php (testLiftingRecordsTheDecisionAndReopensToInternal) asserting dissolved with decision, date and condition, and isPublished back to internal (phpunit)

- GIVEN a geheimhouding in state `bekrachtigd` on a decision
- WHEN the raad's opheffingsbesluit is linked with condition "na ondertekening contract"
- THEN the geheimhouding MUST transition to `opgeheven` storing besluit UUID, date, and the condition
- AND the decision's `isPublished` MUST return to `internal` (not `public`)

#### Scenario: Opheffing never auto-publishes

@e2e exclude lifecycle write and publication filter, not a page; proven by tests/Unit/Service/ConfidentialityLifterTest.php (testLiftingRecordsTheDecisionAndReopensToInternal: a lift reopens to internal, never public) and tests/Unit/Service/PublicationConfidentialityTest.php (testADissolvedRestrictionNoLongerKeepsTheItemOut: the publish flow accepts the item again)

- GIVEN a geheimhouding that was just opgeheven on a document
- WHEN no griffie member has run the publish flow
- THEN the document MUST NOT appear on any public surface
- AND the publish flow MUST now accept the document (eligibility restored)

### Requirement: REQ-EMB-005 Member-facing embargo with scheduled timed release

The `DigitalDocument` schema MUST gain additive optional properties: `embargoUntil` (datetime), `embargoActive` (boolean, system-managed), and `embargoAudience` (the group/role entitled to immediate access). While `embargoActive` is true, only the entitled audience (and staff) MUST be able to read the document; the wider membership gains access at the `embargoUntil` moment. Because group-scoped OpenRegister RBAC rules cannot time-switch per object for member groups, the member-side unlock MUST be implemented as a scheduled background job (OCP `TimedJob`) that flips `embargoActive` to false via the OR object API for every document whose `embargoUntil` has passed; the job interval (15 minutes) IS the documented release granularity — the system MUST NOT claim second-precision release. The PUBLIC side MUST reuse the existing future-`publicatiedatum` primitive on publication payloads unchanged (public-publication spec: `publicatiedatum <= $now` predicate on the public group); this requirement adds NO new public-access mechanism.

#### Scenario: Entitled member sees the document immediately

@e2e tests/e2e/embargo-member-access.spec.ts
- GIVEN a document with `embargoUntil` tomorrow and `embargoAudience` "fractievoorzitters"
- WHEN a fractievoorzitter opens the meeting's documents today
- THEN the document MUST be readable
- AND a regular member's request MUST be denied

#### Scenario: Wider member access unlocks at the embargo moment

@e2e tests/e2e/embargo-member-access.spec.ts

- GIVEN the same document after `embargoUntil` has passed
- WHEN the embargo-release job runs
- THEN `embargoActive` MUST become false via the OR object API
- AND a regular member MUST now be able to read the document within the documented 15-minute granularity

#### Scenario: Public release still goes through publicatiedatum

- GIVEN an embargoed document whose payload was published with a future `publicatiedatum`
- WHEN the `publicatiedatum` moment passes
- THEN anonymous public access follows the existing published-predicate behavior, independent of the member-side job

### Requirement: REQ-EMB-006 Geheimhoudingenregister overview and awaiting-bekrachtiging KPI

The system MUST provide a geheimhoudingenregister overview per governance body listing active geheimhoudingen with target, ground (citation incl. legacy label), imposedBy, imposedAt, lifecycle state, and bekrachtiging status. Counters MUST come from declarative `x-openregister-aggregations` (ADR-031): active geheimhoudingen per body, awaiting bekrachtiging (state `opgelegd` with `requiresBekrachtiging` ground), overdue bekrachtiging (deadline passed), and opgeheven-awaiting-publication. The overview and KPI widgets MUST ship as an ADR-037 manifest fragment (schema refs by slug, e.g. `geheimhouding`, never PascalCase).

#### Scenario: Griffie sees the register with KPIs

- GIVEN three active geheimhoudingen for the raad of which one is past its bekrachtiging deadline
- WHEN the griffier opens the geheimhoudingenregister
- THEN all three MUST be listed with ground and bekrachtiging status
- AND the awaiting-bekrachtiging KPI MUST show 1 overdue, sourced from a declarative aggregation

### Requirement: REQ-EMB-007 View audit trail for stukken under geheimhouding

Extending the commissievergaderingen besloten audit precedent (REQ-CVG-010: "wie heeft wanneer besloten-stukken ingezien"), the system MUST record who viewed a document under active geheimhouding and when: every read/download of such a document through the app MUST produce an audit entry (actor NC UID, timestamp, document UUID, geheimhouding UUID) in the OpenRegister audit trail. The audit MUST be queryable per geheimhouding from its detail view by griffie/staff. Views after opheffing MUST NOT be specially audited (normal OR behavior applies).

#### Scenario: Viewing a geheim document is audited

@e2e exclude a server-side audit write and a staff read with no screen of their own; proven by tests/Unit/Service/RestrictedPaperViewsTest.php (testAnOpeningUnderARestrictionIsRecorded: one entry with actor, restriction, document, agenda item and file id; testTheStaffListTheOpenings: the griffier's list returns the recorded openings newest first) (phpunit)

- GIVEN a document under active geheimhouding
- WHEN member "j.jansen" downloads it via the app
- THEN an audit entry with actor, timestamp, document UUID, and geheimhouding UUID MUST be recorded
- AND the geheimhouding detail view MUST list this view for the griffier

### Requirement: REQ-EMB-008 Declarative notifications for bekrachtiging and embargo events

Notifications MUST be declared exclusively via the canonical `x-openregister-notifications` dialect (ADR-031; gate-18 forbids imperative dispatch): (1) a scheduled trigger when a geheimhouding in state `opgelegd` with a bekrachtiging-requiring ground approaches or passes its `bekrachtigingDeadline`, notifying the griffie group; (2) a trigger when `embargoActive` flips to false, notifying the meeting's members that the document is released (fires only AFTER the flip actually happened); (3) a trigger when a geheimhouding transitions to `opgeheven`, reminding the griffie group that the object can now enter the publish flow. All subjects MUST be bilingual (nl/en). The app SHALL NOT dispatch these notifications imperatively and SHALL NOT introduce a bespoke reminder BackgroundJob (the EmbargoReleaseJob flips the field; the notification rides the field change declaratively).

#### Scenario: Bekrachtiging-due notification

- GIVEN a geheimhouding whose bekrachtigingDeadline is within the configured warning window
- WHEN the scheduled notification trigger evaluates
- THEN the griffie group MUST receive a notification with a Dutch and English subject naming the geheimhouding

#### Scenario: Embargo-released notification follows the actual flip

@e2e exclude a declarative notification rule with no screen; proven by tests/Unit/Settings/EmbargoReleaseNotificationRegisterTest.php (testTheReleaseNoticeFiresOnTheFlipAndOnlyThen: the digital-document schema fires embargoReleased only on an update where embargoActive equals false, to the readers of the paper and the members, with a Dutch and an English subject) (phpunit)

- GIVEN an embargoed document whose `embargoUntil` passed
- WHEN the release job flips `embargoActive` to false
- THEN the release notification MUST fire on that change
- AND no release notification MUST exist for documents whose flip has not yet run

### Requirement: REQ-EMB-009 Publication guard for objects under active geheimhouding

Objects under an active geheimhouding (lifecycle `opgelegd` or `bekrachtigd`) MUST be structurally refused by the publication payload builder before eligibility evaluation, consistent with the public-publication deny-list approach and with records-management REQ-RMA-009 (classified records refused). This requirement is ADDED in this capability: it does NOT modify the public-publication spec's eligibility-gates requirement. The refusal MUST name the geheimhouding (UUID + ground citation) in the staff-facing error so the griffie knows which record blocks publication and how to lift it.

#### Scenario: Publish attempt on a document under geheimhouding is refused

- GIVEN a document under a geheimhouding in state `bekrachtigd`
- WHEN a staff member attempts to publish it
- THEN payload construction MUST be refused before eligibility evaluation
- AND the error MUST reference the blocking geheimhouding and its ground citation

@e2e exclude covered by tests/Unit/Service/DocumentGeheimhoudingGuardTest.php::testARatifiedRestrictionRefusesTheDocumentNamingItAndItsGround (phpunit: the refusal names the geheimhouding id and its ground citation) and testTheRefusalComesBeforeEligibilityIsEvaluated

### Requirement: REQ-EMB-010 Confidentiality status timeline widget on GeheimhoudingDetail

The `GeheimhoudingDetail` page MUST render a `confidentiality-status-timeline` widget showing the record's lifecycle as an ordered sequence — imposed (`imposedAt`, `imposedBy`/`imposedByBody`) → bekrachtiging (`ratificationDeadline`, and once set, `ratificationDate`/`ratificationDecision`/`ratificationAgendaItem`) → dissolution (`liftingDate`/`dissolutionDecision`, when present) — with each populated stage showing its date and, where set, a resolved link to the relevant Decision/AgendaItem. Stages that have not yet occurred (e.g. dissolution on a still-`imposed` record) MUST render as pending, not omitted, so the reader sees the full expected sequence.

#### Scenario: Imposed-only record shows two pending stages
@e2e tests/e2e/spec-coverage/confidentiality-timeline-stages.spec.ts
- GIVEN a `geheimhouding` with `lifecycle: "imposed"`, `imposedAt` set, and no ratification or dissolution fields set
- WHEN the user opens `GeheimhoudingDetail`
- THEN the timeline shows the imposed stage populated and the bekrachtiging + dissolution stages as pending


#### Scenario: Ratified record links to its ratification decision
@e2e tests/e2e/spec-coverage/confidentiality-timeline-stages.spec.ts
- GIVEN a `geheimhouding` with `ratificationDate` and `ratificationDecision` set
- WHEN the user views the timeline
- THEN the bekrachtiging stage shows the ratification date and a link to the ratification Decision

#### Scenario: Overdue bekrachtiging is visually distinguished
@e2e exclude tests/e2e/spec-coverage/register-detail-widgets.spec.ts asserts the ground resolves to its citation text ("Geheimhouding raadsstukken") via `confidentiality-ground`, but the seeded fixture it uses is not confirmed to carry a `legacyCitation`, so the "both citations render together" half of this scenario is untested — genuine coverage gap tracked as e2e debt in ConductionNL/decidiq#1277.

- GIVEN a `geheimhouding` with `lifecycle: "imposed"` and `ratificationDeadline` in the past
- WHEN the user views the timeline
- THEN the bekrachtiging stage renders an overdue indicator distinct from a not-yet-due pending stage

### Requirement: REQ-EMB-011 Confidentiality ground resolves with legacy citation on GeheimhoudingDetail

`GeheimhoudingDetail` MUST resolve the record's `ground` reference to its `GeheimhoudingGrond` object and display its citation, and its `legacyCitation` when set (pre-2023 Gemeentewet article numbering), alongside the current citation rather than only the raw ground identifier.

@e2e exclude tests/e2e/spec-coverage/register-detail-widgets.spec.ts asserts the ground resolves to its citation text ("Geheimhouding raadsstukken") via `confidentiality-ground`, but the seeded fixture it uses is not confirmed to carry a `legacyCitation`, so the "both citations render together" half of this scenario is untested — genuine coverage gap tracked as e2e debt in ConductionNL/decidiq#1277.

#### Scenario: Ground with a legacy citation shows both citations
- GIVEN a `geheimhouding` whose resolved `ground` has both `citation` and `legacyCitation` set
- WHEN the user opens `GeheimhoudingDetail`
- THEN both the current and legacy citation render

### Requirement: REQ-EMB-012 Target reference resolves to its actual object type

`GeheimhoudingDetail` MUST resolve whichever of `targetDocument`, `targetAgendaItem`, or `targetDecision` is set on the record to a link to that object's own detail page, labelled with its object type, rather than showing a bare UUID.


#### Scenario: Document-targeted geheimhouding links to the document
- GIVEN a `geheimhouding` with `targetDocument` set and the other two target fields empty
- WHEN the user opens `GeheimhoudingDetail`
- THEN a labelled link to that document's detail page renders

### Requirement: REQ-EMB-013 Geheimhoudingen index bekrachtiging-deadline column references the correct schema field

The `Geheimhoudingen` index's bekrachtiging-deadline column MUST be keyed on the `Geheimhouding` schema's actual `ratificationDeadline` property (not a non-existent `bekrachtigingDeadline` key), so the column renders real data through the schema's declared `format: "date"` instead of rendering blank.

@e2e exclude a manifest-column-key correctness fix — checkable directly by inspecting the `Geheimhoudingen` index column definition against the `Geheimhouding` schema's property names; no e2e test opens the index and asserts the deadline column is non-blank for a seeded row — genuine coverage gap tracked as e2e debt in ConductionNL/decidiq#1277.

#### Scenario: Index shows the real ratification deadline
- GIVEN a `geheimhouding` with `ratificationDeadline` set
- WHEN the user views the `Geheimhoudingen` index
- THEN the bekrachtiging-deadline column shows that date, formatted

### Requirement: REQ-EMB-020 A restriction records its imposing decision and planned end date

A confidentiality restriction SHALL carry an optional `imposingDecision` (reference to the decision that imposed it), an optional `liftBy` date (the latest planned lifting) beside the free-text `liftingConditions`, and `sentToBodyAt` with `sentWithAgendaItem` (when and with which agenda item the restricted papers went to the ratifying body). The detail page SHALL show the imposing decision as a link, and Voorwaarden opheffing as the conditions followed by "uiterlijk <liftBy>". A `liftBy` before `imposedAt` SHALL be refused.

#### Scenario: Imposed by a college decision with an end date
@e2e tests/e2e/confidentiality-term-detail.spec.ts
- GIVEN the college imposes a restriction on "Onderbouwing tarieven grondexploitatie.pdf" by Collegebesluit 2026-0912 with conditions "Na gunning van de grondexploitatie" and liftBy 1 July 2027
- WHEN the restriction page opens
- THEN Opgelegd links to Collegebesluit 2026-0912
- AND Voorwaarden opheffing reads "Na gunning van de grondexploitatie, uiterlijk 1 juli 2027"

#### Scenario: An end date before the start

@e2e tests/e2e/confidentiality-term-detail.spec.ts
- GIVEN a restriction imposed on 10 September 2026
- WHEN a clerk saves liftBy 1 September 2026
- THEN the save is refused with a message naming both dates

#### Scenario: Sent to the council
@e2e tests/e2e/confidentiality-term-detail.spec.ts
- GIVEN the restricted paper is attached to the council's agenda item "Raadsvoorstel tarieven grondexploitatie" on 24 September
- WHEN the restriction page opens
- THEN its timeline shows "24 september 2026, Met het raadsvoorstel naar de raad"

### Requirement: REQ-EMB-021 A restriction the ratifying body did not ratify lapses

The restriction lifecycle SHALL have a terminal state `lapsed`, reachable from `imposed` only. When a meeting closes that carries a restriction's `ratificationAgendaItem`, and the restriction is still `imposed` on a ground with `requiresRatification`, and the item records neither a ratification decision nor that it was postponed, the system SHALL move the restriction to `lapsed`, write an audit entry naming the meeting and the item, and notify the secretariat. A clerk SHALL also be able to record "niet bekrachtigd" on the item, with the same effect. A lapsed restriction SHALL no longer keep its target from publication, and its target SHALL go through the normal publication check rather than becoming public.

#### Scenario: The council does not ratify

@e2e exclude a meeting-close listener; proven by tests/Unit/Listener/ConfidentialityLapseListenerTest.php (testTheCouncilDoesNotRatify: lapsed with lapsedAtMeeting) and tests/Unit/Settings/ConfidentialityTermRegisterTest.php (testTheSecretariatIsNotifiedOnLapse) (phpunit)
- GIVEN a restriction imposed by the college on a ground that needs ratification, with its ratification item on the council meeting of 15 October
- WHEN that meeting closes and the item records no ratification
- THEN the restriction is lapsed, the timeline step reads Vervallen with the meeting, and the griffie gets a notification

#### Scenario: The item was postponed

@e2e exclude a meeting-close listener; proven by tests/Unit/Listener/ConfidentialityLapseListenerTest.php (testThePostponedItemKeepsTheRestriction: nothing saved, the restriction stays imposed with its deadline) (phpunit)
- GIVEN the same restriction
- WHEN the meeting closes with the item marked postponed
- THEN the restriction stays imposed and its ratification deadline shows overdue

#### Scenario: The council ratifies

@e2e exclude meeting-close listener with no screen of its own; proven by tests/Unit/Listener/ConfidentialityLapseListenerTest.php (testARatifiedRestrictionNeverLapses) (phpunit)
- GIVEN the same restriction
- WHEN the item records the ratification decision before the meeting closes
- THEN the restriction is ratified and never lapses

#### Scenario: A ground without ratification

@e2e exclude meeting-close listener with no screen of its own; proven by tests/Unit/Listener/ConfidentialityLapseListenerTest.php (testAGroundWithoutRatificationDoesNotChange) (phpunit)
- GIVEN a restriction on a ground with `requiresRatification` false
- WHEN any meeting closes
- THEN the restriction does not change

### Requirement: REQ-EMB-022 The planned end date puts the lifting on the agenda

When a restriction in `imposed` or `ratified` has a `liftBy` within the lead time (an admin setting, default 30 days) and no lifting agenda item yet, the system SHALL place an agenda item proposing to lift it on the next scheduled meeting of the body that ratified it, or of the imposing body when it needs no ratification, and SHALL show the restriction as "opheffing voorbereiden" in the register. After `liftBy` passes without a lifting decision the register SHALL show it overdue. The system SHALL NOT change the restriction's state on the date alone.

#### Scenario: Thirty days before the end date

@e2e exclude daily background job, not a page; proven by tests/Unit/BackgroundJob/ConfidentialityLiftBySweepTest.php (testThirtyDaysBeforeTheEndDate) asserting the titled item on the June meeting and the restriction still ratified (phpunit)
- GIVEN a ratified restriction with liftBy 1 July 2027 and a council meeting on 24 June 2027
- WHEN the daily job runs on 1 June 2027
- THEN an agenda item "Opheffen geheimhouding Tarieven grondexploitatie" exists on the 24 June meeting
- AND the restriction stays ratified

#### Scenario: The date passes

@e2e exclude a daily background job, not a page; proven by tests/Unit/BackgroundJob/ConfidentialityLiftBySweepTest.php (testTheDatePasses: liftStatus overdue, lifecycle still ratified, no agenda item) (phpunit)
- GIVEN the same restriction with no lifting decision on 2 July 2027
- WHEN the register loads
- THEN the restriction shows overdue for lifting and is still ratified

### Requirement: REQ-EMB-023 The detail page shows the four steps of the board

The restriction detail page SHALL show the stepper Opgelegd, Bekrachtigd, Opgeheven (Vervallen in place of Bekrachtigd once lapsed), the header line "Bekrachtiging door <body> uiterlijk <ratificationDeadline>" while ratification is open, and a status timeline of four steps: Opgelegd (date, imposing body, imposing decision, ground), Met het voorstel naar <body> (date and agenda item, when sent), Bekrachtiging (planned date and agenda item, with the line that the restriction lapses when not ratified, or the outcome), and Opheffen (conditions and liftBy, with the line that lifting needs a decision of the body). Steps that have not happened SHALL show as planned, not be left out.

#### Scenario: An imposed restriction before the council meets
@e2e tests/e2e/confidentiality-detail-steps.spec.ts
- GIVEN the example restriction imposed on 10 September and sent on 24 September, ratification planned 15 October
- WHEN its page opens
- THEN the header reads "Bekrachtiging door de raad uiterlijk 15 oktober 2026"
- AND the timeline shows four steps, the third marked gepland and the fourth reading "Na gunning, uiterlijk 1 juli 2027"

## Non-Functional Requirements

- **Performance:** register KPIs MUST come from declarative aggregations (no N+1 per-geheimhouding queries); the embargo-release job MUST query only documents with `embargoActive: true` and `embargoUntil` in the past.
- **Accessibility:** all new pages/widgets/dialogs MUST meet WCAG 2.1 AA using standard NC components and nldesign CSS variables.
- **Internationalization:** Dutch and English MUST be supported (ADR-005); statutory terms (geheimhouding, bekrachtiging, opheffing, embargo) keep their Dutch names in both locales with an English gloss.
- **Auditability:** every lifecycle transition on Geheimhouding objects MUST appear in the OR audit trail with actor and timestamp; classifier changes on targets are part of the recorded impose/opheffing actions.

## Acceptance Criteria

- [ ] `Geheimhouding` and `GeheimhoudingGrond` schemas import cleanly from fragment 65 with declarative lifecycle/aggregations/notifications/relations
- [ ] Imposing drives the existing classifiers (`AgendaItem.confidentiality`, `Decision.isPublished`) — no parallel vocabulary
- [ ] Seed grounds ship Gemeentewet art. 87-89 with legacy labels plus Woo art. 5.1 grounds; grounds are admin-editable
- [ ] Bekrachtiging places the geheimhouding on the confirming body's next agenda and links the besluit; overdue is flagged, never auto-lifted
- [ ] Opheffing requires a besluit, records date + conditions, and restores publish eligibility without auto-publishing
- [ ] Embargoed documents are visible to the entitled audience immediately and to the wider membership after the scheduled flip (15-minute granularity, honestly documented)
- [ ] Register overview + awaiting-bekrachtiging KPI come from declarative aggregations
- [ ] Views of stukken under geheimhouding are audited and queryable per geheimhouding
- [ ] Publication payload builder structurally refuses targets under active geheimhouding

## Notes

- The 2023 Wet bevorderen integriteit en functioneren decentraal bestuur changed which impositions require bekrachtiging — hence `requiresBekrachtiging` lives on the configurable ground, never in code.
- Out of scope: DigiD-gated public access, WOB/Woo litigation flows, redaction tooling (exists), retro-classification of archived records (records-management-archiving owns archival access via `beperkingGebruik`).
- Related ADRs: ADR-005 (i18n), ADR-016 (seed data), ADR-022 (consume OR abstractions), ADR-031 (declarative-first), ADR-037 (register/manifest fragments).
- Related specs/changes: meeting-pack-board-book REQ-005 (confidentiality enum), p3-citizen-participation (isPublished enum + free-text legalBasis compatibility), public-publication (deny-list, `publicatiedatum` primitive, withdraw/rectify), commissievergaderingen REQ-CVG-010 (besloten access + viewer audit), records-management-archiving REQ-RMA-009 (classification vocabulary).
