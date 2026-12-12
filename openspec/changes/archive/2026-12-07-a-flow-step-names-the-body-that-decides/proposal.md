# a-flow-step-names-the-body-that-decides

## Why

live-dossiq-2 (7 Dec 2026 02:32Z): `DecidiqRequestDecisionNode::raise()` names no
governance body, so every flow-raised decision resolves to the fail-closed
restricted domain ("Transition decide is not permitted in the restricted domain.
The decision names no governance body"). This blocks dossiq
case-flow-live-journeys "two decisions are raised". The 30 Nov 2026 decision
(gate approval governance body, option a) settled the rule for the event path
(decidiq#2585): the raising side names the body its configuration declares; none
declared keeps the refusal. This change applies the same rule to the flow node.

## What changes

- `decidiq.request-decision` gains the config key `governanceBody`.
- Without it, the object's own `governanceBody` names the body.
- `FlowDecisionService::raise()` writes the body onto the decision; with none it
  writes nothing, so the refusal still names the missing body.

## Impact

dossiq flows that raise a decision set `governanceBody` on the step (the body
their case type declares). No access is widened by default.
