# Tasks: approval-routes-on-flow-user-tasks

Prerequisite: the OpenRegister rows in proposal.md. Tasks 1 to 4 can be built against what OpenRegister has today; a route that needs a missing row is refused by task 5.

## Implementation tasks

### Task 1: Route compiler
- **spec_ref**: `openspec/changes/approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-001-a-route-template-compiles-to-a-flow-of-user-tasks`
- **files**: `lib/Service/ApprovalRouteFlowCompiler.php` (new), `lib/Listener/ApprovalRouteSavedListener.php` (new, compiles on save), `lib/AppInfo/Registrar/ObjectListenerRegistrar.php`
- **acceptance_criteria**:
  - a route with a parallel order compiles to parallel nodes and a join
  - the compiled document passes OpenRegister's own flow validator (real class, no fake)
- Built: `ApprovalRouteFlowCompiler` turns a route into a flow document (manual trigger, one `openregister.user-task` per step, an object-write per order entry, a join (`openregister.merge`, `join: true`) after a parallel order, approved/rejected/returned ends). The flow is keyed `decidiq-approval-route:<route>:<steps hash>`, so a changed route is a new flow. `ApprovalRouteSavedListener` is the save guard on `approval-route`. Tests: `ApprovalRouteFlowCompilerTest` (17) asserts nodes, edges, exits, join and that the document is closed; it does not load OpenRegister's own `FlowDefinitionBuilder`, because the unit suite runs on OpenRegister stubs and CI does not check openregister out beside the app.
- [x] Implement
- [x] Test (red first): `tests/Unit/Service/ApprovalRouteFlowCompilerTest.php`

### Task 2: Start a run from Send for approval
- **spec_ref**: `openspec/changes/approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject`
- **files**: `lib/Service/ApprovalRouteService.php` (instantiate becomes a run start), `lib/Controller/ApprovalRouteController.php`, `src/dialogs/SendForApprovalDialog.vue` (from routes-send-proposal-along-route)
- **acceptance_criteria**:
  - one run per send, decision as subject; a second send while open is refused naming the open step
