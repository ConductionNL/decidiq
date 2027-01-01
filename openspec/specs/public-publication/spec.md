---
status: in-progress
openspec-changes:
  - toezeggingen-ingekomen-stukken
  - vragenuur-interpellatie
---

# public-publication Specification

## Purpose
Publishes eligible decisions, public meeting agendas, and approved minutes as derived, PII-stripped payloads through OpenRegister's RBAC published-predicate surface and, when configured, into an OpenCatalogi catalog. It enforces server-side eligibility gates and a type deny-list, builds immutable allow-list payloads carrying vote totals (never individual votes or voter identities), aligns payloads to OpenRaadsinformatie mappings, and supports auditable withdraw and rectify flows so governance data can be opened to the public without exposing confidential material.

## Requirements

### Requirement: Publication eligibility gates

The system SHALL allow publication only of: `Decision` objects in status `decided` or `enacted`; meeting agendas whose parent `Meeting` has `isPublic: true` and whose convocation has been sent; `Minutes` objects in lifecycle `approved`; and `IngekomenStuk` objects in lifecycle `routering-vastgesteld` or `afgedaan` whose confirming meeting is public (toezeggingen-ingekomen-stukken). `Toezegging` objects publish via a `publicatiedatum` predicate on the live object (their schema carries no non-public fields by construction) and are therefore outside the derived-payload eligibility matrix; the predicate SHALL still only ever be set by an explicit staff action. Eligibility SHALL be enforced server-side on every publish request, independent of UI state. The system SHALL maintain a type-level deny-list — `BoardMeeting`, `BoardMinutes`, `BoardMaterial`, `BoardVote`, `ConflictOfInterest`, `BoardAuditLogEntry`, `Vote`, `VotingRound`, and `Resolution` objects of boards with a confidentiality classification — for which publication payload construction SHALL be structurally refused.

#### Scenario: Publish an enacted decision

- **GIVEN** a staff member with governance-body authority and a decision in status `enacted`
- **WHEN** they trigger the publish action on the decision detail view
- **THEN** a publication payload is created and the decision shows as published

#### Scenario: Draft decision refused

@e2e exclude eligibility-matrix contract — covered by PHPUnit (PublicationEligibilityServiceTest::testDraftDecisionRefused) and Newman against the publish endpoint
- **GIVEN** a decision in status `draft`
- **WHEN** a publish request is made for it
- **THEN** the request is rejected with an eligibility error and no publication payload or `PublicationRecord` is created

#### Scenario: Agenda of a non-public meeting refused

@e2e exclude eligibility-matrix contract — covered by Newman against the publish endpoint
- **GIVEN** a meeting with `isPublic: false` and a finalized agenda
- **WHEN** an agenda publish request is made
- **THEN** the request is rejected and nothing is published

#### Scenario: Board material structurally refused

@e2e exclude type deny-list contract — covered by PHPUnit on the payload service plus Newman negative test
- **WHEN** a publish request targets a `BoardMinutes` or `BoardMaterial` object (any status)
- **THEN** the payload service refuses with a not-publishable error before any eligibility evaluation and no object is created

#### Scenario: Non-staff publish rejected

@e2e exclude API authorization contract — covered by Newman, not a UI flow
- **WHEN** an authenticated user without governance-body authority calls the publish endpoint for an eligible decision
- **THEN** the request is rejected with HTTP 403 via OpenRegister per-object RBAC and nothing is published

#### Scenario: Unconfirmed ingekomen stuk refused

@e2e exclude eligibility-matrix contract — covered by PHPUnit on the eligibility service plus Newman negative test
- **GIVEN** an `IngekomenStuk` in lifecycle `geregistreerd` or `geagendeerd`
- **WHEN** a publish request is made for it
- **THEN** the request is rejected with an eligibility error and no publication payload or `PublicationRecord` is created

### Requirement: A decision under a confidentiality restriction is never published

