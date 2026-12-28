# approval-routes Specification

## Purpose
Approval routes along a subject: a reusable route template, the actions recorded
along it, and a clearance answer a consumer can gate closure on. Every route runs
as an OpenRegister flow of user tasks (approval-routes-on-flow-user-tasks); the
stage engine that once ran them was deleted on 7 December 2026
(retire-the-stage-approval-engine), and with it the step that named a rule and
the step that declared what its silence meant (decided-no rows rou-02, rou-03).

**Standards**: Awb (Dutch administrative law) sign-off practice, Schema.org
`Action`, Schema.org `Person` and `Organization` as the semantic types a rule
resolves against.

## Requirements

### Requirement: REQ-AR-014 A subject with an unconcluded required route is not cleared

The system SHALL answer, for any subject, whether every route on it that is
marked `required` has concluded. The answer SHALL carry the route, the stage
that is waiting and the person it is waiting on, so a consumer can say why it
refuses rather than only that it refuses.

`ApprovalRoute` SHALL carry `required` (default `true`). The answer SHALL be
readable over decidiq's own controller and SHALL be carried on
`ApprovalRouteConcludedEvent` for a consumer that projects it.

A consumer that cannot reach decidiq SHALL treat the subject as not cleared
(ADR-041, fail closed). Absence of an engine is not an approval.

#### Scenario: A waiting route blocks clearance and says who it waits on

- GIVEN a subject with one required route active on step two
- WHEN the clearance answer is read
- THEN it reads not cleared, naming the route, stage two and its actor
- @e2e exclude service path; covered by PHPUnit

#### Scenario: A concluded route clears the subject

- GIVEN a subject whose only required route has concluded
- WHEN the clearance answer is read
- THEN it reads cleared
- @e2e exclude service path; covered by PHPUnit

#### Scenario: A route marked not required never blocks

- GIVEN a subject with one active route carrying `required: false`
- WHEN the clearance answer is read
- THEN it reads cleared
- @e2e exclude service path; covered by PHPUnit

### Requirement: REQ-AR-001 ApprovalRoute is a reusable template

The system SHALL define an `ApprovalRoute` schema (slug `approval-route`) carrying `name` (required), `subjectType`, `isDefault`, `description`, and `steps` (required) — an ordered array of `{order, stageType, actorType, actor, mandatory, label}`.

A route SHALL be independent of any one subject. It describes a sequence to be travelled, not a sequence being travelled; the travelling instance is `DecisionStage`.

`steps[].mandatory` SHALL default to `true`. A step whose skippability is unstated is required — the safe reading, since the alternative silently permits skipping every step nobody thought about.

#### Scenario: One template, many subjects

@e2e exclude since the stage engine was deleted (retire-the-stage-approval-engine) a route runs as an OpenRegister flow of user tasks, not as stages with sequences and an active or pending state; proven in part by tests/Unit/Service/ApprovalRouteFlowStarterTest.php (testSendingStartsExactlyOneRunWithTheDecisionAsSubject, testAnAgendaItemIsTheRunsSubjectAndGetsNoWrite, testAnotherAppsSubjectRunsInItsOwnRegister: each send starts its own run for its own subject) (phpunit); no test asserts the route object is unchanged by the runs


- GIVEN an `ApprovalRoute` with three steps
- WHEN it is instantiated against two different subjects
- THEN each subject gets its own stages
- AND the route object is unchanged by either

#### Scenario: A route without steps is rejected

@e2e exclude a schema validation refusal, no screen; proven by tests/Unit/Settings/ApprovalRouteProvenanceRegisterTest.php (testARouteWithoutStepsOrNameIsRefused: the merged approval-route schema refuses the seeded route without steps or without name) (phpunit)

- GIVEN a create omitting `steps` or `name`
- WHEN it is saved
- THEN OpenRegister schema validation rejects it

### Requirement: REQ-AR-002 ApprovalAction is append-only

