# approval-routes Specification (delta)

**Status**: archived 2026-12-07
**Scope**: decidiq
**OpenSpec changes**:
- [retire-the-stage-approval-engine](../../) (this delta)

## Purpose

Routes run only as OpenRegister flows of user tasks once the old stage engine is deleted (Ruben, 7 December 2026). The engine was the only implementation of a step whose approver is found by a rule and of a step whose silence has a declared meaning. Both are decided-no rows of the programme matrix (rou-02, rou-03, decided 28 September 2026), so they are removed here instead of ported. A route that still names a rule or a silence outcome is refused when it is saved (REQ-ARF-009), naming the step and the missing feature, rather than running differently from what its author wrote.

REQ-AR-014 (an unconcluded required route blocks clearance) stays; it is met on the flow by the open-approval guard reading the run's open tasks (task 5.2).

## REMOVED Requirements

### Requirement: REQ-AR-012 A step may name a rule instead of a person

**Reason:** Decided-no row rou-02 (approver found from the organisation). The rule was resolved by the old engine's `ApprovalActorResolver` when a stage went live; a flow task is assigned when the route is sent, and OpenRegister offers no performer-by-rule.
**Migration:** A route step names a person, a body or a role. A saved route with `actorRule` is refused at save with the "performer by rule" refusal (REQ-ARF-009); the secretary names the person or role instead.

### Requirement: REQ-AR-013 The manager comes from the organisation record

**Reason:** Only served REQ-AR-012's `manager-of-*` rules (decided-no row rou-02).
**Migration:** None needed: no step resolves a manager any more.

### Requirement: REQ-AR-015 A step declares what its silence means

**Reason:** Decided-no row rou-03 (declared meaning of silence, decided 28 September 2026). The lapse ran in the old engine's `ApprovalStageLapseJob`.
**Migration:** A step's deadline is its task's due date. A route that declares `onSilence` is refused at save while OpenRegister lacks the "declared outcome on silence" feature (REQ-ARF-009); REQ-ARF-005 applies it once OpenRegister offers it.

### Requirement: REQ-AR-016 The substitute is asked before the deadline, not after

**Reason:** Part of the silence behaviour of decided-no row rou-03, run by the old engine's lapse job. A substitute who covers an absence is still a candidate on the task (REQ-ARF-006).
**Migration:** A route that declares `askSubstituteAfter` is refused at save while OpenRegister lacks the "reminder before the deadline" feature (REQ-ARF-009).

### Requirement: REQ-AR-017 A lapse is recorded as an action, and applied once

**Reason:** Only recorded the lapse of REQ-AR-015 (decided-no row rou-03).
**Migration:** None needed: OpenRegister's task timeout records its own outcome on the task once the silence feature exists (REQ-ARF-005).
