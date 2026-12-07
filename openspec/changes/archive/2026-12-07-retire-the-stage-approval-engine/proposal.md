---
kind: code
depends_on: []
---

# Proposal: retire-the-stage-approval-engine

## Summary

Move every route that still runs on decidiq's own stage engine onto OpenRegister flow user tasks, then delete that engine in one PR. This is the last task of `approval-routes-on-flow-user-tasks` (archived 2026-12-07) ("Delete the old engine, separate PR"), split out because the engine is not only the legacy path for decisions: six specs and the cross-app seam still run on it.

## Why

Ruben, 7 December 2026 (FINISH-ORDER DECISIONS, coordinator 08:34:58Z): "DELETE the old approval engine NOW, in its own PR." That answers the open question the task waited on (port grant staleness to flow user tasks, or let it go) and drops the wait for `occ decidiq:approval-routes:legacy` to list nothing on the reference instances.

A literal delete of the files listed in `approval-routes-on-flow-user-tasks` task 6 does not compile and removes behaviour other specs require. `ApprovalRouteFlowStarter` reads absences through `ApprovalStageActivator`; `ApprovalRouteController::runsAsFlow()` sends only a template route for a decision as a flow, so an ad-hoc route and any other subject (an agenda item, a motion, a cross-app subject) still instantiate stages. The engine is the only implementation of:

| Behaviour | Spec | Engine classes |
|---|---|---|
| Ad-hoc route held from the people the requester names | approval-routes (REQ-AR-008, nomination), decision-route | `ApprovalRouteService::heldRouteFrom/holdFor`, `ApprovalNomination` |
| Routes on subjects other than a decision, and the cross-app seam (hold, start, record, conclusion event) | approval-route-events REQ-ARE-002..006 | `ApprovalRouteCommandService`, `ApprovalRouteConclusionAnnouncer`, `RouteStagesRun` |
| Signing turn, completing verb per stage type, mandated delegate signs | parafering-route-runtime REQ-PRR-001..007, decision-route REQ-RAS-002 | `ApprovalStageGuard`, `ApprovalStageTaskProjector`, `ApprovalTaskDecisionListener` |
| Step threshold and its recompute | decision-as-a-walked-process REQ-DWP-002 | `ApprovalThresholdCalculator`, `StepThresholdSettler`, `StepThresholdRecomputer` |
| Grant goes stale when its basis changes | decision-as-a-walked-process REQ-DWP-003 | `ApprovalBasisWatcher`, `ApprovalStalenessService`, `ApprovalWithdrawalNotifier`, `ApprovalBasisChangeListener`, `SubjectVersions` |
| Intake ends with an admissibility verdict | decision-as-a-walked-process REQ-DWP-004 | `AdmissibilityVerdictService`, `IntakeVerdictRecorder` |
| Committee step places the subject on the body's agenda | decision-as-a-walked-process (committee step) | `CommitteeAgendaPlacement` |
| An awaited approval blocks and names itself | decision-as-a-walked-process (open approval) | `OpenApprovalGuard` |
| Silence, lapse, hold, reminder, performer by rule | approval-routes REQ-AR-012..017 | `ApprovalStageLapseService`, `ApprovalStageLapseJob`, `StageLapsePolicy`, `ApprovalActorResolver`, `ActorResolution` |

Deleting the engine first would silently end each of these. So each row is either ported onto the flow (decidiq compiler, OpenRegister task actions) or dropped on purpose with its spec delta, and the delete lands last.

## What changes

1. Every send compiles: `runsAsFlow()` loses its decision-only and template-only conditions. An ad-hoc route compiles with the named people assigned on their tasks; a subject of any schema is the run subject, and the compiled object writes touch only route fields the subject's schema declares.
2. The cross-app seam (REQ-ARE-002..006) starts, holds and records through the flow starter and OpenRegister's task actions; `ApprovalRouteConcludedEvent` is raised from the run's end node.
3. Parafering runs on tasks: the completing verb is the task form's outcome set, the mandated delegate is a candidate on the task (same as the substitute, REQ-ARF-006).
4. Intake and committee steps compile to their own nodes (an intake user task whose `niet-ontvankelijk` exit ends the run `ended-at-intake`; a committee step places the agenda item when its task opens).
5. What OpenRegister cannot do yet (partial threshold, declared outcome on silence, hold, reminder, performer by rule, exclusion list: `ApprovalRouteFlowCapabilities`) stays refused at save (REQ-ARF-009). The ones that are decided-no rows (rou-02 approver from the organisation, rou-03 declared meaning of silence) are dropped from the specs here.
6. Grant staleness (REQ-DWP-003) is dropped: a route on a flow has no grant to withdraw once its task is completed, and Ruben's 7 December decision did not ask for a port. The spec delta removes the requirement.
7. Decisions still on stages are not restarted: the delete PR leaves the `approval-stage` and `approval-action` rows readable as history and the route tab shows them read-only.
8. The delete: the engine classes above, `ApprovalStageLapseJob` in `appinfo/info.xml`, the stale-approval subscription in `ObjectListenerRegistrar`, `LegacyApprovalRoutes` with its repair step and command, and their tests.

## Out of scope

- Building the OpenRegister features in `ApprovalRouteFlowCapabilities`; a route that needs one stays refused.
- Removing the `approval-stage`/`approval-action` schemas; they stay as history.
- dossiq's parafeerroutes (they follow this change).

## Impact on other apps

The cross-app seam (`approval-route-events`) keeps its command and event shapes, so callers do not change. A caller that relied on threshold, silence or performer-by-rule behaviour gets a refusal at route save naming the missing feature instead of a silently different route.

## Risks

- A decision that is half-way on the old engine stops advancing when the delete lands. Accepted by the 7 December decision; the stage rows stay readable.
- Error texts on the seam change to OpenRegister's task API texts.
