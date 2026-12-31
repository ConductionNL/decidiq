---
status: done
---

# decision-route Specification

## Purpose
Models a decision as an ordered route of stages, each owned by a different decision-maker, so a single decision can travel from preparation through advice to a final or ratifying vote. Each DecisionStage carries its own type, status, outcome, and resolution method, can be assigned to either a person or a governance body, and supports both municipal (college → raadscommissie → gemeenteraad) and corporate (MT → RvB → RvC) patterns. Route progress and the current stage are derived declaratively and shown on a read-only timeline tab on the decision detail.

## Requirements

### Requirement: DecisionStage entity

The system SHALL provide a `DecisionStage` schema in the decidesk register, stored as a flat OpenRegister object related to its parent `Decision`. Each DecisionStage SHALL carry: `sequence` (1-based integer order), `stageType` (one of `preparatory`, `advisory`, `decisive`, `ratifying`), `status` (one of `pending`, `active`, `decided`, `skipped`), `outcome` (one of `for`, `against`, `adopted`, `rejected`, `advised`, `deferred`, nullable until decided), `decidedAt` (date-time, nullable), `method` (one of `manual`, `vote`, `sign`, `chair-register`, default `manual`, a placeholder resolved by the `decision-methods` capability), a human `label`, and an optional `note`. A `Decision` SHALL relate to its stages via a `route` relation (one Decision → many DecisionStage). A Decision with no stages (empty route) SHALL remain valid, preserving the single-body behaviour of decisions created before this capability.

#### Scenario: A decision carries an ordered route of stages

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/DecisionRouteStageRegisterTest.php (testAStageIsOrderedAndOwnedByOneDecision: each stage has a 1-based sequence, its own type, status and outcome, and its decision) (phpunit)

- **GIVEN** a Decision "Vaststelling Programmabegroting 2027"
- **WHEN** three DecisionStage objects with `sequence` 1, 2, 3 are related to it
- **THEN** the decision's `route` resolves to the three stages in `sequence` order, each with its own `stageType`, `status`, and `outcome`

#### Scenario: A decision with no stages remains valid

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/DecisionRouteStageRegisterTest.php (testADecisionDoesNotRequireStages: the decision requires no route) (phpunit)

- **GIVEN** a Decision created with no DecisionStage objects
- **WHEN** the decision is loaded
- **THEN** its `route` is empty and the decision behaves as a single-body decision with no validation error

### Requirement: Polymorphic decision-maker assignment

Each `DecisionStage` SHALL be assigned to exactly one decision-maker that is either a `Person` (individual) or a `GovernanceBody` (group). The assignment SHALL be modelled with two optional references — `assignedPerson` (the Nextcloud user id of the person, the id the approval runtime writes and compares) and `assignedBody` (→ GovernanceBody) — and a `decisionMakerType` discriminator (`person` or `body`). Exactly one of the two relations SHALL be populated, and it SHALL be the one named by `decisionMakerType`. The assignment SHALL support relational queries in both directions — all stages assigned to a given body, and all stages assigned to a given person.

#### Scenario: Stage assigned to a governance body (group decision-maker)

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/DecisionRouteStageRegisterTest.php (testAStageCanBeAssignedToAGovernanceBody: body discriminator, assignedBody references governance-body, assignedPerson empty) (phpunit)

- **GIVEN** a DecisionStage with `stageType=decisive`
- **WHEN** it is assigned to the GovernanceBody "Gemeenteraad Amsterdam" with `decisionMakerType=body`
- **THEN** `assignedBody` resolves to that body, `assignedPerson` is empty, and the stage appears when querying all stages assigned to that body

#### Scenario: Stage assigned to an individual person

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/DecisionRouteStageRegisterTest.php (testAStageCanBeAssignedToAPersonByUserId: assignedPerson is a plain user id) (phpunit)

- **GIVEN** a DecisionStage with `stageType=ratifying`
- **WHEN** it is assigned to a Person (e.g. a chair who registers the outcome) with `decisionMakerType=person`
- **THEN** `assignedPerson` holds that person's user id, `assignedBody` is empty, and the stage appears when querying all stages assigned to that person

