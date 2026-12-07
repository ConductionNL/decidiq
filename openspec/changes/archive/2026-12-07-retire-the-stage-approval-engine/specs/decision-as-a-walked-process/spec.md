# decision-as-a-walked-process Specification (delta)

**Status**: archived 2026-12-07
**Scope**: decidiq
**OpenSpec changes**:
- [retire-the-stage-approval-engine](../../) (this delta)

## Purpose

Ruben's 7 December 2026 decision deletes the old approval engine without porting grant staleness. On a flow a step is a task: once it is completed it has no standing grant to withdraw, and the run has moved on. So the requirement is dropped on purpose; `approvalBasis` stays on the schema as unused history.

## REMOVED Requirements

### Requirement: REQ-DWP-003 An approval goes stale when its basis changes

**Reason:** Dropped by the 7 December 2026 decision (FINISH-ORDER DECISIONS, coordinator 08:34:58Z: delete the old approval engine now, no port asked for). It was implemented only by the old engine (`ApprovalBasisWatcher`, `ApprovalStalenessService`, `ApprovalWithdrawalNotifier`, `ApprovalBasisChangeListener`, `SubjectVersions`), which task 9.1 deletes.
**Migration:** `approvalBasis` stays on the route step schema, unread. A change to an approved subject no longer reopens its step; to have it approved again, the subject is sent along its route again once the route has concluded.

## MODIFIED Requirements

### Requirement: REQ-DWP-002 A step accepts a share of its approvers

A route step SHALL carry `thresholdKind` (`all`, `count`, `share`) and
`thresholdValue`. On a flow, `all` is the join of the steps that share an
order: the order concludes when every one of them approved, and a rejection
by any of them concludes the route as rejected. A route that declares
`count` or `share` SHALL be refused when it is saved, naming the step and the
missing OpenRegister feature ("threshold of some of the parallel steps",
REQ-ARF-009), until OpenRegister offers a partial join; the recomputation of
an outcome when the threshold changes comes with that feature.

Candidate C-decisions-4, `should`, one driven passer (glpi). Narrowed by
retire-the-stage-approval-engine: the partial threshold ran on the old stage
engine, which is deleted (Ruben, 7 December 2026).

#### Scenario: All of a parallel order is the join

- **GIVEN** a route whose order 2 has two steps with `thresholdKind = all`
- **WHEN** the route is compiled
- **THEN** both steps' approvals lead to one join that waits for both before order 3

#### Scenario: A partial threshold is refused at save

- **GIVEN** a step with `thresholdKind = share` and `thresholdValue = 0.6`
- **WHEN** the secretary saves the route
- **THEN** the save is refused and the refusal names the step and the missing threshold feature
