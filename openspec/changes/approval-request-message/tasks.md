# Tasks: approval-request-message

- [x] 1. `ApprovalRouteController::instantiate` accepts an optional `message` (at most 4,000 characters, refused with 400 above that) and passes it with the requester in the send request.
- [ ] 2. `ApprovalRouteFlowStarter` puts the message and its author on the flow run, where each approver's user task can read it.
- [ ] 3. The approver's step (DecisionApprovalTab and the approval inbox) shows the message and the requester's name; no block without a message.
- [ ] 4. SendForApprovalDialog gets a message field and sends it.
- [ ] 5. PHPUnit for accepting, refusing and passing on the message; a Playwright test per scenario, dropping the `@e2e exclude` lines.