#### Scenario: A route step that names a person by user id instantiates

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/DecisionRouteStageRegisterTest.php (testAUserIdIsAcceptedAsAssignedPerson: a user id such as annemiek.vos fits assignedPerson) (phpunit)

- **GIVEN** an ApprovalRoute whose step has `actorType: person` and `actor: annemiek.vos`
- **WHEN** the route is instantiated for a subject
- **THEN** the stage is stored with `assignedPerson: annemiek.vos` and OpenRegister does not refuse it as a malformed uuid

#### Scenario: Discriminator and populated relation must agree

@e2e exclude schema-validation contract — covered by register validation / Newman, not a UI flow

- **GIVEN** a DecisionStage with `decisionMakerType=body` but only `assignedPerson` populated
- **WHEN** the stage is validated
- **THEN** the inconsistency is rejected because the populated relation does not match the discriminator and exactly one assignee is required

### Requirement: The ambtelijk → politiek bridge

A single `Decision`'s route SHALL be able to span both organisational (ambtelijk) decision-makers and political/governance (politiek) decision-makers, so that one decision can be prepared and advised by organisational bodies and then decided or ratified by a political body. The capability SHALL support, without any structural change, the municipal pattern college → raadscommissie → gemeenteraad and the corporate pattern MT → RvB → RvC.

#### Scenario: Municipal decision routed across ambtelijk and politiek bodies

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/DecisionRouteStageRegisterTest.php (testARouteCanSpanSeveralBodiesWithDifferentStageTypes: preparatory, advisory, decisive and ratifying stages each fit with a different body) (phpunit)

- **GIVEN** a municipal Decision with a route of three stages
- **WHEN** stage 1 (`preparatory`) is assigned to an organisational body (college/directieteam), stage 2 (`advisory`) to a raadscommissie, and stage 3 (`decisive`) to the gemeenteraad
- **THEN** the single decision records the full ambtelijk → politiek journey, each stage owned by a different body with its own status and outcome

#### Scenario: Corporate decision routed MT → RvB → RvC

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/DecisionRouteStageRegisterTest.php (testARouteCanSpanSeveralBodiesWithDifferentStageTypes: preparatory, advisory, decisive and ratifying stages each fit with a different body) (phpunit)

- **GIVEN** a corporate Decision with `decisionType=management-point` and a route of three stages
- **WHEN** stage 1 (`preparatory`) is assigned to the MT, stage 2 (`decisive`) to the executive board (RvB), and stage 3 (`ratifying`) to the supervisory board (RvC)
- **THEN** the single decision records the operational → executive → supervisory journey across the three bodies

### Requirement: DecisionStage lifecycle

Each `DecisionStage` SHALL have a declarative lifecycle on its `status` field (`x-openregister-lifecycle`, ADR-031): initial `pending`; allowed transitions `pending → active`, `active → decided`, `pending → skipped`, `active → skipped`; `decided` and `skipped` are terminal. When a stage reaches `decided`, its `outcome` SHALL be set and `decidedAt` SHALL be recorded. No imperative Service SHALL drive this lifecycle in this capability.

#### Scenario: Stage progresses pending → active → decided

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/DecisionRouteStageRegisterTest.php (testAStageStartsPendingAndCanEndDecidedAdopted: status default and enum, adopted outcome, decidedAt) (phpunit)

- **GIVEN** a DecisionStage in `status=pending`
- **WHEN** it becomes `active` and is later resolved with `outcome=adopted`
- **THEN** its `status` is `decided`, `outcome` is `adopted`, and `decidedAt` is set

#### Scenario: Upstream outcome skips a downstream stage

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/DecisionRouteStageRegisterTest.php (testASkippedStageHasNoOutcome: skipped is a status and outcome is nullable) (phpunit)

- **GIVEN** a DecisionStage in `status=pending` that is bypassed because an upstream stage's outcome ended the route
- **WHEN** it is marked `skipped`
- **THEN** its `status` is `skipped` (terminal) with no `outcome` and it is excluded from the active route

