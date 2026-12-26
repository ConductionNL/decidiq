## ADDED Requirements

### Requirement: An approval walk carries the requester's message (REQ-ARM-001)

A request that starts an approval walk MAY carry a message from the requester to the approvers. The walk SHALL keep the message and who wrote it, and every approver SHALL see both on their step. A message SHALL be plain text of at most 4,000 characters; a longer one SHALL be refused, naming the limit. A walk started without a message SHALL show no message block.

#### Scenario: a walk started with a message shows it
@e2e exclude spec first: the build adds the Playwright test and drops this line
- GIVEN an approval walk started from dossiq with a message
- WHEN an approver opens their approval step
- THEN the message is shown with the requester's name, above the approve and reject actions

#### Scenario: a walk without a message reads as today
@e2e exclude spec first: the build adds the Playwright test and drops this line
- GIVEN an approval walk started without a message
- WHEN an approver opens their step
- THEN no empty message block is shown

#### Scenario: decidiq's own send-for-approval carries a message too
@e2e exclude spec first: the build adds the Playwright test and drops this line
- GIVEN a decision sent for approval from SendForApprovalDialog
- WHEN the sender writes a message and sends it
- THEN the walk holds the message and its approvers see it
