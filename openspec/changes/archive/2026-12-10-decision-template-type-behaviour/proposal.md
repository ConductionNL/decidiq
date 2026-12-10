---
kind: code
---

# Proposal: decision-template-type-behaviour

## Summary

`decision-types-as-configuration` made the decision-type vocabulary configuration, and its design D5 left one follow-up open as task 4.1: move per-type behavioural configuration (kind grouping and the default lifecycle domain) onto DecisionTemplate entries "when the ADR-037 consumer rewrite lands". No change builds that rewrite, so 4.1 has nowhere to go. This change is that consumer rewrite, limited to the two settings 4.1 names. A DecisionTemplate (the live type object a decision references by uuid, ADR-037) can now say which presentation kind its decisions belong to, and its existing `context` (documented as the guard's fallback domain, same enum as the policy table) now actually applies when the body names no domain. The string vocabulary stays the validity authority (design D1 of `decision-types-as-configuration`).

Ruben, 10 Dec 2026 (decision 7, part 2): build it now.

## Motivation

Two pieces of per-type behaviour are still hardcoded:

- `src/integrations/decisionLink.js` `KIND_GROUPS` sorts `decisionType` strings into the leaf's three buckets (Voorstellen / Adviezen / Besluiten). A type an organisation adds through the vocabulary settings always lands in Besluiten, whatever it is.
- `DecisionContextResolver::resolveDomain()` reads the lifecycle domain only from the governance body. A decision whose body carries no `domain` gets the fail-closed `restricted` policy, even when its template is plainly a municipal one.

Both belong to the type, and ADR-037 put the type on DecisionTemplate.

## Affected Projects

- [x] Project: `decidiq`. DecisionTemplate schema (two optional properties), the decision leaf's bucket resolution, `DecisionContextResolver`, the template form, l10n.

## Scope

### In scope

- DecisionTemplate gains optional `kind` (`proposal` | `advice` | `decision`). Its existing `context` (enum legislative, association, corporate, operations, citizen: the `DecisionTransitionGuard::DOMAIN_POLICIES` keys) is the lifecycle fallback; no new domain property (correction 10 Dec: a `lifecycleDomain` would have duplicated `context`).
- The decision leaf groups a decision by its template's `kind` when the decision references a template that carries one, and falls back to `KIND_GROUPS` by `decisionType` otherwise. `KIND_GROUPS` stays as the seed fallback, as `DEFAULT_TYPES` does in D2 of `decision-types-as-configuration`.
- `resolveDomain()`: the body's `domain` first. If the body is readable but names no domain, the template's `context` applies. An unreadable body, a missing body or a missing template still resolve to `restricted`.
- The seed profiles set `kind` on the shipped templates, matching `KIND_GROUPS` so that nothing moves on upgrade.
- Ticks `decision-types-as-configuration` 4.1.

### Out of scope

- The type-specific branching in `MotionService`, `MotionAmendmentService`, `AmendmentOrderService`, the lifecycle transitioners, `SubmissionDeadlineListener` and `PublicationEligibilityService` (behavioural code for the core parliamentary types, D5).
- Any change to who may edit a DecisionTemplate.
