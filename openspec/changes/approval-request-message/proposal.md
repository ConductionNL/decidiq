# Proposal: an approval walk carries the requester's message

## Why

Ruben decided on 26 Dec 2026 (ConductionNL/dossiq#10369) that an approval carries a message to its approvers. Today a walk is started with a route, a subject and nominees only. An approver who reaches their step sees what to approve but not why, and dossiq's approval template has nothing to fill.

## What changes

- `POST /api/approval-routes/instantiate` accepts an optional `message` (plain text, at most 4,000 characters) and puts it on the flow run it starts, with who wrote it.
- An approver's step shows the message and the requester's name above the approve and reject actions. A walk without a message shows no message block.
- SendForApprovalDialog gets a message field, so a decision sent from decidiq carries one too.

## Impact

- Capability `approval-routes`: one added requirement.
- Consumers: dossiq's "Ask for this approval" (ConductionNL/dossiq#10478) sends the message; it depends on this change.
- No new storage: the message is a property of the run decidiq already starts on OpenRegister's flows.