Confidentiality of a decision lives in `confidentiality-restriction` objects with scope `decision`, a `targetDecision` and a lifecycle of `imposed`, `ratified` or `dissolved`. Both publication paths, the catalogue publication (`POST /api/publications`) and the decision's own publish action (`POST /api/decisions/{id}/publish`), SHALL read these restrictions in system context before writing anything, and SHALL refuse a decision under an `imposed` or `ratified` restriction. A `dissolved` restriction no longer keeps the decision out. When the restrictions cannot be read, the system SHALL refuse with HTTP 503 and publish nothing.

#### Scenario: A restricted decision reaches no public surface

@e2e exclude refusal contract, covered by PHPUnit DecisionConfidentialityTest::testARestrictedDecisionReachesNoPublicSurface and ::testTheDecisionsOwnPublishActionRefusesARestrictedDecision
- **GIVEN** a decided decision under an `imposed` or `ratified` restriction
- **WHEN** a publish request is made for it on either path
- **THEN** the request is refused, and no payload, publication record, catalogue publication or published flag is written

#### Scenario: A dissolved restriction no longer keeps the decision out

@e2e exclude refusal contract, covered by PHPUnit DecisionConfidentialityTest::testADissolvedRestrictionNoLongerKeepsTheDecisionOut
- **GIVEN** a decided decision whose only restriction is `dissolved`
- **WHEN** a publish request is made for it
- **THEN** the decision is published

#### Scenario: Restrictions that cannot be read publish nothing

@e2e exclude fail-closed contract, covered by PHPUnit DecisionConfidentialityTest::testRestrictionsThatCannotBeReadPublishNothing and ::testTheDecisionsOwnPublishActionFailsClosed
- **GIVEN** the confidentiality restrictions cannot be read
- **WHEN** a publish request is made for a decision on either path
- **THEN** the request is answered with HTTP 503 and nothing is written

---

### Requirement: Derived publication payloads with PII stripping

Publication SHALL create a derived, immutable payload object per publish action — never set the publication predicate (`publicatiedatum`) on the live `Decision`/`Meeting`/`Minutes` objects. Payloads SHALL be constructed allow-list style (field-by-field): decision payloads carry title, decision text, outcome, decisionDate, legalBasis, body name, and vote totals only; agenda payloads carry meeting metadata and the ordered agenda items with confidential items and their document references stripped; minutes payloads carry the approved content version with attendance rendered per the body's configured policy (counts, or names of role-holders). No payload SHALL contain individual votes, voter identities, NC UIDs, or contact details.

#### Scenario: Decision payload carries totals, not voters

@e2e exclude data-shape assertion on the published object — covered by Newman reading the published-predicate surface
- **GIVEN** a published decision that was decided in a roll-call vote
- **WHEN** the publication payload is read through the OR published-predicate surface
- **THEN** it contains for/against/abstain totals and contains no per-member vote records, voter identities, or NC UIDs

#### Scenario: Confidential agenda item stripped

- **GIVEN** a public meeting agenda with three items of which one is marked confidential
- **WHEN** staff publish the agenda
- **THEN** the published agenda payload lists exactly the two non-confidential items and no reference to the confidential item or its documents

#### Scenario: Published payload is immutable

@e2e exclude immutability contract — covered by Newman attempting a write to the payload object
- **GIVEN** an existing publication payload
- **WHEN** any user (including admin) attempts to modify it
- **THEN** the modification is rejected; corrections happen only through the rectify flow

---

### Requirement: Publication via the OR RBAC published-predicate and OpenCatalogi routing

On publish, the system SHALL set `publicatiedatum` on the payload object via the OpenRegister object API (a normal field write on a register-owned object). The PublicationPayload schema SHALL declare an `authorization.read` rule granting the `public` group read access while `publicatiedatum <= $now`, so the published payload becomes readable through OR's anonymous RBAC published-predicate surface. When OpenCatalogi is installed and a target catalog is configured for the governance body, the payload SHALL additionally be routed into that catalog as a publication, and the catalog publication reference SHALL be stored on the `PublicationRecord`. When OpenCatalogi is absent or unconfigured, the predicate step SHALL still run, the catalog step SHALL be skipped, and a staff-visible warning SHALL be shown. The system SHALL NOT serve app-local anonymous pages or unauthenticated read endpoints for published governance data. (`@self.published` is deprecated/removed from OpenRegister and SHALL NOT be used.)

