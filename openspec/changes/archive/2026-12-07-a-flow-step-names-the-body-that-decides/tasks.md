# Tasks: a-flow-step-names-the-body-that-decides

- [x] 1.1 `DecidiqRequestDecisionNode`: config key `governanceBody`; fallback to the object's `governanceBody`; none named stays none
- [x] 1.2 `FlowDecisionServiceInterface::raise()` / `FlowDecisionService::raise()`: optional `governanceBody`, written onto the decision only when non-empty
- [x] 1.3 Tests: DecidiqRequestDecisionNodeTest (configured, object, precedence, none), FlowDecisionServiceTest (written, not invented)
- [x] 1.4 flow-request-decision spec: REQ-FRD-007 ADDED and merged into the living spec
