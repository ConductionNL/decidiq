# Design: decision-template-type-behaviour

## D1. The template is consulted, the string still decides validity

`DecisionTypeRegistry` stays the authority on which `decisionType` strings are allowed. The template only adds behaviour for decisions that reference it (`Decision.type`, uuid). A decision without a template, or whose template carries no `kind` or `context`, behaves exactly as before.

## D2. Kind: template first, then the seed map

`decisionLink.js` resolves the bucket as follows: the referenced template's `kind` when present, then `KIND_GROUPS[decisionType]`, then `decision` (Besluiten). The leaf reads the templates the listed decisions reference once per list (one collection read by uuid), not once per row; if that read fails, it falls back to `KIND_GROUPS`. One pure helper, `decisionKind(decision)`, is tested with Vitest.

## D3. Domain: only when the body is readable and silent

The template's `context` widens policy compared with `restricted`, so it applies in exactly one case: the body was read as the caller and has no `domain`. An unreadable or missing body keeps the fail-closed `restricted` (REQ-DDE-009), and so does a template that cannot be read. A value that is not a `DecisionTransitionGuard::DOMAIN_POLICIES` key (legislative, association, corporate, operations, citizen) is ignored. Note, measured 10 Dec on the Zuiddrecht set: the Gemeenteraad carries `domain: municipality`, which is not a policy key either, so its decisions get the restricted policy today. That is the body's value and outside this change; recorded as a NOTE for a follow-up. Covered by unit tests for all four branches.

## D4. No migration

`kind` is optional and `context` already exists. The seed profiles fill in `kind` on the shipped templates with the values `KIND_GROUPS` gives today, so the leaf renders the same buckets before and after. The seeds already set `context` on every template. Schema version bump and app version bump, as in D6 of `decision-types-as-configuration`.