#### Scenario: Published decision reaches the configured catalog

- **GIVEN** a governance body with a configured target OpenCatalogi catalog
- **WHEN** staff publish an enacted decision
- **THEN** the payload object carries a `publicatiedatum` in the past (making it public-group readable) and a publication referencing it exists in the configured catalog

#### Scenario: OpenCatalogi absent degrades gracefully

- **GIVEN** OpenCatalogi is not installed
- **WHEN** staff publish an approved set of minutes
- **THEN** the payload still receives `publicatiedatum` (and is anonymously readable via the public-group RBAC rule), the catalog step is skipped, and a staff-visible warning is shown

#### Scenario: No app-local public surface

@e2e exclude negative routing assertion — covered by Newman (unauthenticated requests to app routes)
- **WHEN** an unauthenticated client requests any decidiq route
- **THEN** no published governance data is returned by the app itself; the only anonymous read path is OR/OpenCatalogi's publication surface

---

### Requirement: OpenRaadsinformatie-aligned payload shape

Publication payloads SHALL carry the OpenRaadsinformatie mappings the decidiq specs already cite, as structured fields alongside the schema.org annotations: decision payloads as ORI `Besluit`, agenda payloads as ORI `Vergadering` with `AgendaPunt` items, minutes payloads as ORI `Verslag`. Each payload SHALL declare its `oriType` so OpenCatalogi/OR public API consumers can interpret records ORI-compatibly without a bespoke harvester. An OAI-PMH/ORI harvester endpoint is explicitly out of scope for decidiq.

#### Scenario: Published decision exposes Besluit mapping

@e2e exclude payload-shape contract — covered by Newman schema assertions on the published object
- **WHEN** a published decision payload is read through the publication surface
- **THEN** it declares `oriType: "Besluit"` and carries the ORI-mapped fields for title, text, outcome, and decision date

#### Scenario: Published agenda exposes Vergadering with AgendaPunt items

@e2e exclude payload-shape contract — covered by Newman
- **WHEN** a published agenda payload is read
- **THEN** it declares `oriType: "Vergadering"` and its items are ORI `AgendaPunt` entries preserving the agenda order

---

### Requirement: Withdraw and rectify

Staff with governance-body authority SHALL be able to withdraw a publication with a mandatory reason: the payload's `depublicatiedatum` is set (removing it from the public-group RBAC surface), the OpenCatalogi publication is retracted when one exists, the source object's published state is reset, and actor, reason, and timestamp are recorded on the `PublicationRecord` and in the source object's audit trail. The withdrawn payload SHALL be soft-retained for audit. Rectification SHALL publish a new payload version that references the version it rectifies (`rectifiesVersion`) and withdraw the old version in the same operation — published payloads are never edited in place. When retraction from the catalog fails, the system SHALL surface the failure to staff and retry rather than report success.

#### Scenario: Withdraw a published decision

- **GIVEN** a published decision and a staff member with governance-body authority
- **WHEN** they withdraw the publication with a reason
- **THEN** the payload carries a `depublicatiedatum` in the past (so the public-group RBAC rule no longer returns it), the catalog publication is retracted, the decision's `isPublished` becomes false, and the audit trail records actor, reason, and timestamp

#### Scenario: Rectify a publication

- **GIVEN** a published minutes payload containing an error
- **WHEN** staff rectify it after the minutes correction is approved
- **THEN** a new payload version is published carrying `rectifiesVersion` pointing at the old version, and the old version is withdrawn in the same operation

#### Scenario: Catalog retraction failure surfaced

@e2e exclude remote-failure branch — covered by PHPUnit with a failing catalog client
- **GIVEN** a withdraw operation whose OpenCatalogi retraction call fails
- **WHEN** the operation completes
- **THEN** the local predicate is cleared, the `PublicationRecord` marks the catalog retraction as pending, and staff see the failure instead of a success state

