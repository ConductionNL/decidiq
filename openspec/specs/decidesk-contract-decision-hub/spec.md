---
status: done
---

# decidesk-contract-decision-hub Specification

## Purpose
Turns decidiq into a decision hub that any fleet app can call to raise a governance decision (such as a contract approval or report adoption) about an object it owns. It adds subject-reference and provenance fields to the Decision schema, an idempotent create-decision API endpoint, a queryable outcome envelope and callback subscriptions, and delegation of document signing to docudesk — while owning only the decision itself and leaving downstream side effects to the consuming app.

## Requirements

### Requirement: REQ-DCDH-001 — Subject reference and provenance on a Decision

The system SHALL extend the existing `Decision` schema with additive, nullable properties that link a
Decision back to the originating object in a consuming app, without breaking existing Decisions:
`sourceApp` (the app that raised it), `subjectRegister` + `subjectSchema` + `subjectId` (the
OpenRegister coordinates of the originating object), `subjectLabel` (human display label),
`outcomeCallbackUrl` (optional registry callback target), and `externalReference` (the consumer's own
reference for idempotency/linking). The `decisionType` vocabulary is configuration per REQ-DCDH-012:
the schema declares a free-text string and the stored `decision_types` vocabulary decides validity, so
a consumer's new type needs no schema change. No new Decision/approval/signing entity SHALL be
introduced (ADR-005/006); these are schema metadata only (ADR-031), fragment-located per ADR-037, with
no required field added so existing decisions stay valid.

#### Scenario: A finance app raises a contract decision with a subject reference

@e2e exclude API contract, not a UI flow: covered by PHPUnit on DecisionIntegrationService and Newman against the integration endpoint (pre-existing scenario, unchanged behaviour)
- GIVEN shillinq holds a `Contract` object that requires board approval
- WHEN shillinq raises a decidiq Decision with `decisionType=contract`, `sourceApp=shillinq`,
  `subjectRegister=shillinq`, `subjectSchema=Contract`, `subjectId=<uuid>`, and a `subjectLabel`
- THEN the Decision is stored with those provenance fields populated
- AND the decidiq Decision detail shows a read-only "raised by" provenance block resolving to that
  originating object

#### Scenario: Existing decisions remain valid after the additive delta

@e2e exclude schema-migration contract, not a UI flow: covered by PHPUnit on the register JSON (pre-existing scenario, unchanged behaviour)
- GIVEN Decisions created before this change with none of the new fields set
- WHEN the updated `Decision` schema version is imported
- THEN those Decisions validate unchanged (all new fields are nullable, no required field added)

#### Scenario: Report sign-off uses report-adoption

@e2e exclude API contract, not a UI flow: covered by PHPUnit (the seeded vocabulary carries report-adoption)
- GIVEN a consumer raises a Decision to adopt/sign off a report (e.g. an ACM report)
- WHEN it sets `decisionType=report-adoption`
- THEN the value is accepted by the configured vocabulary and the Decision behaves as any other typed Decision

### Requirement: REQ-DCDH-002 — Generic create-decision integration endpoint

The system SHALL expose `POST /index.php/apps/decidiq/api/v1/decisions` so any fleet app can raise a
Decision of any `decisionType`, supplying the REQ-DCDH-001 subject reference and provenance. The
endpoint SHALL follow the `p4-integration` conventions (auth posture declared via a Nextcloud
attribute, consistent error envelope). The endpoint SHALL be **idempotent** on the tuple
`(sourceApp, subjectRegister, subjectSchema, subjectId, externalReference)` — a repeated raise for the
same subject returns the existing Decision rather than creating a duplicate. The endpoint SHALL NOT be
a pass-through wrapper of OpenRegister's ObjectService (ADR-022); it composes the Decision (incl. an
optional route/method) and returns its id.

#### Scenario: Create a contract decision from procest
@e2e exclude an integration API with no screen; proven by tests/Unit/Service/DecisionIntegrationServiceTest.php (testAContractDecisionFromProcestCarriesItsProvenance: a decisionType=contract raise from procest is saved with all seven provenance fields and answers created with its decisionId) (phpunit)