The system SHALL define an `ApprovalAction` schema (slug `approval-action`) carrying `subject` (required), `subjectSchema`, `step` (required integer), `actor` (required), `actorType` (`user` | `delegate`), `onBehalfOf`, `mandate`, `action` (required — `approved` | `returned` | `advised` | `skipped` | `endorsed`), `comment`, `advice`, and `recordedAt`.

Recording an action SHALL create a NEW object. An action SHALL NOT overwrite a previous one, and the engine SHALL NOT delete actions when a route is returned to an earlier step.

This is the difference between a stage and a trail. A `DecisionStage` holds where a route IS; the actions hold what happened, including the attempts a return undid. Collapsing them loses precisely the history that makes a sign-off auditable.

#### Scenario: A return preserves what came before

@e2e exclude since the stage engine was deleted (retire-the-stage-approval-engine) a route runs as an OpenRegister flow of user tasks, not as stages with sequences and an active or pending state; the actions are rows of the run and no test asserts that a return and a second approval stay as separate rows


- GIVEN a route where step 2 was approved and step 3 returned it to step 2
- WHEN the actions for that subject are read
- THEN the step-2 approval AND the step-3 return are both present
- AND a subsequent step-2 approval is a third row, not an edit of the first

#### Scenario: A delegate's action records the principal

- GIVEN an actor acting under mandate for another
- WHEN the action is recorded with `actorType: delegate`, `onBehalfOf` and `mandate`
- THEN all three are stored on the action

@e2e exclude server-side route state; proven by tests/Unit/Service/ApprovalRouteCommandOnFlowTest.php (testAMandatedDelegateSignsForThePersonTheStepWaitsOn: the delegate, the mandate and the person the step waits on travel with the completion) (phpunit)

### Requirement: REQ-AR-003 DecisionStage gains sign-off vocabulary

The system SHALL extend `DecisionStage` additively: `stageType` gains `endorsement`; `outcome` gains `approved`, `endorsed`, `returned` and `skipped`; and a `mandatory` boolean (default `true`) is added.

Every existing value SHALL keep its meaning, and `required` SHALL be unchanged, so no stored stage becomes invalid.

`mandatory` on the stage records what the template said at instantiation. Reading it from the route at decision time would give a different answer whenever the template changed after a subject started travelling it.

#### Scenario: An in-flight route is unaffected by a template edit

@e2e exclude since the stage engine was deleted (retire-the-stage-approval-engine) a route runs as an OpenRegister flow of user tasks, not as stages with sequences and an active or pending state; proven in part by tests/Unit/Service/ApprovalRouteFlowCompilerTest.php (testTheShapeThatContinuesInTheRequestIsANewVersion: a changed shape is a new version) (phpunit); no test edits a template under a running subject


- GIVEN a subject part-way through a route
- WHEN the template's step is later made optional
- THEN the already-instantiated stage keeps the value it was created with

### Requirement: REQ-AR-004 A route is instantiated into stages

The system SHALL provide `ApprovalRouteService::instantiate()`, which materialises a route's steps as `DecisionStage` rows for a subject, in `order`, and marks the FIRST stage `active` with the rest `pending`.

Instantiating a route twice for the same subject SHALL NOT produce a second set of stages.

#### Scenario: The first step is live immediately

@e2e exclude since the stage engine was deleted (retire-the-stage-approval-engine) a route runs as an OpenRegister flow of user tasks, not as stages with sequences and an active or pending state; proven in part by tests/Unit/Service/ApprovalRouteFlowCompilerTest.php (testAFourStepRouteCompilesToFourUserTasksInOrder: a four step route compiles to four user tasks in order) (phpunit); no test reads the first task as the only open one


- GIVEN a route with three steps
- WHEN it is instantiated for a subject
- THEN three stages exist, with sequences 1..3
- AND stage 1 is `active` and stages 2 and 3 are `pending`

#### Scenario: Instantiation is idempotent

@e2e exclude server-side route state; proven by tests/Unit/Service/ApprovalRouteCommandOnFlowTest.php (testAReRunWhileTheRunIsOpenStartsNothing: a re-run while the run is open sends nothing and answers the existing stages) (phpunit)

