## ADDED Requirements

### Requirement: REQ-FRD-007 The step names the body that decides

The node SHALL accept a `governanceBody` config key and SHALL raise its
decision with that governance body, so the body's domain decides which
transitions the decision may take. Without the key, an object that carries its
own `governanceBody` (an id, or the body expanded) SHALL name it. With neither,
the node SHALL name no body: the decision stays in the fail-closed restricted
domain, whose refusal names the missing body (decision 30 Nov 2026; no access
is widened by default).

#### Scenario: The configured body decides

@e2e exclude config passed between flow steps; pinned by DecidiqRequestDecisionNodeTest
- **GIVEN** a request-decision step configured with `governanceBody = body-ops`
- **WHEN** the step raises its decision
- **THEN** the decision names `body-ops` as its governance body

#### Scenario: The object names its own body

@e2e exclude config passed between flow steps; pinned by DecidiqRequestDecisionNodeTest
- **GIVEN** a step with no `governanceBody` and an object whose `governanceBody` is `body-council`
- **WHEN** the step raises its decision
- **THEN** the decision names `body-council`

#### Scenario: No body is invented

@e2e exclude fail-closed domain; pinned by DecidiqRequestDecisionNodeTest and FlowDecisionServiceTest
- **GIVEN** neither the step nor the object names a body
- **WHEN** the step raises its decision
- **THEN** the decision names no governance body and stays in the restricted domain
