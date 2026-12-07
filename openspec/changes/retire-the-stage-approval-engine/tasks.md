# Tasks: retire-the-stage-approval-engine

Decision: Ruben, 7 Dec 2026 (FINISH-ORDER DECISIONS, coordinator 08:34:58Z), delete the old approval engine now. Each port task below has a unit test that is red before and green after, against the real sibling classes; the delete (task 9) lands last, in its own PR.

## 1. Every send compiles

- [x] 1.1 `ApprovalRouteController::runsAsFlow()` returns true for every route and subject; an ad-hoc route (`origin: adhoc`) compiles with each nominated person assigned on their step's task (`ApprovalNomination` feeds the compiler, not `heldRouteFrom`). **Acceptance:** a test sends an ad-hoc route for a decision and for an agenda item and asserts one run each and no `approval-stage` row.
  - Built (#2813): `ApprovalRouteFlowStarter::send()` runs any route on any subject (acceptance test at the starter, `ApprovalRouteFlowStarterSendTest`). Not yet switched on in the controller (`sendsAsFlow()`): the approval-chain leaf and the clearance answer read stage rows and the route tab finds a run through `approvalRoute`, so ad-hoc routes and non-decision subjects stay on the old engine until 5.2 and 7.1 read the run; then `sendsAsFlow()` becomes `flows !== null` and this box closes.
  - Done after 5.2 (#2818) and 7.1 (#2819, #2820): `sendsAsFlow()` is `flows !== null`; `ApprovalRouteControllerFlowSendTest::testAnAdhocRouteOnADecisionAndOnAnAgendaItemEachStartOneRun` is the acceptance at the controller. The leaf now names the host register on a send and a steps read. Live 7 Dec (NC 34.0.6 + PostgreSQL 16, OR main): an ad-hoc route on a decision and on an agenda item each started one run and wrote 0 `decision-stage` rows; the agenda item's assignee completed the step task and the clearance answer turned `cleared: true`.
- [x] 1.2 `ApprovalRouteFlowCompiler` writes route fields only where the run subject's schema declares them; a subject without them gets none. **Acceptance:** compiler test with an agenda-item subject.

## 2. The cross-app seam on the flow

- [x] 2.1 `ApprovalRouteCommandService` hold/start/record (REQ-ARE-002..004) go through `ApprovalRouteFlowStarter` and OpenRegister task actions; the command and answer shapes stay. **Acceptance:** the existing seam tests pass unchanged against the flow path.
  - Built: with the flow starter wired (production), `holdRoute()` with a subject sends the stored route as one run (a re-run while its run is open starts nothing; `stageCount` is the route's step count), `recordAction()` completes the actor's open step task through `ApprovalFlowGateway::completeTask()` (`endorsed` completes as `approved`, `returnToStep` is the task answer, `completed` once no step of that run is open), and `finalOutcomeOf()` reads the newest run. The seam's named-actor rule stays: somebody the step neither assigns nor lists as a candidate user is refused before OpenRegister is asked (OpenRegister alone would let an administrator complete anybody's task); a step for a group or role is OpenRegister's to decide. Signing under a mandate is refused on a flow step until 3.2. The conclusion is announced by the run's end (2.2). The existing seam tests (`ApprovalRouteCommandServiceTest`, 12) pass unchanged; `ApprovalRouteCommandOnFlowTest` (7) covers the flow path. Live 7 Dec through the real events: `ApprovalRouteRequestedEvent` held the route and started one run (dispatched twice: still one run); `ApprovalActionRequestedEvent` by `admin` was refused (`admin is not the person this step waits on.`), by `other` refused by OpenRegister, by `lid` recorded and completed; one `ApprovalRouteConcludedEvent` (approved, lid, the route's reference).
- [x] 2.2 `ApprovalRouteConcludedEvent` is raised once from the run's end (approved, rejected, returned, ended-at-intake) (REQ-ARE-006, REQ-PRR-005).
  - Built: `ApprovalRunEndedListener` on OpenRegister's `FlowRunTerminalEvent` (registered with the flow nodes, only when OpenRegister has the event) hands the run to `ApprovalRouteConclusionAnnouncer::announceRunEnded()`, which reads the run's subject (`ApprovalFlowGateway::approvalRunSubject()`), takes the outcome of the run's last concluded step (`niet-ontvankelijk` is `ended-at-intake`), the run's steps as the action trail, and the route's producer and reference. OpenRegister may dispatch the terminal event more than once per run, so a per-run app-config marker makes the announcement once-only. A route on a flow has no stage rows, so `announceIfConcluded()` stays silent for it. Live 7 Dec: a dossiq-sourced route sent on a decision, its task completed by the assignee: one event, `approved`, actor `lid`, correlation id the route's external reference, clearance `cleared: true` (before the marker the same run announced twice).

## 3. Parafering on tasks

- [x] 3.1 The completing verb per stage type (REQ-PRR-001) is the task form's outcome set; the signer on turn completes without an update right on the subject (REQ-PRR-007).
  - Built: a step's task offers its stage type's granting verb (`advised`, `endorsed`, `approved`) with `rejected` and `returned` (`ApprovalRouteFlowCompiler::grantingOutcomeOf()`, compiled shape 6, so new sends compile fresh flows); all three granting verbs take the onward exit. OpenRegister requires a comment on `rejected`/`returned`. OpenRegister records the offered outcomes for its inbox but does not refuse another one through its API, so the seam refuses a verb the step does not offer and an advice without its text before anything is written, and the leaf completes with the step's own granting verb (`grantingOutcome()`). Live 7 Dec: an endorsement step's task offered `endorsed, rejected, returned`; `lid`, refused a direct update of the decision (403), completed it and the run wrote `approvalRouteStatus: approved` on the decision (REQ-PRR-007). Follow-up for OpenRegister (coordinator queue): refuse a completion outcome a task does not offer.
- [ ] 3.2 A mandated delegate is a candidate on the signing task, the same way the substitute is (REQ-PRR-002, REQ-RAS-002, REQ-ARF-006).

## 4. Intake and committee steps

- [x] 4.1 An intake step compiles to a user task with `ontvankelijk`/`niet-ontvankelijk` and a `ground` answer; `niet-ontvankelijk` ends the run `ended-at-intake` and the verdict is written on the subject (REQ-DWP-004).
- [ ] 4.2 A committee step places the subject on its body's agenda when the step's task opens (decision-as-a-walked-process, committee step).

## 5. Thresholds and open approvals

- [x] 5.1 A full threshold (all of a parallel order) is the join; a partial threshold stays refused at save until OpenRegister offers it (`ApprovalRouteFlowCapabilities::PARTIAL_THRESHOLD`). Spec delta on REQ-DWP-002 says so.
- [x] 5.2 `OpenApprovalGuard` reads open approvals from the run's open tasks instead of active stages.
  - Built: `ApprovalFlowGateway::openRouteTasksOn()` reads the subject's open tasks raised by `decidiq-approval-route:` runs (mappers, not the caller-scoped flow service, so a flow hidden from the asker cannot clear a subject); `OpenApprovalGuard::routesFromOpenTasks()` shapes each run's open `step-<order>-<slot>` tasks as the route's live stages; `ApprovalRouteService::routesWithStagesFor()` adds them, so the clearance endpoint, the agenda clearance guard and the conclusion announcer all read the run (REQ-AR-014). Tests: `ApprovalClearanceFromRunTasksTest`, `OpenRegisterApprovalFlowGatewayTest`. Live 7 Dec (NC 34.0.6 + PostgreSQL 16, OR main 0618e49c): a template route sent on a decision answers `cleared: false, waiting on admin` while its run's step task is open, and `cleared: true` once the task is completed with `approved`.

## 6. Dropped on purpose (spec deltas)

- [x] 6.1 REQ-DWP-003 (grant goes stale when its basis changes) is removed from `decision-as-a-walked-process`; `approvalBasis` stays on the schema as unused history.
- [x] 6.2 approval-routes REQ-AR-012/013 (approver found from the organisation, decided-no row rou-02) and REQ-AR-015..017 (declared meaning of silence, decided-no row rou-03, decided 28 Sep 2026) are removed; REQ-AR-014 (an unconcluded required route blocks clearance) stays and is met by 5.2.

## 7. Route tab and integrations

- [x] 7.1 `DecisionRouteTab.vue`, `approvalChainLink.js` and `decisionCard.js` read the run only; a decision that still has stage rows shows them read-only as history.
  - Built: the three surfaces read `GET /api/approval-routes/steps` first. With a run, the newest run's steps are the rows and every concluded step (earlier attempts, earlier sends) and every recorded stage action stay as history; stage rows are not drawn. Acting on a run step completes its OpenRegister task (`completeStepTask`); a run step offers no mandate signing (task 3.2). A subject with no run still reads its stage rows until 1.1 moves every send onto the flow. The route tab no longer reads OpenRegister's task inbox, which showed a member only their own tasks: live 7 Dec, a member who is not the step's assignee saw an empty route; through the steps endpoint the tab shows `1 of 1 stage decided, Approved`.
  - Server half built: `GET /api/approval-routes/steps?subject=&subjectSchema=` answers a subject's route steps from its approval runs' tasks (open and finished, the task to complete, the outcome), after the same reachability check as the clearance question. The three surfaces move onto it next.

## 8. Docs

- [ ] 8.1 `docs/Features/approval-routes.md` describes the flow engine only.

## 9. Delete the old engine (own PR, after 1-7)

- [ ] 9.1 Delete `ApprovalRouteAdvancer`, `ApprovalStageActivator`, `ApprovalStageLapseService` (+ interface, `ContractBindings` row), `ApprovalStageLapseJob` (+ `appinfo/info.xml`), `ApprovalActorResolver`, `ActorResolution`, `StageLapsePolicy`, `ApprovalThresholdCalculator`, `StepThresholdSettler`, `StepThresholdRecomputer`, `ApprovalStageTaskProjector` (+ interface), `ApprovalTaskDecisionListener`, `ApprovalStalenessService`, `ApprovalWithdrawalNotifier`, `ApprovalBasisChangeListener` (+ `ObjectListenerRegistrar::subscribeStaleApprovals()`), `ApprovalBasisWatcher`, `SubjectVersions`, `LegacyApprovalRoutes`, `MarkLegacyApprovalRoutes`, `ApprovalRoutesLegacyCommand` and their tests; `ApprovalRouteService` keeps only what the flow path calls. **Acceptance:** `composer check:strict` green, hydra gate 23 no longer matches an approval engine in decidiq, Playwright `approval-route-flow.spec.ts` 7/7 live.
