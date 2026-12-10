# Tasks: decision-template-type-behaviour

## 1. Schema

- [x] 1.1 DecisionTemplate gains optional `kind` (`proposal`|`advice`|`decision`) with title and description (the lifecycle fallback is the existing `context`, no new property); schema and register versions bumped; seed profiles set `kind` on the shipped templates per `KIND_GROUPS`. (done 10 Dec: fragment 152-a-decision-template-names-its-kind, properties only so no schema version moves, as in fragment 141; 10 seeded templates with a decisionType carry `kind` per KIND_GROUPS, resolution/bezwaar-decision -> decision; description in 37 locales.)

## 2. Consumers

- [ ] 2.1 `decisionKind(decision)` in `src/integrations/decisionLink.js`: template `kind`, then `KIND_GROUPS`, then `decision`; the leaf buckets use it; Vitest for each branch.
- [x] 2.2 `DecisionContextResolver::resolveDomain()` uses the template's `context` only when the body is readable and has no `domain`; unit tests for readable+domain, readable+silent+template, unreadable body, unreadable template. (done 10 Dec: `templateDomain()` reads `Decision.type` as the caller, accepts only `TEMPLATE_DOMAINS`; `testSilentBodyTakesTheTemplatesLifecycleDomain`, 7 cases.)
- [ ] 2.3 Template form shows both fields (labels en + nl and every required locale).

## 3. Follow-through

- [ ] 3.1 Tick `decision-types-as-configuration` 4.1 citing this change.
- [ ] 3.2 Live: on NC34 + OR main with the Zuiddrecht set, a decision of an added type whose template says `advice` shows under Adviezen in the decision leaf.