- GIVEN procest manages a ZGW case for a contract award
- WHEN procest POSTs to `/api/v1/decisions` with `decisionType=contract` and the case as the subject
- THEN a Decision is created in the decidesk register with the provenance fields set
- AND the response returns the stable `decisionId`

#### Scenario: Idempotent re-raise returns the same decision

@e2e exclude an app-to-app API call with no screen; proven by tests/Unit/Service/DecisionIntegrationServiceTest.php (testCreateDecisionIdempotentHitReturnsExistingId) (phpunit)

- GIVEN a Decision already exists for `(shillinq, shillinq, Contract, <uuid>, REF-42)`
- WHEN shillinq POSTs the same subject tuple again
- THEN the existing `decisionId` is returned and no duplicate Decision is created

#### Scenario: Unauthenticated create is rejected

@e2e exclude an API refusal with no screen of its own; proven by tests/Unit/Controller/IntegrationControllerResponsesTest.php (testCreateWithoutSessionIs401: 401 with the error envelope, the request is never read) (phpunit)

- WHEN a request to `/api/v1/decisions` carries no valid Nextcloud session/registry credential
- THEN the response is HTTP 401 with the standard error envelope and no Decision is created

---

### Requirement: REQ-DCDH-003 — Queryable outcome envelope

The system SHALL expose `GET /index.php/apps/decidiq/api/v1/decisions/{id}/outcome` returning a
stable outcome envelope so a consumer can poll the result of a delegated decision. The envelope SHALL
contain `decisionId`, `decisionType`, a `status` derived from the existing `Decision.lifecycle` +
`Decision.outcome` (`approved` when lifecycle is `decided`/`enacted` with an adopting outcome,
`rejected` for a rejecting outcome, `withdrawn` for the withdrawn lifecycle, otherwise `pending`),
`decidedAt`, `signed` (true when a `method=signature` stage is resolved), `signingReference`,
`signedAt`, a `signers` array (resolved from `Minutes.signedBy` / docudesk signer records), and the
echoed subject reference + `externalReference`. `status` SHALL be DERIVED, introducing no new state
machine (ADR-031).

#### Scenario: Approved + signed contract reports a complete outcome

@e2e exclude an app-to-app API answer with no screen; proven by tests/Unit/Service/DecisionIntegrationServiceCoverageTest.php (testGetOutcomeEnvelopeCarriesResolvedSignatureStage: status approved, signed true, signingReference, signedAt, signers and decidedAt) (phpunit)

- GIVEN a `decisionType=contract` Decision whose route is decided with `outcome=adopted` and whose
  `method=signature` stage is resolved
- WHEN a consumer GETs `/api/v1/decisions/{id}/outcome`
- THEN the envelope reports `status=approved`, `signed=true`, a non-null `signingReference`, `signedAt`,
  and the `signers` array

#### Scenario: Rejected decision reports a rejected outcome

@e2e exclude an app-to-app event envelope with no screen; proven by tests/Unit/Listener/DecisionStateRequestedListenerTest.php (testARejectedDecisionReportsRejected) (phpunit)

- GIVEN a Decision whose route concluded with a rejecting outcome
- WHEN the outcome is queried
- THEN the envelope reports `status=rejected` and `signed=false`

#### Scenario: Pending decision reports a pending outcome

@e2e exclude an app-to-app event envelope with no screen; proven by tests/Unit/Listener/DecisionStateRequestedListenerTest.php (testAnOutstandingDecisionReportsPending) (phpunit)

- GIVEN a Decision still in an in-progress lifecycle
- WHEN the outcome is queried
- THEN the envelope reports `status=pending` with no `decidedAt`

---

### Requirement: REQ-DCDH-004 — Subscribe to outcome via registry callback

The system SHALL expose `POST /index.php/apps/decidiq/api/v1/decisions/{id}/subscriptions` so a
consumer can register an outcome callback (push delivery), complementing polling (REQ-DCDH-003). When
the Decision reaches a terminal outcome, the system SHALL dispatch the outcome envelope to the
registered callback via the ADR-019 integration registry. The callback target SHALL be validated
against the registry's known consumer entry — arbitrary URLs SHALL be rejected (anti-SSRF). The
callback dispatch SHALL be declared via `x-openregister-notifications` where possible (ADR-031),
avoiding imperative leaf-app dispatch.

