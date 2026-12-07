# decision-as-a-walked-process Specification (delta)

**Status**: planned
**Scope**: decidiq
**OpenSpec changes**:
- [retire-the-stage-approval-engine](../../) (this delta)

## Purpose

Ruben's 7 December 2026 decision deletes the old approval engine without porting grant staleness. On a flow a step is a task: once it is completed it has no standing grant to withdraw, and the run has moved on. So the requirement is dropped on purpose; `approvalBasis` stays on the schema as unused history.

## REMOVED Requirements

### Requirement: REQ-DWP-003 An approval goes stale when its basis changes

**Reason:** Dropped by the 7 December 2026 decision (FINISH-ORDER DECISIONS, coordinator 08:34:58Z: delete the old approval engine now, no port asked for). It was implemented only by the old engine (`ApprovalBasisWatcher`, `ApprovalStalenessService`, `ApprovalWithdrawalNotifier`, `ApprovalBasisChangeListener`, `SubjectVersions`), which task 9.1 deletes.
**Migration:** `approvalBasis` stays on the route step schema, unread. A change to an approved subject no longer reopens its step; to have it approved again, the subject is sent along its route again once the route has concluded.