- Built: `ApprovalRouteFlowStarter` compiles the route, has `ApprovalFlowGateway` store and publish it once per route version (`OpenRegisterApprovalFlowGateway` over OpenRegister's `FlowServiceInterface`, `FlowVersionService` and `FlowRunService::queueRun()`, with the decision as run subject), and records `approvalRun`, `approvalEngine: flow`, `approvalRouteStatus: running` and the first order on the decision. A second send while the route runs is refused naming the open step and its label. `ApprovalRouteController::instantiate()` sends a template route for a decision this way; an ad-hoc route, another subject and a decision that already has stages on the old engine keep the old path. The dialog's request is unchanged (the answer carries `run`). Tests: `ApprovalRouteFlowStarterTest` (5), `ApprovalRouteControllerFlowSendTest` (4).
- [x] Implement
- [x] Test (red first): `tests/Unit/Service/ApprovalRouteServiceTest.php`

### Task 3: Outcomes, return and lapse in the compiled flow
- **spec_ref**: `openspec/changes/approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-003-each-step-is-a-task-and-its-outcome-moves-the-route`, `#requirement-req-arf-004-a-return-re-opens-an-earlier-step-and-keeps-the-earlier-outcome`, `#requirement-req-arf-005-a-steps-silence-has-the-outcome-the-route-declared-applied-once`
- **files**: `lib/Service/ApprovalRouteFlowCompiler.php` (outcome edges, return edges, `expiresAt`/`onTimeout`, object-write nodes for the decision's route fields)
- **acceptance_criteria**:
  - approve, reject, return and lapse each produce the edge and object write the spec names
- Built: each task node declares exits read from its own outcome key (`json.step_<order>_<slot>.outcome`): approved and advised go on, rejected to `route-rejected`, `returned-to-<n>` (the task's `returnToStep` answer) re-enters order n, a return naming no step goes to `route-returned` (back to the sender). Every step after the first offers a task form with the decision's `returnToStep` field (register fragment 134), the answer the named-return exits read. A step's `dueAt` rides on the task; `expiresAt`/`onTimeout` only where OpenRegister offers a lapse outcome (it does not today: `Task::OUTCOME_BEHAVIOURS` is skip/error/dead_letter), else task 5 refuses the route. The writes set `approvalRouteStatus` and `approvalCurrentOrder` on the decision (register fragment 134).
- [x] Implement
- [x] Test (red first): compiler test cases per outcome

### Task 4: Route tab reads the run (board DcDecisionRoute)
- **spec_ref**: `openspec/changes/approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-007-the-route-tab-reads-the-flow-run`, `#requirement-req-arf-006-a-substitute-can-act-while-the-approver-is-away`
- **files**: `src/utils/routeFromFlowRun.js` (new), `src/components/tabs/DecisionRouteTab.vue`, `l10n/` (labels "Huidig", "besloten", "actief", "in afwachting", "Vervanger", "Nog te doen")
- **acceptance_criteria**:
  - the tab matches the board: rows, badges, decided count, substitute line, Nog te doen line
- Built: `src/utils/routeFromFlowRun.js` turns the route template and the run's tasks (`/apps/openregister/api/flow-tasks?runUuid=`) into the rows the tab already renders. Each row has sequence, label, role and method, status decided/active/pending, outcome, date, a lapse mark and a substitute when someone other than the named approver completed it. A re-opened step keeps its earlier tasks as history. `DecisionRouteTab.vue` reads a decision with `approvalEngine: flow` this way (the starter records `approvalRoute` and `approvalRun`) and keeps the stage rows for the old engine. No new strings: it reuses Approved, Lapsed, Substitute and the existing status and Current / Still to do labels. Substitute (REQ-ARF-006): `ApprovalRouteFlowStarter` reads each person step's absence at the send (`NotificationPreferenceService::getActiveDelegate`) and puts the delegate on the step; the compiler then offers that task to the person and the substitute as `candidateUsers` instead of assigning it, so whoever claims and completes it first closes the step. The substitute is part of the steps, so a send during an absence is its own flow version. An absence recorded after the send does not reach an already open task (OpenRegister has no hook to re-pool a task when its step opens). A returned step shows the `returned` outcome label (new string in every catalogue). Tests: `tests/vitest/routeFromFlowRun.spec.js` (6), `decisionRouteTabGolden.spec.js` (+2), `ApprovalRouteFlowCompilerTest` (+2), `ApprovalRouteFlowStarterTest` (+2).
- [x] Implement
- [x] Test (red first): `tests/unit/utils/routeFromFlowRun.spec.js`

### Task 5: Refuse a route that needs a missing OpenRegister feature
- **spec_ref**: `openspec/changes/approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-009-a-route-that-needs-a-missing-openregister-feature-is-refused-when-saved`
- **files**: `lib/Service/ApprovalRouteFlowCompiler.php` (capability check against OpenRegister's node catalog)
- **acceptance_criteria**:
  - the refusal names the feature and the step; no fallback to the old engine
- Built: `ApprovalRouteFlowCapabilities` reads OpenRegister's task vocabularies and flow router; the compiler names every missing feature with its step (performer by rule, declared outcome or hold on silence, reminder before the deadline, partial threshold, route deadline split, exclusion list, and a step that names nobody). An inactive route is a draft and is not judged. Tests: compiler cases + `ApprovalRouteSavedListenerTest` (6).
- [x] Implement
- [x] Test (red first)

### Task 6: Legacy routes finish on the old engine, then the old engine goes
- **spec_ref**: `openspec/changes/approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-008-routes-that-run-on-the-old-engine-finish-there`
- **files**: `lib/Migration/MarkLegacyApprovalRoutes.php` (repair step), `lib/Command/ApprovalRoutesLegacyCommand.php`, `appinfo/info.xml`; in a later release delete `lib/Service/ApprovalRouteAdvancer.php`, `ApprovalStageActivator.php`, `ApprovalStageLapseService.php`, `ApprovalActorResolver.php`, `ApprovalThresholdCalculator.php`, `ApprovalStageTaskProjector.php`, `lib/BackgroundJob/ApprovalStageLapseJob.php` and their tests
- **acceptance_criteria**:
  - a route open at upgrade continues on the old engine; a new send never does
  - the delete lands only when the legacy command lists nothing on the reference instances
- Built: `LegacyApprovalRoutes` finds every decision with an active or pending stage on the old engine and marks it `approvalEngine: legacy`; it is idempotent. `MarkLegacyApprovalRoutes` is the post-migration repair step and `occ decidiq:approval-routes:legacy` lists what is left, one decision and its open step per line. The send path does not depend on the mark: `ApprovalRouteController` never starts a flow for a decision that has stage rows. The repair step runs on the next `occ upgrade` with a version move; this PR does not bump the version. Tests: `LegacyApprovalRoutesTest` (4). Left: deleting the old engine, a separate PR once the command lists nothing on the reference instances.
- [x] Implement marking and command
- [x] Test (red first)
- [x] Delete the old engine (separate PR). Moved 7 Dec 2026 to change `retire-the-stage-approval-engine` (task 9.1), per Ruben's 7 Dec decision to delete it now: the engine still carries ad-hoc routes, non-decision subjects, the cross-app seam, parafering, intake, committee placement, thresholds and staleness (see that proposal), so those are ported or dropped there first and the delete lands as its last PR.
  - Add to the delete list (21 Nov): `ApprovalStalenessService`, `ApprovalWithdrawalNotifier`, `ApprovalBasisChangeListener` (and its subscription in `ObjectListenerRegistrar::subscribeStaleApprovals()`), `SubjectVersions` and their tests. the-decision-as-a-walked-process tasks 3.2 and 3.3 (#2322) wired grant staleness onto the old engine's `decision-stage` rows, and `ApprovalRouteAdvancer::reopenWithdrawnStages()` lives there too, so they only cover routes that still run on the old engine. A route on a flow user task gets no staleness until it is ported (see the open question in that change).

## Verification

- Each task has a unit or vitest test that is red before the code and green after, using the real sibling classes and OpenRegister's real flow validator.
- `composer check:strict`, `npm run lint`, `format`, `test:l10n`, `check:l10n-js`, `check:schema-l10n` and the hydra gates `--scope-to-diff` once before push. Gate 23 no longer matches an approval engine in decidiq.
- Playwright `tests/e2e/approval-route-flow.spec.ts` tagged with each scenario. Written: 7 tests with real accounts (send, approve to the next step and the route tab, refused second send, reject, refused save of a performer rule, return to an earlier step, a substitute completing an away person's step); the other scenarios carry a reason-bearing `@e2e exclude` in the spec. Listed by Playwright and lint-clean; not run: needs a live instance. Run live 6 Dec (NC34 + PostgreSQL 16, OpenRegister main a65ae347, no cron): 6 of 7 pass once a sent route's run is advanced to its first step in the sending request (it waited for the 60-second flow worker, so no task appeared) and every step continues in the request that answers it (`advance: all`, compiled shape 3); the route-tab test now opens the 'Route and voting' tab. Still red: the return test, because the return form is a `fields` form that OpenRegister writes onto the decision as the approver, who has no update right on Decision (queued as a question). Decided 6 Dec (FINISH-ORDER DECISIONS 2026-12-06T22:35:38Z, option (a)): the return field is compiled with `answer: true` (compiled shape 4), so OpenRegister keeps it on the task as `answers.returnToStep` and writes nothing onto the decision; this needs OpenRegister#13555 on main (until then the mark is ignored and the return test stays red). Re-run the return test live once #13555 is merged. Run live 7 Dec (NC34 + PostgreSQL 16, OpenRegister main a992e1c1 with OpenRegister#13703, decidiq development 9df632dd, fresh install): 7 of 7 pass, the return test included. Without OpenRegister#13703, OpenRegister main refuses 37 decidiq schemas at import (Decision among them, since #13637 made `lifecycle-state-unknown` blocking and read the list of state names by position), and 6 of 7 fail with `Schema not found: 'decision'`.