- GIVEN a subject that already has stages from this route
- WHEN instantiate is called again
- THEN no additional stages are created


### Requirement: REQ-AR-005 Recording an action advances the route

The system SHALL provide `ApprovalRouteService::record()`, which appends an `ApprovalAction`, applies it to the subject's ACTIVE stage, and advances.

- `approved`, `endorsed`, `advised` and `skipped` SHALL set the active stage `decided` (or `skipped`) with the matching `outcome`, and set the next `pending` stage `active`.
- When no later stage remains, the route SHALL be complete and no stage SHALL be left `active`.
- A `skipped` action SHALL be refused when the active stage is `mandatory`.

#### Scenario: The route moves one step

@e2e exclude since the stage engine was deleted (retire-the-stage-approval-engine) a route runs as an OpenRegister flow of user tasks, not as stages with sequences and an active or pending state; proven by tests/Unit/Service/ApprovalRouteCommandOnFlowTest.php (testAnActionCompletesTheActorsStepTask, testTheLastStepCompletesTheRouteAndNamesItsOutcome: an action completes the actor's task and the last one concludes the route) (phpunit)


- GIVEN a subject on step 1 of three
- WHEN an `approved` action is recorded
- THEN stage 1 is `decided` with outcome `approved`
- AND stage 2 is `active`

#### Scenario: The last step completes the route

@e2e exclude server-side route state; proven by tests/Unit/Service/ApprovalRouteCommandOnFlowTest.php (testTheLastStepCompletesTheRouteAndNamesItsOutcome) (phpunit)

- GIVEN a subject on the final step
- WHEN it is approved
- THEN that stage is `decided`
- AND no stage is `active`

#### Scenario: A mandatory step cannot be skipped

@e2e exclude since the stage engine was deleted (retire-the-stage-approval-engine) a route runs as an OpenRegister flow of user tasks, not as stages with sequences and an active or pending state; a verb a step does not offer is refused, proven in part by tests/Unit/Service/ApprovalRouteCommandOnFlowTest.php (testAVerbTheStepDoesNotOfferIsRefused) and tests/Unit/Service/ApprovalRouteRefusalsTest.php (testOfStepRefusesUnofferedStepFeatures) (phpunit); no test names a mandatory flag


- GIVEN an active stage with `mandatory: true`
- WHEN a `skipped` action is recorded
- THEN it is refused
- AND the stage is unchanged

### Requirement: REQ-AR-006 A return re-opens an earlier step

The system SHALL support a `returned` action naming an earlier step. Recording it SHALL set that earlier stage `active` and EVERY stage after it back to `pending`, discarding their outcomes.

This is the behaviour no existing `DecisionStage.outcome` expresses: `rejected` and `deferred` both end a stage, and neither reopens one.

A `returned` action naming a step at or after the active one SHALL be refused.

#### Scenario: A return rewinds the route

@e2e exclude since the stage engine was deleted (retire-the-stage-approval-engine) a route runs as an OpenRegister flow of user tasks, not as stages with sequences and an active or pending state; proven in part by tests/Unit/Service/ApprovalRouteFlowCompilerTest.php (testAReturnReopensTheStepTheApproverNames: a return reopens the step the approver names) (phpunit)


- GIVEN a subject on step 3, with steps 1 and 2 decided
- WHEN a `returned` action naming step 2 is recorded
- THEN stage 2 is `active` again with no outcome
- AND stage 3 is `pending`
- AND stage 1 keeps its outcome

#### Scenario: A return cannot go forwards

@e2e exclude since the stage engine was deleted (retire-the-stage-approval-engine) a route runs as an OpenRegister flow of user tasks, not as stages with sequences and an active or pending state; proven in part by tests/Unit/Service/ApprovalRouteFlowCompilerTest.php (testALaterStepsTaskAsksWhichStepToReturnTo, testTheFirstStepReturnsOnlyToTheSender: a step offers only returns to earlier steps) (phpunit)


- GIVEN a subject on step 2
- WHEN a `returned` action naming step 3 is recorded
- THEN it is refused
- AND no stage changes

### Requirement: REQ-AR-007 The engine is fail-closed on the actor

The system SHALL refuse an action whose actor is not the one the active stage names, unless the stage names no actor at all.

The refusal SHALL be an error the caller receives. It SHALL NOT be recorded as an action, and SHALL NOT advance the route.

A guard that returns a value the caller may ignore is not a guard. This engine's whole purpose is that a sign-off route is only meaningful if the sequence is enforced.

#### Scenario: The wrong actor is refused

@e2e exclude server-side route state; proven by tests/Unit/Service/ApprovalRouteCommandOnFlowTest.php (testSomebodyTheStepDoesNotNameIsRefused: refused, no task completed) (phpunit)

- GIVEN an active stage assigned to person A
- WHEN person B records an approval
- THEN the request is refused
- AND no ApprovalAction is created and no stage changes


#### Scenario: An unassigned step accepts any actor

- GIVEN an active stage naming no person or body
- WHEN any authenticated actor approves
- THEN the action is recorded and the route advances

@e2e exclude a server-side rule with no screen; proven by tests/Unit/Service/ApprovalRouteCommandOnFlowTest.php (testAStepNamingNobodyAcceptsAnyActor: a step with no person and no candidates completes its task for any actor; mutation of the named check fails it) (phpunit)

#### Scenario: An action with no active stage is refused

@e2e exclude server-side route state; proven by tests/Unit/Service/ApprovalRouteCommandServiceCoverageTest.php (testAnActionWithNothingOpenIsRefused: a concluded run has nothing to act on and no task is completed) (phpunit)

- GIVEN a subject whose route is complete
- WHEN a further action is recorded
- THEN it is refused


### Requirement: REQ-AR-008 A route can be held from named users

`ApprovalRouteService::holdFor(subject, actors, deadline, kind)` SHALL build
a route with `origin: adhoc` and one stage per actor, in the given order,
without a stored `ApprovalRoute` template, and SHALL then follow the
instantiate path of REQ-AR-004. `HoldApprovalRouteRequestedEvent` SHALL
accept an optional ordered `actors[]` with the same effect.

#### Scenario: A clerk names three reviewers

- GIVEN a document object and three user ids
- WHEN the clerk holds a review route with those users in order
- THEN a route with three stages exists, stage one assigned to the first user
- @e2e exclude service path; covered by PHPUnit on `ApprovalRouteService::holdFor()`

### Requirement: REQ-AR-009 One deadline splits over the steps

`DecisionStage` SHALL carry `dueAt`. When a route is held with a `deadline`,
the service SHALL divide the working days until the deadline evenly over the
stages, the last stage on the deadline. The holder MAY edit a stage's
`dueAt`. A stage past `dueAt` without an action SHALL render as overdue; this
is a computed view, not a lifecycle state.

#### Scenario: Nine working days over three steps

- GIVEN a deadline nine working days from now and three stages
- WHEN the route is held
- THEN the stages carry `dueAt` on working days three, six and nine
- @e2e exclude date arithmetic; covered by PHPUnit with a fixed clock

### Requirement: REQ-AR-010 The route is a render-surface leaf

decidiq SHALL register a leaf `decidiq-approval-chain` of kind
`render-surface` on both halves under one id, with a `tab` (the timeline
with every action and reason) and a `widget` (the current step, its due date,
and for the current actor the approve and reject actions, reject requiring a
reason). Start, approve and reject SHALL run through decidiq's own service
and controller. The leaf SHALL NOT invoke any action in the consuming app
(ADR-066 decision 2).

#### Scenario: A reviewer approves from the case's documents tab

@e2e exclude the widget and its writes need a stack with dossiq placing the leaf; proven in part by tests/e2e/approval-chain-leaf.spec.ts (the leaf reaches the page under its own id; an anonymous caller cannot sign off a step) (playwright) and the action itself by tests/Unit/Service/ApprovalRouteCommandOnFlowTest.php (testAnActionCompletesTheActorsStepTask) (phpunit); no test approves in the widget


- GIVEN dossiq places `decidiq-approval-chain` on a document and the user is the current actor
- WHEN the user approves in the widget
- THEN an `ApprovalAction` is recorded, the next stage becomes current and the widget shows the next actor
- e2e: `tests/e2e/approval-chain-leaf.spec.ts`

#### Scenario: A user who is not the current actor sees no buttons

@e2e exclude the buttons are drawn by the widget, which the vitest environment cannot render; a person the step does not name is refused on the server, proven by tests/Unit/Service/ApprovalRouteCommandOnFlowTest.php (testSomebodyTheStepDoesNotNameIsRefused) (phpunit)


- GIVEN a route whose current stage belongs to someone else
- WHEN the widget renders for this user
- THEN it shows the timeline and no approve or reject action
- e2e: `tests/e2e/approval-chain-leaf.spec.ts`

### Requirement: REQ-AR-011 The decisions leaf names its tab

The `decidesk-decisions` leaf SHALL declare a `tab` with a label and icon in
both halves, keeping `mount` and `unmount` as its render pair, so a sidebar
host shows decidiq's own label instead of a fallback.

#### Scenario: The sidebar shows the decidiq label

- GIVEN a consumer sidebar hosting `decidesk-decisions`
- WHEN the sidebar renders its tabs
- THEN the tab reads the label decidiq declared, not a fallback naming decidesk
- e2e: `tests/e2e/decisions-leaf-tab.spec.ts`

### Requirement: A host MAY offer ready-made reasons on the approval chain leaf

The approval chain leaf SHALL accept a list of reason templates from its host, each with an id, a
name and a body. When the list is not empty, the leaf SHALL show a picker above the reason field,
both when the person acts themselves and when they act on someone's behalf. Picking a template
SHALL fill the reason field with its body, and the person SHALL be able to edit it before acting.
The leaf SHALL NOT read any app's template library itself.

#### Scenario: A picked template fills the reason

@e2e exclude the picker is a component the vitest environment cannot render; the offer of templates is proven by tests/vitest/approvalChainReasonTemplates.spec.js (maps what the host gave into options; drops an entry without an id or body) (vitest); no test picks one and rejects


- **GIVEN** a host passes two reason templates and the route waits on the viewer
- **WHEN** the viewer picks "Terug: de motivering ontbreekt"
- **THEN** the reason field SHALL hold that text
- **AND** rejecting SHALL record it as the reason

#### Scenario: No templates, no picker

@e2e exclude the picker is a component the vitest environment cannot render; the empty offer is proven by tests/vitest/approvalChainReasonTemplates.spec.js (is an empty offer for anything that is not a list) (vitest)


- **GIVEN** a host that passes no reason templates
- **WHEN** the leaf renders a live step
- **THEN** no template picker SHALL be shown

### Requirement: REQ-RSPR-001 A proposal is sent along a route from its page

The owner SHALL be able to start an active approval route on a decision from its page and see its progress there.

#### Scenario: sending a proposal

@e2e exclude proven in part by tests/Unit/Service/ApprovalRouteFlowStarterTest.php (testSendingStartsExactlyOneRunWithTheDecisionAsSubject: sending starts one run for the decision) (phpunit); the page showing the route with its open step is not asserted by any test

- GIVEN proposal Parkeerbeleid by Anna and an active route Wethouder then Secretaris
- WHEN Anna presses Send for approval and picks that route
- THEN the page shows the route with Wethouder as the open step

#### Scenario: not on the agenda before approval
@e2e exclude a save guard with no screen of its own; proven by tests/Unit/Listener/DecisionAgendaClearanceGuardTest.php (testPlacingAProposalWithAnOpenStepIsRefusedNamingTheStep: placing Parkeerbeleid on an agenda item while its route is open stops the save with a message naming the open step) (phpunit)
- GIVEN the route of Parkeerbeleid has an open step
- WHEN the griffier adds it to a meeting agenda
- THEN it is refused with a message naming the open step

### Requirement: REQ-ARF-001 A route template compiles to a flow of user tasks

The system SHALL compile an `ApprovalRoute` into an OpenRegister flow definition with one `openregister.user-task` node per step, a manual trigger, and outcome edges. Steps that share an order MUST become parallel branches that join before the next order. The compiled flow MUST be stored through OpenRegister's flow API, keyed on the route and its version.

#### Scenario: a four-step route compiles

@e2e exclude the compiled flow is a document with no screen of its own; proven by tests/Unit/Service/ApprovalRouteFlowCompilerTest.php (testAFourStepRouteCompilesToFourUserTasksInOrder: four user-task nodes in order behind a manual trigger; testEachOfTheFourNodesListsTheOutcomesItsStepAllows: the outcomes of each node) (phpunit); that OpenRegister stores it is checked on a provisioned instance

- GIVEN route "Raadscyclus Zuiddrecht" with steps Team Mobiliteit (advice), College van B&W (vote), Commissie Ruimte (advice) and Gemeenteraad (vote)
- WHEN the secretary saves the route
- THEN OpenRegister holds a flow with four user-task nodes in that order
- AND each node lists the outcomes its step allows

#### Scenario: two steps with the same order run side by side

@e2e exclude the parallel compile and its join are asserted on the compiled document by ApprovalRouteFlowCompilerTest; running two approvers side by side end to end needs a third account and is checked on a provisioned instance

- GIVEN a route where Wethouder and Concerncontroller both have order 2
- WHEN the route is compiled
- THEN both nodes follow order 1 in parallel
- AND the node for order 3 waits until both have concluded

### Requirement: REQ-ARF-002 Sending a proposal starts one flow run with the decision as its subject

Pressing Send for approval on a decision MUST start exactly one run of the route's flow with that decision as run subject. The system MUST NOT create a decidiq stage row or a decidiq task for the run.

#### Scenario: a proposal is sent

- GIVEN decision "Verordening parkeren binnenstad 2027" and the active route "Raadscyclus Zuiddrecht"
- WHEN Sanne Mulder presses Send for approval and picks that route
- THEN one flow run exists with the decision as subject
- AND the first step's approver has an open task in Mijn acties

#### Scenario: the same proposal is not sent twice


- GIVEN a decision whose route run is still open
- WHEN someone presses Send for approval again
- THEN the request is refused with a message that names the open step

### Requirement: REQ-ARF-003 Each step is a task, and its outcome moves the route

An approver SHALL conclude a step by completing its OpenRegister task with one of the step's outcomes. Approving or advising MUST move the run to the next order. Rejecting MUST conclude the route as rejected.

#### Scenario: approving moves the route on

- GIVEN step 4 of the parking proposal is open for Wouter Bakker
- WHEN Wouter completes the task with outcome approved
- THEN step 4 shows "besloten" on the decision's route tab
- AND step 5, Gemeenteraad, shows "actief"

#### Scenario: rejecting concludes the route

@e2e exclude the route's wiring is a compiled document; proven by tests/Unit/Service/ApprovalRouteFlowCompilerTest.php (testRejectingConcludesTheRoute: a rejected outcome leads to the rejected end and sets the route status, with no edge to a later step) (phpunit); completing a task end to end needs a provisioned instance

- GIVEN step 2 is open for College van B&W
- WHEN the college completes the task with outcome rejected
- THEN the route concludes as rejected
- AND no later step gets a task

### Requirement: REQ-ARF-004 A return re-opens an earlier step and keeps the earlier outcome

Completing a task with outcome returned MUST create a new task on the step the approver names, or on the sender when no step is named. The earlier task and its outcome MUST stay in the step's history.

#### Scenario: the committee sends the proposal back to the officials

- GIVEN step 3, Commissie Ruimte, is open
- WHEN the committee returns the proposal to step 1 with the reason "kostenraming ontbreekt"
- THEN step 1 has a new open task for Team Mobiliteit
- AND the route tab still shows step 1's first outcome "geadviseerd" with its date, and the return with its reason

### Requirement: REQ-ARF-005 A step's silence has the outcome the route declared, applied once

When a step declares what silence means, its task MUST carry the deadline and the declared outcome, and OpenRegister MUST apply that outcome once when the deadline passes. The route tab MUST show the lapse as its own entry.

#### Scenario: the advice term lapses

@e2e exclude a lapse is applied by OpenRegister's timer sweep from cron, which the e2e rig does not run, and the installed OpenRegister offers no declared outcome on silence, so such a route is refused when saved

- GIVEN step 1 declares that silence after 10 working days means advised
- WHEN 10 working days pass without an outcome
- THEN step 1 concludes as advised, recorded as a lapse
- AND a second sweep of the timer does not record a second lapse

### Requirement: REQ-ARF-006 A substitute can act while the approver is away

While an absence that a member recorded in My settings covers a step, the step's task MUST list both the approver and the named substitute as candidates. The first to complete the task MUST close the step. The route tab MUST show the substitute line from the board.

#### Scenario: Lisa signs for Wouter

- GIVEN Wouter Bakker recorded an absence from 5 to 16 October with Lisa de Groot as substitute
- AND step 4 opens on 7 October
- WHEN Lisa completes the task with outcome approved
- THEN step 4 is concluded, recorded as done by Lisa on behalf of Wouter
- AND the route tab shows "Vervanger: Lisa de Groot."

### Requirement: REQ-ARF-007 The route tab reads the flow run

The decision's "Route en stemming" tab SHALL build its list from the flow run, its tasks and the task audit rows: one row per step with sequence, decision maker, role and method, status badge, outcome, date and label, plus the count of decided steps and the "Nog te doen" line.

#### Scenario: the route tab on a running route

- GIVEN a six-step route of which steps 1 to 3 are concluded and step 4 is open
- WHEN a member opens the decision's Route en stemming tab
- THEN the tab shows "3 van 6 fasen besloten"
- AND step 4 carries "Huidig" and "actief"
- AND steps 5 and 6 show "in afwachting"

### Requirement: REQ-ARF-008 Routes that run on the old engine finish there

Routes with an open step when this change is installed MUST finish on decidiq's old engine. Every route sent after installation MUST run as a flow. The old engine's services, background job and listener MUST be removed once no route runs on them, and the `ApprovalAction` rows MUST stay readable.

#### Scenario: a half-way route is not restarted

@e2e exclude needs a route under way on the old engine before the upgrade; ApprovalRouteControllerFlowSendTest asserts that a decision with stage rows is never started as a flow

- GIVEN a route at step 3 on the old engine when the upgrade runs
- WHEN the approver of step 3 approves
- THEN step 4 opens on the old engine
- AND no flow run is created for that decision

#### Scenario: the old engine is gone when nothing uses it

@e2e exclude the clean-up release that deletes the old engine is a separate change; LegacyApprovalRoutesTest asserts the listing it waits on

- GIVEN `occ decidiq:approval-routes:legacy` lists no route
- WHEN the clean-up release is installed
- THEN `ApprovalRouteAdvancer`, `ApprovalStageActivator`, `ApprovalStageLapseService` and `ApprovalStageLapseJob` no longer exist
- AND the history of concluded legacy routes still shows on their decisions

### Requirement: REQ-ARF-009 A route that needs a missing OpenRegister feature is refused when saved

Saving a route MUST be refused when it uses a feature that the installed OpenRegister does not offer (return edge, deadline split, lapse outcome, reminder before the deadline, performer by rule, exclusion list, hold). The message MUST name the feature and the step. decidiq MUST NOT run that step on its own engine instead.

#### Scenario: a step names the manager rule on an OpenRegister without it

- GIVEN an OpenRegister whose task performer catalogue has no rule strategy
- WHEN the secretary saves a route whose step 2 asks for "manager of the owning organisation"
- THEN saving is refused with a message naming step 2 and the performer rule