---

### Requirement: Publication administration and conventions

Admins SHALL configure, per governance body: the target OpenCatalogi catalog, the per-type publication policy (`manual-only` or `prompt-on-transition`), and the attendance-rendering policy for minutes payloads. All configuration SHALL be stored as OpenRegister objects or app config — no bespoke tables. `PublicationRecord` objects SHALL live in the decidesk register with OR per-object RBAC, and publication notifications SHALL be declared exclusively via the ADR-031 `x-openregister-notifications` dialect on `PublicationRecord` (created → body members notified; withdraw covered by the update trigger). Under `prompt-on-transition`, the system SHALL only prompt staff — it SHALL never publish without an explicit staff action.

#### Scenario: Admin configures a catalog target

- **GIVEN** an admin on the decidiq admin settings page
- **WHEN** they set a target catalog and `prompt-on-transition` policy for the council body
- **THEN** publishing council decisions routes to that catalog and staff are prompted to publish when a decision reaches `enacted`

#### Scenario: Prompt never auto-publishes

- **GIVEN** a body with `prompt-on-transition` policy
- **WHEN** a decision transitions to `enacted` and the prompt is dismissed
- **THEN** nothing is published and the decision remains unpublished until staff explicitly publish it

#### Scenario: No imperative notification dispatch

@e2e exclude static convention — enforced by the notification-dialect hydra gate
- **WHEN** the notification-dialect gate scans the publication code paths
- **THEN** no imperative object-notification dispatch exists; all publication notifications are declarative rules in `decidesk_register.json`

### Requirement: REQ-PSD-001 Anyone can subscribe per body and kind, and choose how often

A member SHALL be able to subscribe on the user settings page, and a resident through the portal, to one or more governance bodies (or all), to the kinds agenda, paper, decision and minutes, with the frequency immediately, daily or weekly. A subscriber SHALL see and remove only their own subscriptions.

#### Scenario: A journalist follows the council
@e2e exclude the portal page is portaliq's; decidiq's side is the contribution, proven by tests/Unit/Portal/PortalContributionProviderTest.php (testResidentsSubscribeToPublications: a resident creates a publication-subscription with bodies, kinds and frequency; testResidentsListAndStopTheirSubscriptions: citizenSubscriptions lists it under her own subscriberRef) (phpunit)
- GIVEN a resident signed in on the portal
- WHEN she subscribes to the municipal council's agendas and decisions, daily
- THEN her subscription is listed under her subscriptions on the portal

#### Scenario: A member follows two committees
- GIVEN council member Pieter
- WHEN he subscribes on his settings page to the committees Ruimte and Bestuur, agendas and papers, immediately
- THEN the subscription is saved and he can remove it there

### Requirement: REQ-PSD-002 Agendas, papers, decisions and minutes are recorded as events

The app SHALL record an event when an agenda is published or changed, when a paper is added to a meeting whose agenda is published, and when a decision or minutes are published, with the body, the meeting, a one-line summary and whether residents may hear of it.

#### Scenario: A changed agenda

@e2e exclude a recorded event, not a page; proven by tests/Unit/Service/PublicationEventRecorderTest.php (testAChangedAgenda: one agenda event 'Agenda changed: item 4 added' for the meeting and its body) (phpunit)
- GIVEN the published agenda of the council meeting of 14 October
- WHEN the griffier adds item 4, Motie vreemd aan de orde
- THEN an event "Agenda changed: item 4 added" is recorded for that meeting and body

### Requirement: REQ-PSD-003 Subscribers receive matching events immediately, daily or weekly

The app SHALL send each subscriber the events matching their bodies and kinds since their last message: immediate subscriptions after a 15 minute wait that groups an editing session, daily at 07:00, weekly on Monday at 07:00. One message SHALL group the events per body and meeting with links. A member SHALL receive it through his own delivery choice, and only events about objects he may read at sending time.