### Requirement: Declarative route progress and currentStage

The system SHALL derive route progress declaratively (ADR-031), with no imperative computation. On `Decision`: `currentStage` (calculation) SHALL be the first stage whose `status` is neither `decided` nor `skipped`, ordered by `sequence`, and SHALL be null when every stage is decided or skipped; `stageCount`, `decidedStageCount`, and `skippedStageCount` (aggregations) SHALL count the related DecisionStage objects scoped to the decision; `routeComplete` (calculation) SHALL be true when `decidedStageCount + skippedStageCount >= stageCount` and `stageCount > 0`. Consumers (the route UI, decision-methods, notifications) SHALL read these materialised values and SHALL NOT recompute them.

#### Scenario: currentStage points at the first unresolved stage
@e2e exclude a derivation, not a page state; proven by tests/vitest/decisionRouteCurrentStage.spec.js (currentStage points at the first unresolved stage: stages 1 and 2 decided, 3 active, current is stage 3) (vitest)

- **GIVEN** a route where stage 1 is `decided`, stage 2 is `decided`, and stage 3 is `active`
- **WHEN** the decision's `currentStage` is read
- **THEN** it resolves to stage 3

#### Scenario: routeComplete when all stages are resolved
@e2e exclude a property of the merged register and the route read, not of a page; proven by tests/Unit/Service/DecisionRouteScenariosTest.php (testRouteCompleteWhenAllStagesAreResolved: the shipped expression is true for 3 decided or skipped stages, false with one open or no route) (phpunit) and tests/vitest/decisionRouteCurrentStage.spec.js (all stages resolved: current is null) (vitest)

- **GIVEN** a route of three stages all in `status=decided` or `skipped`
- **WHEN** the decision's `routeComplete` is read
- **THEN** it is true and `currentStage` is null

#### Scenario: Progress counts reflect the route

@e2e exclude declarative-aggregation contract — covered by register/Newman, not a UI flow

- **GIVEN** a route of three stages with two `decided` and one `active`
- **WHEN** the decision's progress counters are read
- **THEN** `stageCount` is 3, `decidedStageCount` is 2, `skippedStageCount` is 0

### Requirement: DecisionStage mechanism relations and resolved method

The `DecisionStage.method` placeholder introduced by `decision-route-and-stages` SHALL be made real by the `decision-methods` capability. `DecisionStage` SHALL gain three optional typed relations — `votingRound` (→ VotingRound), `registeredBy` (→ Person), `signedDocument` (→ DigitalDocument) — and the `method` enum value `sign` SHALL be renamed to `signature`. A stage with `method=manual` or `method=advice` SHALL remain valid with no mechanism relation, preserving the C4 "stage with no mechanism is valid" property. The full method semantics (outcome derivation per method, the required-relation integrity rule, signature resolution) are owned by the `decision-methods` capability; this delta only records that the route's stages now carry the mechanism relations.

#### Scenario: A C4 route stage gains a resolution mechanism

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/DecisionRouteStageRegisterTest.php (testAVoteStageRelatesToItsVotingRound: votingRound references voting-round, vote is a method) (phpunit)

- **GIVEN** a route whose decisive stage had `method=vote` as a placeholder under C4
- **WHEN** the `decision-methods` capability is applied
- **THEN** that stage carries a `votingRound` relation to the round that resolves it, and its `outcome` derives from the round

#### Scenario: The sign method value is renamed to signature

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/DecisionRouteStageRegisterTest.php (testTheSignMethodIsRenamedToSignature: signature in the enum, sign gone) (phpunit)

- **GIVEN** a C4 DecisionStage seed that used `method=sign`
- **WHEN** the `decision-methods` capability is applied
- **THEN** that stage uses `method=signature` and the `sign` value no longer appears in the enum

### Requirement: Route timeline view on the decision detail