#### Scenario: Outcome is pushed to a registered consumer on terminal status

- GIVEN shillinq has registered a callback for a `decisionType=contract` Decision
- WHEN that Decision becomes `decided` with `outcome=adopted`
- THEN decidiq dispatches the outcome envelope to shillinq's registry callback

@e2e exclude a declarative webhook rule with no screen; proven by tests/Unit/Settings/OutcomeCallbackRegisterTest.php (testDecidedAndEnactedEachPostToTheSubscribersCallback: the decided and the enacted rule each post to the decision's outcomeCallbackUrl) (phpunit)

#### Scenario: Callback to a non-registry URL is rejected

@e2e exclude an app-to-app API call with no screen; proven by tests/Unit/Controller/IntegrationControllerTest.php (testSubscribeRejectsUnregisteredCallbackWith403) and tests/Unit/Service/DecisionIntegrationServiceTest.php (testSubscribeRejectsHttpCallbackUrl, testSubscribeRejectsLoopbackCallbackUrl, testSubscribeRejectsPrivateIpCallbackUrl) (phpunit)

- WHEN a subscription request supplies a callback URL not matching any registry consumer entry
- THEN the subscription is rejected and no callback is ever dispatched to that URL

---

### Requirement: REQ-DCDH-005 — Signature method delegates document signature to filinq

For a Decision stage with `method=signature`, the system SHALL delegate the actual document
e-signature to **filinq**, the fleet's signing rail (hydra ADR-125), by dispatching filinq's
`DocumentSigningRequestedEvent` with the stage's subject (register, schema, id), the file id of the
`signedDocument` PDF, the signatories decidiq resolved in signing order, and the signature level. The
system SHALL store the returned signing request id on the signature stage. decidiq keeps deciding who
may sign and when (signatory resolution, approval route, `QesGuard`). When filinq's
`SigningConcludedEvent` reports that request `signed`, the `EIDASSignatureService` stage-resolution seam
(`resolveSignatureStage()`) SHALL resolve the stage (`outcome=adopted` + `decidedAt` + link the signed
document). A `declined`, `expired` or `cancelled` outcome SHALL leave the stage unresolved and record
the reason. The system SHALL NOT reach a signing service through an integriq or openconnector Source.
The signature method SHALL fail **closed** (the stage stays unresolved) when filinq is not installed or
does not handle the request; it SHALL NOT silently mark a document signed. decidiq SHALL NOT implement
its own document e-signature engine.

#### Scenario: A signature stage asks filinq to sign

@e2e exclude a cross-app event dispatch with no screen; proven by tests/Unit/Service/EIDASSignatureServiceTest.php (testSignatureStageAsksFilinqToSign) (phpunit)

- GIVEN a `method=signature` stage on a contract Decision with a `signedDocument` and signatories
- WHEN the signature method runs with filinq installed
- THEN decidiq dispatches `DocumentSigningRequestedEvent` naming the stage's subject, the PDF and the
  signatories in order, and stores the returned signing request id on the stage

#### Scenario: Completed filinq signing resolves the stage

@e2e exclude a cross-app event handler with no screen; proven by tests/Unit/Service/SigningConclusionTest.php (testASignedRequestLinksTheDocumentAndResolvesTheStage: the stage is resolved and the signed copy linked) and tests/Unit/Service/DecisionIntegrationServiceCoverageTest.php (testGetOutcomeEnvelopeCarriesResolvedSignatureStage: the envelope then reports signed with its reference) (phpunit)

- GIVEN filinq dispatches `SigningConcludedEvent` with status `signed` for that signing request id
- WHEN decidiq's listener handles it
- THEN the signature stage is set `outcome=adopted` with `decidedAt`, the signed document is linked,
  and the outcome envelope reports `signed=true` with the signing reference

#### Scenario: A declined signing leaves the stage open

@e2e exclude backend integration contract — covered by PHPUnit on the listener

- GIVEN filinq dispatches `SigningConcludedEvent` with status `declined` for that signing request id
- WHEN decidiq's listener handles it
- THEN the stage stays unresolved and records that the signing was declined

#### Scenario: No signing provider fails closed

@e2e exclude backend integration contract — no-provider failure path is covered by PHPUnit, not a UI flow

- GIVEN filinq is not installed, or does not handle the request
- WHEN a `method=signature` stage is run
- THEN the stage stays unresolved and the document is NOT marked signed

---

### Requirement: REQ-DCDH-006 — Position decidiq Decision vs OpenRegister ApprovalChain

The system SHALL document, and consumers SHALL choose between, two approval paths without
duplication: OpenRegister's generic `ApprovalChainPanel`/`ApprovalStepList` is the lightweight,
in-place, single-object sign-off (no governance route, no bodies/quorum, no eIDAS, no ORI/Popolo
publication); the decidiq Decision is the richer governance path (typed multi-stage route across
Persons/GovernanceBodies, quorum + chair rules, pluggable methods incl. eIDAS signature via docudesk,
audit hash-chain, ORI/Popolo/OpenCatalogi publication). A consumer SHALL use the decidiq hub when it
needs a governance decision, a document signature, or a cross-body route; otherwise it MAY stay on the
OR ApprovalChain. This change SHALL add no code to OpenRegister and SHALL NOT remove or wrap the OR
approval framework.

#### Scenario: A cross-body contract approval routes to the decidiq hub

- GIVEN a contract approval that must pass an ambtelijk preparing body then a politiek deciding body
  and be signed
- WHEN the consumer chooses an approval path
- THEN it raises a decidiq Decision (route + `method=signature`) rather than the OR ApprovalChain

#### Scenario: A trivial single-object sign-off stays on the OR ApprovalChain

- GIVEN a simple "needs one approval" on a single object with no governance/signing requirement
- WHEN the consumer chooses an approval path
- THEN it MAY use the OR ApprovalChain and need not raise a decidiq Decision

---

### Requirement: REQ-DCDH-007 — Own the decision only, not downstream side effects

The system SHALL emit the decision outcome (via REQ-DCDH-003 query and REQ-DCDH-004 callback) and
SHALL stop at that boundary. decidiq SHALL NOT post to a finance ledger, SHALL NOT advance a ZGW
case, and SHALL NOT mutate any consuming app's lifecycle. Consuming the outcome is the consumer app's
responsibility — shillinq posts the GL / advances its bookkeeping lifecycle, procest advances its ZGW
case — owned by `shillinq-delegate-signing` and `procest-delegate-contract-decision` respectively.

#### Scenario: decidiq does not post the consumer's side effects

- GIVEN a `decisionType=contract` Decision becomes `decided` with `outcome=adopted`
- WHEN the outcome is emitted to shillinq
- THEN decidiq performs no GL posting and no case transition itself; shillinq's delegate change
  consumes the outcome and posts the GL

#### Scenario: Side-effect ownership is documented for both consumers

- GIVEN the hub is consumed by both shillinq and procest
- WHEN a contract decision concludes
- THEN decidiq emits the same outcome envelope to each, and each consumer (shillinq GL post, procest
  ZGW advance) owns its own downstream action

---

### Requirement: REQ-DCDH-008 — The `decidesk-decisions` leaf is declared on BOTH layers

@e2e exclude The assertion is that two DECLARATIONS agree, and one of them is a PHP
`LeafDescriptor` that no browser ever sees — there is no rendered state in which a
Playwright test could observe the server half being absent, which is exactly why the
halves drifted. Covered by PHPUnit
(`tests/Unit/Listener/RegisterDecisionsLeafListenerTest.php`,
`tests/Unit/Listener/DecisionsLeafParityTest.php`) and by gate-24 `integration-parity`.

The "Besluitvorming" decision hub surface SHALL be registered on **both** halves of the
ADR-066 leaf contract under the shared id `decidesk-decisions`: the client half through
`registerIntegration()` on `window.OCA.OpenRegister.integrations`
(`src/integrations/registerDecisionsLeaf.js`), and the server half as a
`LeafDescriptor` contributed to OpenRegister's `RegisterLeafProvidersEvent`
(`lib/Listener/RegisterDecisionsLeafListener.php`). The server half exists so a manifest
app or admin UI can enumerate the leaf through the
`openregister.integrations.leaves` capability **without loading decidiq's JS bundle**
(ADR-066 Consequences → Cross-app / governance); a client-only registration renders but
is invisible to every server-side consumer.

The descriptor SHALL declare `kinds: ['render-surface']` only and SHALL contribute a
**null** `IntegrationProvider`: the leaf reads and appends decisions through
OpenRegister's own object API from the browser (ADR-022), so decidiq serves no
app-local store behind it. The leaf SHALL expose no verb — raising a decision from
another app remains the ADR-041 `DecisionRequestedEvent` path (REQ-DCDH-002), never the
leaf seam (ADR-066 decision 2).

Both halves SHALL declare the SAME `id`, `label` source string, `icon`, `group`,
`requiredApp`, `referenceType`, `renderMode` and `surfaces`, each written out
EXPLICITLY rather than left to a default — a half that declares a value by omission
gives the cross-layer parity check nothing to compare, which is how two halves drift
without either compiler noticing (ADR-066 decisions 4 and 7).

#### Scenario: The leaf is discoverable server-side without loading decidiq's bundle

- GIVEN OpenRegister collects its leaf catalogue by dispatching `RegisterLeafProvidersEvent`
- WHEN decidiq's `RegisterDecisionsLeafListener` handles it
- THEN exactly one leaf is contributed, with id `decidesk-decisions`, `requiredApp` `decidiq`,
  kind `render-surface`, `renderMode` `mount`, and a null provider
- AND the descriptor reaches the `openregister.integrations.leaves` capability, so a consumer
  can enumerate the leaf without evaluating any decidiq JavaScript

#### Scenario: A non-matching event contributes nothing

@e2e exclude a listener contract; proven by tests/Unit/Listener/RegisterDecisionsLeafListenerTest.php (testIgnoresNonMatchingEvent: another event contributes nothing and throws nothing) (phpunit)

- GIVEN some other event is dispatched to the same listener
- WHEN it is not a `RegisterLeafProvidersEvent`
- THEN no leaf is contributed and nothing is thrown

#### Scenario: The two halves declare the same leaf

- GIVEN the JS registration in `src/integrations/registerDecisionsLeaf.js`
- AND the server descriptor built by `RegisterDecisionsLeafListener`
- WHEN their `id`, `label`, `icon`, `group`, `requiredApp`, `referenceType`, `renderMode`
  and `surfaces` declarations are compared
- THEN every one of them is equal across the two layers
- AND every declared surface is a member of OpenRegister's `VALID_SURFACES` vocabulary

### Requirement: The decisions leaf draws each decision with its route

The `decidesk-decisions` leaf SHALL draw the host's decisions as a card with a title, a line under it and a "Prepare
decision" action. Each decision SHALL show its drafter's initials, its title, a line with its state, its outcome when
it has one and who drafted it when, a status pill and "Open in decidiq". Its `decision-stage` records SHALL show as a
step bar in route order: a decided or skipped stage done (with when and by whom), the active one current (with whom it
waits on), the rest to come (with their note).

#### Scenario: DqCaseDecisions row reads the route

- **GIVEN** a draft Woo decision whose route has Drafted done, Team lead initials active and two stages to come
- **WHEN** the case's Decisions tab opens
- **THEN** the row reads "Concept · ... · opgesteld door Pieter Jansen op 7 okt" and the step bar marks the first step
  done and the second current

### Requirement: The decisions leaf says whether the drafter may take the decision

`GET /api/decisions/{decisionId}/authority` SHALL read the decision under RBAC first and answer 404 when the caller may
not read it. It SHALL then ask `DelegatedAuthorityCheck` whether the decision's owner holds an authority for its
`decisionType`, and return `{ authorised, reason, actor, act, subject, restrictions }`, the covering allocation's
subject and restrictions only when it covers the owner. The leaf SHALL show a notice naming the drafter and the
mandate only when the answer is authorised.

#### Scenario: A mandated drafter

- **GIVEN** an effective allocation that gives pieter the act `woo-decision`, subject "Woo-besluiten"
- **WHEN** the leaf shows a Woo decision pieter drafted
- **THEN** it says "Pieter Jansen mag dit besluit nemen: mandaat Woo-besluiten."

### Requirement: The decisions leaf names the drafter by display name

The decisions leaf SHALL name a decision's drafter by its `proposer` when it has one, else by the display name of its
owner's account, read once per account from Nextcloud's user directory, else by the account id when the name cannot be
read. The row's initials SHALL follow that name.

#### Scenario: DqCaseDecisions names the drafter
@e2e exclude the leaf's row text, not a page of this app; proven by tests/vitest/decisionHubLeafScenarios.spec.js (DqCaseDecisions names the drafter: no proposer, owner pieter reads Pieter Jansen, initials PJ, "opgesteld door Pieter Jansen") (vitest)

- **GIVEN** a decision without a proposer, owned by `pieter`, whose display name is Pieter Jansen
- **WHEN** the card shows it
- **THEN** the row reads "opgesteld door Pieter Jansen" with the initials PJ

### Requirement: REQ-DCDH-010 The outcome reaches the subscriber's callback

When a decision with a stored `outcomeCallbackUrl` reaches `decided`, `enacted` or `withdrawn`, the outcome envelope SHALL be posted to that URL once per transition, through OpenRegister's notification webhook channel. The notification rule SHALL use only conditions the OpenRegister dispatcher supports on updated triggers. A decision without a callback URL SHALL send nothing outbound.

#### Scenario: A subscribed system receives the outcome

- GIVEN shillinq subscribed to a contract decision with its registry callback URL
- WHEN the decision moves to `decided`
- THEN one POST with the outcome envelope reaches shillinq's callback URL
- AND moving the same decision to `enacted` later sends a second POST

@e2e exclude a declarative webhook rule with no screen; proven by tests/Unit/Settings/OutcomeCallbackRegisterTest.php (testDecidedAndEnactedEachPostToTheSubscribersCallback: the decided and the enacted rule each post to the decision's outcomeCallbackUrl) (phpunit)

#### Scenario: A decision nobody subscribed to
@e2e exclude a declarative webhook rule with no screen; proven by tests/Unit/Settings/OutcomeCallbackRegisterTest.php (testADecisionNobodySubscribedToIsPostedNowhere: the outcome rules take their URL only from outcomeCallbackUrl and name no fixed URL, so a decision without one is posted nowhere) (phpunit)

- GIVEN a decision without `outcomeCallbackUrl`
- WHEN it moves to `decided`
- THEN no outbound call is made

### Requirement: REQ-DCDH-009 — The decisions leaf speaks the host's words

The `decidesk-decisions` widget MUST accept `emptyTitle`, `emptyText` and `createLabel` from its host, as text already in the reader's language. A prop that is missing or blank MUST fall back to the leaf's own translated words.

When the host gives `emptyTitle` and the host object has no decisions, the widget MUST draw an empty-state panel with the title, the host's text when given, the create-proposal button and "Open in decidiq" as a link. Without `emptyTitle` the widget MUST keep its one-line empty state.

#### Scenario: A ticket names its empty state

- **WHEN** pipelinq mounts the leaf on a ticket without decisions with `emptyTitle` "Geen besluit gekoppeld" and `createLabel` "Voorstel maken voor dit ticket"
- **THEN** the panel shows that title, a button "Voorstel maken voor dit ticket" and a link "Openen in decidiq"

#### Scenario: A host that names nothing keeps the leaf's words

- **WHEN** a host passes no wording
- **THEN** the button reads "Create proposal for this object" and the empty state is the single line

### Requirement: REQ-DCDH-012 — The decisionType vocabulary is configuration with one authority

The system SHALL hold the valid `decisionType` vocabulary as data in the `decision_types` app-config value, seeded on install with the shipped list (which SHALL include every type a fleet caller sends: `contract`, `contract-renewal`, `report-adoption`, `advice`, `bezwaar-decision`, `woo-decision`). The seed step SHALL be idempotent and SHALL never overwrite a stored vocabulary. `DecisionIntegrationService` SHALL validate `decisionType` referentially against the stored vocabulary and SHALL fail closed on an unknown type, with a message naming the admin path that adds one. No other home for the vocabulary SHALL exist: neither a PHP constant nor a schema `enum`, generated or hand-written. The `decisionType` schema declarations SHALL remain free-text strings.

#### Scenario: An administrator adds a decision type without a release

@e2e exclude admin config plus API contract, not a UI flow: covered by PHPUnit on DecisionTypeRegistry and DecisionIntegrationService (testCreateDecisionAcceptsAdminAddedDecisionType)
- GIVEN the stored `decision_types` vocabulary contains `subsidy-award`
- WHEN a fleet app raises a Decision with `decisionType=subsidy-award`
- THEN the Decision is created
- AND no code or schema change was involved

#### Scenario: An unknown decision type is refused with the fix named

@e2e exclude API refusal contract, not a UI flow: covered by PHPUnit (testCreateDecisionRejectsUnknownDecisionType)
- GIVEN `totally-made-up` is not in the stored vocabulary
- WHEN a caller raises a Decision with `decisionType=totally-made-up`
- THEN the create is refused
- AND the message names the unknown type and the `decision_types` app setting an administrator can extend

#### Scenario: The seed never overwrites an edited vocabulary

@e2e exclude repair-step contract, not a UI flow: covered by PHPUnit (SeedDecisionTypesTest)
- GIVEN an administrator removed `resolution` from the stored vocabulary
- WHEN the app upgrades and the seed step runs again
- THEN the stored vocabulary is unchanged
- AND a Decision with `decisionType=resolution` is refused

#### Scenario: A fresh install accepts the shipped vocabulary before the seed runs

@e2e exclude bootstrap-window contract, not a UI flow: covered by PHPUnit (DecisionTypeRegistryTest fallback tests)
- GIVEN no `decision_types` row is stored yet
- WHEN a fleet app raises a Decision with any shipped type, `woo-decision` included
- THEN the Decision is created from the seed fallback

#### Scenario: Exactly one authority exists

@e2e exclude static structure contract: covered by PHPUnit (testDecisionTypeVocabularyHasExactlyOneAuthority)
- GIVEN the shipped code and register declarations
- WHEN the former vocabulary homes are inspected
- THEN `DecisionIntegrationService` declares no ALLOWED_TYPES constant
- AND no `decisionType` declaration in `decidesk_register.json`, `decidiq_mock_register.json` or `register.d/68-unified-decision-templates.json` carries an `enum`

### Requirement: REQ-DCDH-011 — A decision template carries its decisions' kind and default lifecycle domain

A DecisionTemplate MAY carry a `kind` (proposal, advice or decision); its `context` names the lifecycle domain it is meant for. The decision leaf MUST group a decision by its template's `kind` when the template carries one, and by the shipped grouping of its `decisionType` otherwise. The lifecycle MUST use the governance body's `domain`; only when the body is readable and names no domain MUST it use the template's `context`. A body or template that cannot be read MUST keep the restricted policy.

#### Scenario: an added type is grouped by its template
@e2e exclude the leaf's grouping, not a page of this app; proven by tests/vitest/decisionHubLeafScenarios.spec.js (an added type is grouped by its template: zienswijze with an advice template lands in the advice bucket, Adviezen) (vitest)

- GIVEN the admin added the decision type "zienswijze" and a template "Zienswijze aan de raad" with kind advice
- WHEN a decision of that template is shown in the decision leaf
- THEN it is listed under Adviezen

#### Scenario: a silent body takes the template's domain

@e2e exclude server-side lifecycle resolution; proven by tests/Unit/Service/DecisionContextResolverTest.php (testSilentBodyTakesTheTemplatesLifecycleDomain) (phpunit)

- GIVEN the Commissie Ruimte has no domain and the decision's template has context legislative
- WHEN the decision's lifecycle resolves its domain
- THEN the domain is legislative

#### Scenario: an unreadable body stays restricted

@e2e exclude server-side lifecycle resolution, failure path; proven by tests/Unit/Service/DecisionContextResolverTest.php (testUnreadableBodyFallsBackToRestricted) (phpunit)

- GIVEN the caller cannot read the decision's governance body
- WHEN the decision's lifecycle resolves its domain
- THEN the domain is restricted, whatever the template says
