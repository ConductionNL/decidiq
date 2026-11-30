# A raised decision names its governance body

## Why

A gate approval dossiq raises (`ApprovalRequest` -> `DecisionRequestedEvent`) reaches decidiq without a
governance body. `DecisionContextResolver::resolveDomain()` then falls back to the fail-closed
`restricted` domain, where `decide` is not permitted: no case approval can ever reach `decided`
(live-dossiq-1, 30 Nov 2026 02:14Z; dossiq decision-outcomes-on-the-case).

Decision (FINISH-ORDER.md DECISIONS, 30 Nov 2026 03:50Z, "dossiq/decidiq gate approval governance
body", option (a)): dossiq passes the governance body its case type declares on the raise; a case
type that declares none keeps the fail-closed refusal, with a message naming the missing body.

## What changes

- `Decision` gains a `governanceBody` property (a reference to a `governance-body`), in a
  `register.d` fragment. The resolver already reads it; the schema never declared it.
- `DecisionRequestedListener` forwards the payload's `governanceBody`.
- `createDecision()` writes it onto the new decision when it is a non-empty string.
- A transition refused because the decision names no governance body says so, and says that the
  raising app has to name the body that decides it.

## Not in this change

No access is widened: a raise without a body still lands in the `restricted` domain. dossiq's side
(the case type's approval gate declares the body, `ApprovalRequest` sends it) is dossiq's change
`approval-gates-name-their-governance-body`.