The decision detail SHALL provide a route tab that renders the Decision's `route` (its ordered `DecisionStage` objects, read via the `route` relation) as a timeline. For each stage the view SHALL show, ordered by `sequence`: the sequence number, `label`, the decision-maker name (resolved from `assignedBody` or `assignedPerson` per `decisionMakerType`), `stageType`, `method`, `status`, `outcome`, and `decidedAt`. The stage whose id equals the Decision's `currentStage` SHALL be visually highlighted, and route progress SHALL be shown as `decidedStageCount` of `stageCount` (from the C4 declarative fields). When the Decision has no configured route (`stageCount` = 0) the view SHALL render an empty state and SHALL NOT error. The view SHALL be read-only — resolving a stage is owned by `decision-methods`, not this view. The view SHALL surface what is still to be done by indicating the current stage and the count of open action items.

#### Scenario: Routed decision shows its timeline with the current stage highlighted
@e2e exclude the state the tab renders from is proven at component level; proven by tests/vitest/decisionRouteTabScenarios.spec.js (scenario: a routed decision lists its stages in sequence, marks the current one and counts the decided) (vitest)

- **GIVEN** a decision with a three-stage route (College decided, Auditcommissie decided, Gemeenteraad active) where `currentStage` is the Gemeenteraad stage
- **WHEN** the user opens the route tab
- **THEN** the three stages are listed in sequence with their decision-maker, status, and outcome, the Gemeenteraad stage is highlighted as current, and route progress reads "2 of 3 stages decided"

#### Scenario: Stageless decision shows an empty state
@e2e exclude the state the tab renders from is proven at component level; proven by tests/vitest/decisionRouteTabScenarios.spec.js (scenario: a stageless decision has no stages, so the empty state shows and no error occurs) (vitest)

- **GIVEN** a decision with no configured route (`stageCount` = 0)
- **WHEN** the user opens the route tab
- **THEN** an empty state ("No staged route configured") is shown and no error occurs

#### Scenario: Effective-status banner above the timeline
@e2e exclude the state the banner renders from is proven at component level, the page is covered by tests/e2e/decision-superseded-banner.spec.ts; proven by tests/vitest/decisionRouteBannerScenario.spec.js (scenario: a superseded decision names the decision that replaced it and keeps its lifecycle badge) (vitest)

- **GIVEN** a decision whose `effectiveStatus` is `superseded`
- **WHEN** the user opens the route tab
- **THEN** a banner naming the superseding decision is shown above the timeline with navigation to it, while the lifecycle badge remains visible

### Requirement: REQ-RAS-001 A substitute approves while someone is away

During a user's absence period (the delegate, Absent from and Absent until of their Decidiq settings), an approval step that becomes live for that user SHALL name their delegate as the step's substitute, who SHALL be able to sign it on their behalf; the absent user SHALL still be able to sign it, and whoever signs first closes the step.

#### Scenario: Pieter approves for Anna
@e2e exclude a route and notification contract, not a page; proven by tests/Unit/Service/DecisionRouteScenariosTest.php (testPieterApprovesForAnna: on 5 August the step names Pieter as substitute and its task is offered to Anna and Pieter, on 20 August to Anna alone; Anna's notices go to both while she is away) (phpunit)
- GIVEN Anna set herself away from 1 to 14 August with Pieter as substitute
- WHEN a proposal reaches Anna's step on 5 August
- THEN the step names Pieter as substitute, Pieter can sign it on behalf of Anna, and both are notified

### Requirement: REQ-RAS-002 The server lets a step's substitute act

The approval stage guard SHALL accept an action from the person named as the stage's substitute, as it accepts one from the assigned person, and SHALL refuse anyone else.

#### Scenario: The substitute signs
@e2e exclude a task-performer contract, not a page; proven by tests/Unit/Service/DecisionRouteScenariosTest.php (testTheSubstituteSignsAndNobodyElse: the step's task pool is Anna and Pieter, Jan is not in it and no role pool is used) (phpunit)
- GIVEN a live step assigned to Anna with Pieter as substitute
- WHEN Pieter approves it
- THEN the approval is recorded and the step closes, and an approval by Jan, who is neither, is refused