#### Scenario: Pieter's morning digest
- GIVEN Pieter subscribes daily and five matching events happened since yesterday's digest
- WHEN the 07:00 run happens
- THEN he receives one email listing the five events under their meetings
@e2e exclude a background job with no screen of its own; proven by tests/Unit/Service/PublicationDigestServiceTest.php (testADailySubscriberGetsOneMessageWithFiveEventsGroupedPerMeeting: nothing before 07:00, then one message with five events under their meetings) (phpunit)

#### Scenario: A paper Pieter may not read
- GIVEN one of the events is about a paper under a confidentiality restriction Pieter is outside
- WHEN his digest is sent
- THEN that event is not in it
@e2e exclude a background job with no screen of its own; proven by tests/Unit/Service/PublicationDigestServiceTest.php (testAnEventTheMemberMayNotReadIsLeftOut: the confidential paper event is read under his account and left out) (phpunit)

### Requirement: REQ-PSD-004 Residents subscribe on the portal and receive published news only

For a resident, the app SHALL deliver the digest as a message in the resident's portal inbox, which portaliq mails on, and SHALL include only events about published items. decidiq SHALL not store a resident's email address.

#### Scenario: The journalist's digest
- GIVEN the journalist's daily subscription, one event about an unpublished agenda and two about published decisions
- WHEN the daily run happens
- THEN her portal inbox receives one message listing the two decisions
@e2e exclude a background job with no screen of its own; proven by tests/Unit/Service/PublicationDigestServiceTest.php (testAResidentGetsOneInboxNotificationWithThePublishedEventsOnly: one portal inbox notification holding only the published events, the unpublished agenda left out) (phpunit)

### Requirement: REQ-THP-001 The griffie gathers a long-running topic in a theme

The app SHALL let the secretariat create a theme with a title, an introduction, text blocks, a status, a responsible body and a portfolio holder, and link meetings, agenda items, decisions, commitments and long-term agenda items to it, also from the agenda item and decision pages.

#### Scenario: A theme for the swimming pool
@e2e tests/e2e/publication-theme-pages.spec.ts
- GIVEN the council has discussed a new swimming pool in three meetings
- WHEN the griffier creates the theme "Nieuw zwembad De Hoge Dijk" and adds the credit request and the motion on sustainability from their pages
- THEN the theme page lists the meetings, the agenda item and the motion

### Requirement: REQ-THP-002 A theme shows a timeline of what belongs to it

The theme page SHALL show a timeline of the linked items by their dates, oldest first, and SHALL mark for staff which entries are not published.

#### Scenario: The story of the pool
@e2e tests/e2e/publication-theme-pages.spec.ts
- GIVEN the swimming pool theme with five linked items
- WHEN the griffier opens it
- THEN she sees them as a timeline from the first meeting to the planned decision in 2027, with the unpublished commitment marked

### Requirement: REQ-THP-003 A published theme carries only published items

Publishing a theme SHALL use the existing publication path with the publication type theme. The published page SHALL carry the introduction, the blocks and a timeline of only those linked items that have a publication of their own, each linking to it. A theme that is not marked public, or has no published item, SHALL not be published.

#### Scenario: Residents read the theme
@e2e tests/e2e/publication-theme-pages.spec.ts
- GIVEN the theme is public and three of its five items are published
- WHEN the griffier publishes it
- THEN residents read the theme page with a timeline of those three items, and the other two do not appear

### Requirement: REQ-THP-004 An active published theme stays current

A nightly run SHALL republish every active public theme whose timeline changed since its last version. A concluded theme SHALL not be republished.

#### Scenario: A new decision joins the story

@e2e exclude a nightly job, not a page; proven by tests/Unit/Service/ThemeRefreshServiceTest.php (testOnlyAnActivePublicThemeWithAChangedTimelineIsRepublished: the pool theme is republished with the construction decision) (phpunit)
- GIVEN the council adopted and published the construction decision for the pool
- WHEN the nightly run passes
- THEN the published theme's timeline includes the construction decision
