# Tasks: decision-template-type-behaviour

## 1. Schema

- [x] 1.1 DecisionTemplate gains optional `kind` (`proposal`|`advice`|`decision`) with title and description (the lifecycle fallback is the existing `context`, no new property); schema and register versions bumped; seed profiles set `kind` on the shipped templates per `KIND_GROUPS`. (done 10 Dec: fragment 152-a-decision-template-names-its-kind, properties only so no schema version moves, as in fragment 141; 10 seeded templates with a decisionType carry `kind` per KIND_GROUPS, resolution/bezwaar-decision -> decision; description in 37 locales.)

## 2. Consumers

- [x] 2.1 `decisionBucket(decision, kindsByTemplate)` in `src/integrations/decisionLink.js`: template `kind`, then `KIND_GROUPS`, then `decision`; the leaf buckets use it; Vitest for each branch. (done 10 Dec: `listTemplateKinds()` reads each referenced template once as the caller, unreadable ones fall back; `CnDecisionsWidget.loadDecisionDetails()` loads them; leaf golden re-recorded for the new `templateKinds` state.)
- [x] 2.2 `DecisionContextResolver::resolveDomain()` uses the template's `context` only when the body is readable and has no `domain`; unit tests for readable+domain, readable+silent+template, unreadable body, unreadable template. (done 10 Dec: `templateDomain()` reads `Decision.type` as the caller, accepts only `TEMPLATE_DOMAINS`; `testSilentBodyTakesTheTemplatesLifecycleDomain`, 7 cases.)
- [x] 2.3 Template form shows `kind` (title and description in every required locale; done in 1.1). The DecisionTemplates index page builds its form from the schema, so no code is expected: confirm live with 3.2. (LIVE 10 Dec, NC34.0.6 sqlite, OR main, decidiq development 4bd33fa6 after `occ maintenance:repair`: the decision-template schema carries `kind`; the Create DecisionTemplate dialog lists the Kind field; a template saved with kind advice reads back `advice`, and kind `bogus` is refused with Validation failed.)

## 3. Follow-through

- [x] 3.1 Tick `decision-types-as-configuration` 4.1 citing this change.
- [x] 3.2 Live: on NC34 + OR main with the Zuiddrecht set, a decision of an added type whose template says `advice` shows under Adviezen in the decision leaf. (LIVE 10 Dec, NC34.0.6 sqlite, OR main 0a0023cc, decidiq development 351f357, Zuiddrecht set: added type `zienswijze` through PUT /api/settings/decision-types, template "Zienswijze op begroting" with kind advice and competent body Gemeenteraad; on the Raadsvergadering's Besluitvorming leaf (OR integrations page, nl) the decision of that template is listed under ADVIES (1), a `zienswijze` decision without a template under BESLUITEN (1); the leaf read the template once, 200.)
