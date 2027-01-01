<?php

/**
 * Tests: an approval route compiles to a flow of OpenRegister user tasks.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalFlowSubject;
use OCA\Decidiq\Service\ApprovalRouteFlowCapabilities;
use OCA\Decidiq\Service\ApprovalRouteFlowCompiler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 *
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md
 */
#[CoversClass(\OCA\Decidiq\Service\ApprovalRouteFlowCompiler::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalRouteFlowCapabilities::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalFlowOrder::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalRouteTaskConfig::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalFlowSubject::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalIntakeStep::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalCommitteeStep::class)]
#[UsesClass(\OCA\Decidiq\Service\ApprovalRouteRefusals::class)]
#[UsesClass(\OCA\Decidiq\Service\CommitteeMeetingAgenda::class)]
#[UsesClass(\OCA\Decidiq\Service\ObjectRef::class)]
class ApprovalRouteFlowCompilerTest extends TestCase {

	/**
	 * The compiler against an OpenRegister that offers return edges only.
	 *
	 * @var ApprovalRouteFlowCompiler
	 */
	private ApprovalRouteFlowCompiler $compiler;

	protected function setUp(): void {
		$this->compiler = new ApprovalRouteFlowCompiler(
			new ApprovalRouteFlowCapabilities([ApprovalRouteFlowCapabilities::RETURN_EDGE])
		);
	}//end setUp()

	/**
	 * "Raadscyclus Zuiddrecht": four steps, one per order.
	 *
	 * @return array<string, mixed>
	 */
	private static function raadscyclus(): array {
		return [
			'id' => 'route-1',
			'name' => 'Raadscyclus Zuiddrecht',
			'steps' => [
				['order' => 1, 'stageType' => 'advisory', 'actorType' => 'role', 'actor' => 'team-mobiliteit', 'label' => 'Team Mobiliteit'],
				['order' => 2, 'stageType' => 'decisive', 'actorType' => 'body', 'actor' => 'college', 'label' => 'College van B&W'],
				['order' => 3, 'stageType' => 'advisory', 'actorType' => 'body', 'actor' => 'commissie-ruimte', 'label' => 'Commissie Ruimte'],
				['order' => 4, 'stageType' => 'decisive', 'actorType' => 'person', 'actor' => 'wouter', 'label' => 'Gemeenteraad'],
			],
		];
	}//end raadscyclus()

	/**
	 * A route where two steps share order 2.
	 *
	 * @return array<string, mixed>
	 */
	private static function parallel(): array {
		return [
			'id' => 'route-2',
			'steps' => [
				['order' => 1, 'stageType' => 'preparatory', 'actorType' => 'person', 'actor' => 'sanne', 'label' => 'Ambtelijk advies'],
				['order' => 2, 'stageType' => 'endorsement', 'actorType' => 'person', 'actor' => 'wethouder', 'label' => 'Wethouder'],
				['order' => 2, 'stageType' => 'endorsement', 'actorType' => 'person', 'actor' => 'controller', 'label' => 'Concerncontroller'],
				['order' => 3, 'stageType' => 'decisive', 'actorType' => 'body', 'actor' => 'college', 'label' => 'College'],
			],
		];
	}//end parallel()

	/**
	 * @param array<string, mixed> $flow The flow.
	 * @param string               $id   The node id.
	 *
	 * @return array<string, mixed> The node.
	 */
	private static function node(array $flow, string $id): array {
		foreach ($flow['nodes'] as $node) {
			if ($node['id'] === $id) {
				return $node;
			}
		}

		self::fail('No node ' . $id);
	}//end node()

	/**
	 * Where a node's exit leads.
	 *
	 * @param array<string, mixed> $flow The flow.
	 * @param string               $from The node.
	 * @param string|null          $exit The exit, or null for an unconditioned edge.
	 *
	 * @return list<string> The targets.
	 */
	private static function targets(array $flow, string $from, ?string $exit = null): array {
		$targets = [];
		foreach ($flow['edges'] as $edge) {
			if ($edge['from'] === $from && ($edge['fromExit'] ?? null) === $exit) {
				$targets = array_merge($targets, (array)$edge['to']);
			}
		}

		return $targets;
	}//end targets()

	/**
	 * @param array<string, mixed> $flow The flow.
	 *
	 * @return list<string> The user-task node ids, in document order.
	 */
	private static function taskIds(array $flow): array {
		$ids = [];
		foreach ($flow['nodes'] as $node) {
			if ($node['type'] === ApprovalRouteFlowCompiler::TYPE_TASK) {
				$ids[] = $node['id'];
			}
		}

		return $ids;
	}//end taskIds()

	/**
	 * Scenario: a four-step route compiles.
	 *
	 * @spec openspec/specs/approval-routes/spec.md#scenario-a-four-step-route-compiles
	 */
	public function testAFourStepRouteCompilesToFourUserTasksInOrder(): void {
		$flow = $this->compiler->compile(self::raadscyclus());

		$this->assertSame(['step-1-1', 'step-2-1', 'step-3-1', 'step-4-1'], self::taskIds($flow));
		$this->assertSame('Team Mobiliteit', self::node($flow, 'step-1-1')['config']['title']);
		$this->assertSame(['order-1'], self::targets($flow, 'start'));
		$this->assertSame(['step-1-1'], self::targets($flow, 'order-1'));
		$this->assertSame(['order-2'], self::targets($flow, 'step-1-1', 'approved'));
		$this->assertSame(['order-3'], self::targets($flow, 'step-2-1', 'approved'));
		$this->assertSame(['order-4'], self::targets($flow, 'step-3-1', 'approved'));
		$this->assertSame(['route-approved'], self::targets($flow, 'step-4-1', 'approved'));
		$this->assertSame(['end-approved'], self::targets($flow, 'route-approved'));
		$this->assertSame('openregister.trigger-manual', self::node($flow, 'start')['type']);
	}//end testAFourStepRouteCompilesToFourUserTasksInOrder()

	/**
	 * Scenario "a four-step route compiles", its second half: each of the four
	 * user-task nodes lists the outcomes its own step allows (an advisory step
	 * advises, a decisive one approves; every step can reject or return).
	 *
	 * @spec openspec/specs/approval-routes/spec.md
	 */
	public function testEachOfTheFourNodesListsTheOutcomesItsStepAllows(): void {
		$flow = $this->compiler->compile(self::raadscyclus());
		$this->assertSame(
			[
				'step-1-1' => ['advised', 'rejected', 'returned'],
				'step-2-1' => ['approved', 'rejected', 'returned'],
				'step-3-1' => ['advised', 'rejected', 'returned'],
				'step-4-1' => ['approved', 'rejected', 'returned'],
			],
			array_combine(
				self::taskIds($flow),
				array_map(static fn (string $id): array => self::node($flow, $id)['config']['outcomes'], self::taskIds($flow))
			)
		);
	}//end testEachOfTheFourNodesListsTheOutcomesItsStepAllows()

	/**
	 * Each node lists the outcomes its step allows: its stage type's granting verb, a rejection and a return (REQ-PRR-001).
	 */
	public function testEachNodeListsTheOutcomesItsStepAllows(): void {
		$flow = $this->compiler->compile(self::raadscyclus());

		$this->assertSame(['advised', 'rejected', 'returned'], self::node($flow, 'step-1-1')['config']['outcomes']);
		$this->assertSame(['approved', 'rejected', 'returned'], self::node($flow, 'step-2-1')['config']['outcomes']);

		$endorsement = self::raadscyclus();
		$endorsement['steps'][1]['stageType'] = 'endorsement';
		$this->assertSame(['endorsed', 'rejected', 'returned'], self::node($this->compiler->compile($endorsement), 'step-2-1')['config']['outcomes']);
	}//end testEachNodeListsTheOutcomesItsStepAllows()

	/**
	 * Every step continues in the request that answers it, so the next step's task exists when the answer returns.
	 */
	public function testEveryStepContinuesInTheRequestThatAnswersIt(): void {
		$flow = $this->compiler->compile(self::raadscyclus());

		foreach (['step-1-1', 'step-2-1', 'step-3-1', 'step-4-1'] as $step) {
			$this->assertSame('all', self::node($flow, $step)['config']['advance'], $step);
		}
	}//end testEveryStepContinuesInTheRequestThatAnswersIt()

	/**
	 * The shape that brought the in-request continuation is part of the version, so no earlier flow is reused.
	 */
	public function testTheShapeThatContinuesInTheRequestIsANewVersion(): void {
		$route    = self::raadscyclus();
		$previous = substr(hash('sha256', 'shape-2:'.(string)json_encode($route['steps'])), 0, 12);

		$this->assertStringEndsNotWith(':'.$previous, $this->compiler->flowName($route));
	}//end testTheShapeThatContinuesInTheRequestIsANewVersion()

	/**
	 * A person is the assignee; a body or a role is a candidate role.
	 */
	public function testThePerformerFollowsTheActorType(): void {
		$flow = $this->compiler->compile(self::raadscyclus());

		$this->assertSame('wouter', self::node($flow, 'step-4-1')['config']['assignee']);
		$this->assertArrayNotHasKey('candidateRole', self::node($flow, 'step-4-1')['config']);
		$this->assertSame('college', self::node($flow, 'step-2-1')['config']['candidateRole']);
		$this->assertSame('team-mobiliteit', self::node($flow, 'step-1-1')['config']['candidateRole']);
	}//end testThePerformerFollowsTheActorType()

	/**
	 * Scenario: two steps with the same order run side by side, and order 3 waits for both.
	 */
	public function testTwoStepsWithTheSameOrderRunSideBySideAndJoin(): void {
		$flow = $this->compiler->compile(self::parallel());

		$this->assertSame(['step-2-1', 'step-2-2'], self::targets($flow, 'order-2'));
		$this->assertSame(['order-2-join'], self::targets($flow, 'step-2-1', 'approved'));
		$this->assertSame(['order-2-join'], self::targets($flow, 'step-2-2', 'approved'));

		$join = self::node($flow, 'order-2-join');
		$this->assertTrue($join['join']);
		$this->assertSame(['order-3'], self::targets($flow, 'order-2-join'));

		// The two branches keep their own outcome, so neither overwrites the other.
		$this->assertSame('step_2_1', self::node($flow, 'step-2-1')['config']['outcomeKey']);
		$this->assertSame('step_2_2', self::node($flow, 'step-2-2')['config']['outcomeKey']);
	}//end testTwoStepsWithTheSameOrderRunSideBySideAndJoin()

	/**
	 * Approving, advising or endorsing takes the approved exit; the exit reads this step's own outcome.
	 */
	public function testApprovingAndAdvisingShareTheOnwardExit(): void {
		$exits = self::node($this->compiler->compile(self::raadscyclus()), 'step-1-1')['exits'];

		$this->assertSame('approved', $exits[0]['id']);
		$this->assertSame(['in' => [['var' => 'json.step_1_1.outcome'], ['approved', 'advised', 'endorsed']]], $exits[0]['condition']);
	}//end testApprovingAndAdvisingShareTheOnwardExit()

	/**
	 * Scenario: rejecting concludes the route as rejected, and no later step is reached.
	 *
	 * @spec openspec/specs/approval-routes/spec.md#scenario-rejecting-concludes-the-route
	 */
	public function testRejectingConcludesTheRoute(): void {
		$flow = $this->compiler->compile(self::raadscyclus());

		$this->assertSame(['route-rejected'], self::targets($flow, 'step-2-1', 'rejected'));
		$this->assertSame(['end-rejected'], self::targets($flow, 'route-rejected'));
		$this->assertSame('rejected', self::node($flow, 'route-rejected')['config']['fields']['approvalRouteStatus']);
	}//end testRejectingConcludesTheRoute()

	/**
	 * Scenario: the committee returns the proposal to step 1; a return naming no step goes to the sender.
	 */
	public function testAReturnReopensTheStepTheApproverNames(): void {
		$flow = $this->compiler->compile(self::raadscyclus());

		$this->assertSame(['order-1'], self::targets($flow, 'step-3-1', 'returned-to-1'));
		$this->assertSame(['order-2'], self::targets($flow, 'step-3-1', 'returned-to-2'));
		$this->assertSame(['route-returned'], self::targets($flow, 'step-3-1', 'returned'));
		$this->assertSame([], self::targets($flow, 'step-3-1', 'returned-to-3'), 'a step cannot return to itself or later');

		$exits = array_column(self::node($flow, 'step-3-1')['exits'], 'id');
		$this->assertSame(['approved', 'rejected', 'returned-to-1', 'returned-to-2', 'returned'], $exits, 'a named return is tried before the plain one');

		$named = self::node($flow, 'step-3-1')['exits'][2]['condition'];
		$this->assertSame(
			['and' => [['==' => [['var' => 'json.step_3_1.outcome'], 'returned']], ['==' => [['var' => 'json.step_3_1.answers.returnToStep'], 1]]]],
			$named
		);
	}//end testAReturnReopensTheStepTheApproverNames()

	/**
	 * Scenario: the committee sends the proposal back to the officials. A later
	 * step's task offers the decision's returnToStep field; the first step's does not.
	 */
	public function testALaterStepsTaskAsksWhichStepToReturnTo(): void {
		$flow = $this->compiler->compile(self::raadscyclus());

		$config = self::node($flow, 'step-3-1')['config'];
		$this->assertSame('fields', $config['formKind']);
		$this->assertSame('decision', $config['formSchema']);
		$this->assertSame([['field' => 'returnToStep', 'required' => false, 'answer' => true]], $config['formFields']);
		$this->assertArrayNotHasKey('formKind', self::node($flow, 'step-1-1')['config'], 'the first step can only return to the sender');
	}//end testALaterStepsTaskAsksWhichStepToReturnTo()

	/**
	 * Scenario: Lisa signs for Wouter. An away person's step is a pool of the person and the substitute.
	 */
	public function testAnAwayPersonsStepIsOfferedToThePersonAndTheSubstitute(): void {
		$route = self::raadscyclus();
		$route['steps'][3]['substitute'] = 'lisa';

		$config = self::node($this->compiler->compile($route), 'step-4-1')['config'];

		$this->assertSame(['wouter', 'lisa'], $config['candidateUsers']);
		$this->assertArrayNotHasKey('assignee', $config, 'an assigned task could only be completed by the assignee');
	}//end testAnAwayPersonsStepIsOfferedToThePersonAndTheSubstitute()

	/**
	 * A substitute that is the person, or one on a body step, changes nothing.
	 */
	public function testASubstituteOnlyAppliesToAnotherPersonOnAPersonStep(): void {
		$route = self::raadscyclus();
		$route['steps'][3]['substitute'] = 'wouter';
		$route['steps'][1]['substitute'] = 'lisa';

		$flow = $this->compiler->compile($route);

		$this->assertSame('wouter', self::node($flow, 'step-4-1')['config']['assignee']);
		$this->assertArrayNotHasKey('candidateUsers', self::node($flow, 'step-4-1')['config']);
		$this->assertSame('college', self::node($flow, 'step-2-1')['config']['candidateRole']);
		$this->assertArrayNotHasKey('candidateUsers', self::node($flow, 'step-2-1')['config']);
	}//end testASubstituteOnlyAppliesToAnotherPersonOnAPersonStep()

	/**
	 * The first step has no earlier step, so its only return is to the sender.
	 */
	public function testTheFirstStepReturnsOnlyToTheSender(): void {
		$exits = array_column(self::node($this->compiler->compile(self::raadscyclus()), 'step-1-1')['exits'], 'id');

		$this->assertSame(['approved', 'rejected', 'returned'], $exits);
	}//end testTheFirstStepReturnsOnlyToTheSender()

	/**
	 * Every step's last exit, the plain return, has no condition: OpenRegister refuses a node whose exits are all
	 * conditional, and a run with such a node fails on its first step.
	 */
	public function testEveryStepsPlainReturnIsItsElse(): void {
		$flow = $this->compiler->compile(self::raadscyclus());
		foreach (['step-1-1', 'step-3-1'] as $id) {
			$exits = self::node($flow, $id)['exits'];
			$last  = $exits[count($exits) - 1];
			$this->assertSame('returned', $last['id'], $id);
			$this->assertArrayNotHasKey('condition', $last, $id);
			$conditioned = array_filter($exits, static fn (array $exit): bool => isset($exit['condition']) === false);
			$this->assertCount(1, $conditioned, $id.' has exactly one else');
		}
	}//end testEveryStepsPlainReturnIsItsElse()

	/**
	 * Entering an order writes the decision's route fields; the write matches the run's decision.
	 */
	public function testEnteringAnOrderWritesTheDecisionsRouteFields(): void {
		$write = self::node($this->compiler->compile(self::raadscyclus()), 'order-3');

		$this->assertSame('openregister.object-write', $write['type']);
		$this->assertSame('update', $write['config']['operation']);
		$this->assertSame(['uuid' => '{{id}}'], $write['config']['match']);
		$this->assertSame(['approvalRouteStatus' => 'running', 'approvalCurrentOrder' => 3], $write['config']['fields']);
		$this->assertSame('decision', $write['config']['schema']);
	}//end testEnteringAnOrderWritesTheDecisionsRouteFields()

	/**
	 * An agenda item declares no route fields: the flow writes nothing onto it, and the graph keeps its shape.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function testASubjectWithoutRouteFieldsGetsNoWrite(): void {
		$subject  = new ApprovalFlowSubject(register: 'decidiq', schema: 'agenda-item', properties: ['title', 'meeting', 'status']);
		$flow     = $this->compiler->compile(route: self::raadscyclus(), subject: $subject);
		$decision = $this->compiler->compile(route: self::raadscyclus());
		$writes   = array_filter($flow['nodes'], static fn (array $n): bool => $n['type'] === ApprovalRouteFlowCompiler::TYPE_WRITE);

		$this->assertSame(expected: [], actual: $writes);
		foreach (['order-1', 'order-3', 'route-approved', 'route-rejected', 'route-returned'] as $id) {
			$this->assertSame(
				expected: ['id' => $id, 'type' => ApprovalRouteFlowCompiler::TYPE_MERGE, 'config' => []],
				actual: self::node(flow: $flow, id: $id)
			);
		}

		$this->assertSame(expected: array_column($decision['nodes'], 'id'), actual: array_column($flow['nodes'], 'id'));
		$this->assertSame(expected: $decision['edges'], actual: $flow['edges']);
	}//end testASubjectWithoutRouteFieldsGetsNoWrite()

	/**
	 * A subject that declares only the status gets only the status, written in its own register and schema.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function testASubjectGetsOnlyTheRouteFieldsItsSchemaDeclares(): void {
		$subject = new ApprovalFlowSubject(register: 'dossiq', schema: 'case', properties: ['approvalRouteStatus', 'title']);
		$flow    = $this->compiler->compile(route: self::raadscyclus(), subject: $subject);
		$entry   = self::node(flow: $flow, id: 'order-2');

		$this->assertSame(expected: ApprovalRouteFlowCompiler::TYPE_WRITE, actual: $entry['type']);
		$this->assertSame(expected: 'dossiq', actual: $entry['config']['register']);
		$this->assertSame(expected: 'case', actual: $entry['config']['schema']);
		$this->assertSame(expected: ['approvalRouteStatus' => 'running'], actual: $entry['config']['fields']);
		$this->assertSame(
			expected: ['approvalRouteStatus' => 'approved'],
			actual: self::node(flow: $flow, id: 'route-approved')['config']['fields']
		);
	}//end testASubjectGetsOnlyTheRouteFieldsItsSchemaDeclares()

	/**
	 * Another subject compiles to other writes, so it is another flow; a decision keeps the key it had.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function testAnotherSubjectIsAnotherFlowAndADecisionKeepsItsKey(): void {
		$route  = self::raadscyclus();
		$plain  = $this->compiler->flowName(route: $route);
		$agenda = new ApprovalFlowSubject(register: 'decidiq', schema: 'agenda-item', properties: []);
		$status = new ApprovalFlowSubject(register: 'dossiq', schema: 'case', properties: ['approvalRouteStatus']);
		$both   = new ApprovalFlowSubject(register: 'dossiq', schema: 'case', properties: ApprovalFlowSubject::ROUTE_FIELDS);

		$this->assertSame(expected: $plain, actual: $this->compiler->flowName(route: $route, subject: new ApprovalFlowSubject()));
		$this->assertSame(expected: $plain.':decidiq.agenda-item:', actual: $this->compiler->flowName(route: $route, subject: $agenda));
		$this->assertSame(expected: $plain.':decidiq.agenda-item:', actual: $this->compiler->compile(route: $route, subject: $agenda)['name']);
		$this->assertNotSame(
			expected: $this->compiler->flowName(route: $route, subject: $status),
			actual: $this->compiler->flowName(route: $route, subject: $both)
		);
	}//end testAnotherSubjectIsAnotherFlowAndADecisionKeepsItsKey()

	/**
	 * A route whose first step is an intake step, then the college.
	 *
	 * @return array<string, mixed>
	 */
	private static function withIntake(): array {
		return [
			'id'    => 'route-3',
			'steps' => [
				['order' => 1, 'stageType' => 'preparatory', 'stepKind' => 'intake', 'actorType' => 'role', 'actor' => 'intake', 'label' => 'Ontvankelijkheid'],
				['order' => 2, 'stageType' => 'decisive', 'actorType' => 'body', 'actor' => 'college', 'label' => 'College'],
			],
		];
	}//end withIntake()

	/**
	 * Scenario: an intake step is a verdict task that asks for its ground; it offers neither a return nor a rejection.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function testAnIntakeStepIsAVerdictTaskThatAsksForItsGround(): void {
		$flow   = $this->compiler->compile(route: self::withIntake());
		$intake = self::node(flow: $flow, id: 'step-1-1');

		$this->assertSame(expected: ['ontvankelijk', 'niet-ontvankelijk'], actual: $intake['config']['outcomes']);
		$this->assertSame(
			expected: [['field' => 'ontvankelijkheidGround', 'required' => true, 'answer' => true]],
			actual: $intake['config']['formFields']
		);
		$this->assertSame(expected: ['niet-ontvankelijk', 'ontvankelijk'], actual: array_column($intake['exits'], 'id'));
		$this->assertSame(expected: [], actual: self::targets(flow: $flow, from: 'step-1-1', exit: 'rejected'));
		$this->assertSame(expected: [], actual: self::targets(flow: $flow, from: 'step-1-1', exit: 'returned'));
	}//end testAnIntakeStepIsAVerdictTaskThatAsksForItsGround()

	/**
	 * Scenario: an inadmissible request ends the route at intake, with the verdict written; no later step opens.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function testAnInadmissibleRequestEndsTheRouteAtIntake(): void {
		$flow = $this->compiler->compile(route: self::withIntake());

		$this->assertSame(expected: ['step-1-1-niet-ontvankelijk'], actual: self::targets(flow: $flow, from: 'step-1-1', exit: 'niet-ontvankelijk'));
		$verdict = self::node(flow: $flow, id: 'step-1-1-niet-ontvankelijk');
		$this->assertSame(expected: 'openregister.object-write', actual: $verdict['type']);
		$this->assertSame(
			expected: [
				'ontvankelijkheid'          => 'niet-ontvankelijk',
				'ontvankelijkheidGround'    => '{{step_1_1.answers.ontvankelijkheidGround}}',
				'ontvankelijkheidDecidedBy' => '{{step_1_1.completedBy}}',
			],
			actual: $verdict['config']['fields']
		);
		$this->assertSame(expected: 'omit', actual: $verdict['config']['onMissing']);
		$this->assertSame(expected: ['route-ended-at-intake'], actual: self::targets(flow: $flow, from: 'step-1-1-niet-ontvankelijk'));
		$this->assertSame(
			expected: ['approvalRouteStatus' => 'ended-at-intake', 'approvalCurrentOrder' => null],
			actual: self::node(flow: $flow, id: 'route-ended-at-intake')['config']['fields']
		);
		$this->assertSame(expected: ['end-ended-at-intake'], actual: self::targets(flow: $flow, from: 'route-ended-at-intake'));
	}//end testAnInadmissibleRequestEndsTheRouteAtIntake()

	/**
	 * An admissible request has its verdict written and walks on to the next step.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function testAnAdmissibleRequestWalksOn(): void {
		$flow = $this->compiler->compile(route: self::withIntake());

		$this->assertSame(expected: ['step-1-1-ontvankelijk'], actual: self::targets(flow: $flow, from: 'step-1-1', exit: 'ontvankelijk'));
		$this->assertSame(expected: 'ontvankelijk', actual: self::node(flow: $flow, id: 'step-1-1-ontvankelijk')['config']['fields']['ontvankelijkheid']);
		$this->assertSame(expected: ['order-2'], actual: self::targets(flow: $flow, from: 'step-1-1-ontvankelijk'));
	}//end testAnAdmissibleRequestWalksOn()

	/**
	 * A subject without the verdict fields gets the verdict on the task only; the run still ends at intake.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function testASubjectWithoutVerdictFieldsKeepsTheVerdictOnTheTask(): void {
		$subject = new ApprovalFlowSubject(register: 'decidiq', schema: 'agenda-item', properties: ['title']);
		$flow    = $this->compiler->compile(route: self::withIntake(), subject: $subject);

		$this->assertSame(expected: ApprovalRouteFlowCompiler::TYPE_MERGE, actual: self::node(flow: $flow, id: 'step-1-1-niet-ontvankelijk')['type']);
		$this->assertSame(expected: ['end-ended-at-intake'], actual: self::targets(flow: $flow, from: 'route-ended-at-intake'));
	}//end testASubjectWithoutVerdictFieldsKeepsTheVerdictOnTheTask()

	/**
	 * A route without an intake step compiles as before: no verdict nodes and no intake end.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function testARouteWithoutIntakeHasNoIntakeEnd(): void {
		$ids = array_column($this->compiler->compile(route: self::raadscyclus())['nodes'], 'id');

		$this->assertNotContains(needle: 'route-ended-at-intake', haystack: $ids);
		$this->assertNotContains(needle: 'end-ended-at-intake', haystack: $ids);
	}//end testARouteWithoutIntakeHasNoIntakeEnd()

	/**
	 * Every edge endpoint is a declared node, and every node except the ends has a way out.
	 */
	public function testTheDocumentIsClosed(): void {
		foreach ([self::parallel(), self::withIntake()] as $route) {
			$this->assertClosed(flow: $this->compiler->compile(route: $route));
		}
	}//end testTheDocumentIsClosed()

	/**
	 * Assert every edge endpoint is a declared node, every node but the ends has a way out, and every exit an edge.
	 *
	 * @param array<string, mixed> $flow The flow.
	 *
	 * @return void
	 */
	private function assertClosed(array $flow): void {
		$ids  = array_column($flow['nodes'], 'id');

		$this->assertSame(count($ids), count(array_unique($ids)), 'node ids are unique');
		$edgeIds = array_column($flow['edges'], 'id');
		$this->assertSame(count($edgeIds), count(array_unique($edgeIds)), 'edge ids are unique');
		foreach ($flow['edges'] as $edge) {
			$this->assertContains($edge['from'], $ids);
			foreach ((array)$edge['to'] as $to) {
				$this->assertContains($to, $ids);
			}
		}

		foreach ($flow['nodes'] as $node) {
			if ($node['type'] === ApprovalRouteFlowCompiler::TYPE_END) {
				continue;
			}

			$this->assertNotSame([], array_filter($flow['edges'], static fn (array $e): bool => $e['from'] === $node['id']), $node['id'] . ' has a way out');
		}

		// Every exit a task declares has an edge.
		foreach ($flow['nodes'] as $node) {
			foreach (($node['exits'] ?? []) as $exit) {
				$this->assertNotSame([], self::targets($flow, $node['id'], $exit['id']), $node['id'] . ' exit ' . $exit['id']);
			}
		}
	}//end assertClosed()

	/**
	 * The flow is keyed on the route and its version: a changed route is a new key.
	 */
	public function testTheFlowIsKeyedOnTheRouteAndItsVersion(): void {
		$route   = self::raadscyclus();
		$changed = $route;
		$changed['steps'][1]['actor'] = 'burgemeester';

		$this->assertStringStartsWith('decidiq-approval-route:route-1:', $this->compiler->flowName($route));
		$this->assertSame($this->compiler->flowName($route), $this->compiler->compile($route)['name']);
		$this->assertNotSame($this->compiler->flowName($route), $this->compiler->flowName($changed));
		// The compiled shape is part of the version: a flow written by the compiler before the plain return became
		// the else carried the steps' bare hash, and is not reused.
		$bare = substr(hash('sha256', (string)json_encode($route['steps'])), 0, 12);
		$this->assertStringEndsNotWith(':'.$bare, $this->compiler->flowName($route));
	}//end testTheFlowIsKeyedOnTheRouteAndItsVersion()

	/**
	 * A step with a due date carries it; silence is only declared with a deadline to time out on.
	 */
	public function testADueStepCarriesItsDeadline(): void {
		$route = self::raadscyclus();
		$route['steps'][0]['dueAt'] = '2026-10-14';

		$this->assertSame('2026-10-14', self::node($this->compiler->compile($route), 'step-1-1')['config']['dueAt']);
		$this->assertArrayNotHasKey('expiresAt', self::node($this->compiler->compile($route), 'step-1-1')['config']);
	}//end testADueStepCarriesItsDeadline()

	/**
	 * Where OpenRegister offers a lapse outcome, the step's task carries the deadline and the declared outcome.
	 */
	public function testADeclaredSilenceRidesOnTheTaskWhereOpenRegisterOffersIt(): void {
		$compiler = new ApprovalRouteFlowCompiler(new ApprovalRouteFlowCapabilities(ApprovalRouteFlowCapabilities::ALL));
		$route    = self::raadscyclus();
		$route['steps'][0]['dueAt']     = '2026-10-14';
		$route['steps'][0]['onSilence'] = 'approve';

		$config = self::node($compiler->compile($route), 'step-1-1')['config'];
		$this->assertSame('2026-10-14', $config['expiresAt']);
		$this->assertSame('approve', $config['onTimeout']);
	}//end testADeclaredSilenceRidesOnTheTaskWhereOpenRegisterOffersIt()

	/**
	 * Scenario: a step names the manager rule on an OpenRegister without it.
	 */
	public function testAStepNamingARuleIsRefusedNamingTheStepAndTheRule(): void {
		$route = self::raadscyclus();
		unset($route['steps'][1]['actor']);
		$route['steps'][1]['actorRule'] = 'manager-of-owning-organisation';

		$refusals = $this->compiler->refusals($route);
		$this->assertCount(1, $refusals);
		$this->assertStringContainsString('Step 2', $refusals[0]);
		$this->assertStringContainsString('performer by rule', $refusals[0]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Step 2 uses performer by rule');
		$this->compiler->compile($route);
	}//end testAStepNamingARuleIsRefusedNamingTheStepAndTheRule()

	/**
	 * Every missing feature is named, each with its step, before anything is stored.
	 */
	public function testEveryMissingFeatureIsNamedWithItsStep(): void {
		$route = self::parallel();
		$route['deadline']                       = '2026-12-01';
		$route['excluded']                       = ['piet'];
		$route['steps'][0]['onSilence']          = 'hold';
		$route['steps'][1]['onSilence']          = 'approve';
		$route['steps'][2]['askSubstituteAfter'] = 3;
		$route['steps'][3]['thresholdKind']      = 'count';

		$this->assertSame(
			[
				'The route uses route deadline split over its steps, which the installed OpenRegister does not offer, so the route cannot be saved.',
				'The route uses exclusion list, which the installed OpenRegister does not offer, so the route cannot be saved.',
				'Step 1 uses hold on silence, which the installed OpenRegister does not offer, so the route cannot be saved.',
				'Step 2 uses declared outcome on silence, which the installed OpenRegister does not offer, so the route cannot be saved.',
				'Step 2 uses reminder before the deadline, which the installed OpenRegister does not offer, so the route cannot be saved.',
				'Step 3 uses threshold of some of the parallel steps, which the installed OpenRegister does not offer, so the route cannot be saved.',
			],
			$this->compiler->refusals($route)
		);
	}//end testEveryMissingFeatureIsNamedWithItsStep()

	/**
	 * Scenario: all of a parallel order is the join; a declared `all` threshold compiles like no threshold.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/specs/decision-as-a-walked-process/spec.md
	 */
	public function testAllOfAParallelOrderIsTheJoin(): void {
		$route = self::parallel();
		$route['steps'][1]['thresholdKind'] = 'all';
		$route['steps'][2]['thresholdKind'] = 'all';

		$this->assertSame(expected: [], actual: $this->compiler->refusals(route: $route));
		$flow = $this->compiler->compile(route: $route);
		$this->assertSame(expected: ['order-2-join'], actual: self::targets(flow: $flow, from: 'step-2-1', exit: 'approved'));
		$this->assertSame(expected: ['order-2-join'], actual: self::targets(flow: $flow, from: 'step-2-2', exit: 'approved'));
		$this->assertTrue(condition: self::node(flow: $flow, id: 'order-2-join')['join']);
		$this->assertSame(expected: ['route-rejected'], actual: self::targets(flow: $flow, from: 'step-2-2', exit: 'rejected'));
	}//end testAllOfAParallelOrderIsTheJoin()

	/**
	 * Scenario: a partial threshold, by share or by count, is refused at save naming the step.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/specs/decision-as-a-walked-process/spec.md
	 */
	public function testAPartialThresholdIsRefusedAtSave(): void {
		foreach (['share' => 0.6, 'count' => 1] as $kind => $value) {
			$route = self::parallel();
			$route['steps'][1]['thresholdKind']  = $kind;
			$route['steps'][1]['thresholdValue'] = $value;

			$this->assertSame(
				expected: ['Step 2 uses threshold of some of the parallel steps, which the installed OpenRegister does not offer, so the route cannot be saved.'],
				actual: $this->compiler->refusals(route: $route)
			);
		}
	}//end testAPartialThresholdIsRefusedAtSave()

	/**
	 * The same route passes once OpenRegister offers what it needs.
	 */
	public function testARouteIsAcceptedOnceOpenRegisterOffersTheFeature(): void {
		$route = self::raadscyclus();
		$route['steps'][0]['askSubstituteAfter'] = 3;

		$this->assertNotSame([], $this->compiler->refusals($route));
		$this->assertSame([], (new ApprovalRouteFlowCompiler(new ApprovalRouteFlowCapabilities([ApprovalRouteFlowCapabilities::REMINDER])))->refusals($route));
	}//end testARouteIsAcceptedOnceOpenRegisterOffersTheFeature()

	/**
	 * A step nobody acts on, and a route without steps, are refused.
	 */
	public function testAStepWithoutAPerformerAndAnEmptyRouteAreRefused(): void {
		$route = self::raadscyclus();
		$route['steps'][2]['actor'] = '';

		$this->assertSame(
			['Step 3 names nobody who acts on it; a step that runs as a task needs a person, a body or a role.'],
			$this->compiler->refusals($route)
		);
		$this->assertSame(
			['This route declares no steps, so there is nothing to send it along.'],
			$this->compiler->refusals(['id' => 'r', 'steps' => []])
		);
	}//end testAStepWithoutAPerformerAndAnEmptyRouteAreRefused()

	/**
	 * Steps without an order run in list order and, without a label, are
	 * titled by their order; a route whose steps are not a list has none.
	 *
	 * @return void
	 */
	public function testUnorderedUnlabelledStepsAreNumberedInListOrder(): void {
		$flow = $this->compiler->compile(
			[
				'id' => 'route-3',
				'steps' => [
					['stageType' => 'advisory', 'actorType' => 'role', 'actor' => 'team-a'],
					['stageType' => 'decisive', 'actorType' => 'role', 'actor' => 'team-b', 'label' => '  '],
				],
			]
		);

		$this->assertSame(['step-1-1', 'step-2-1'], self::taskIds($flow));
		$this->assertSame('Step 1', self::node($flow, 'step-1-1')['config']['title']);
		$this->assertSame('Step 2', self::node($flow, 'step-2-1')['config']['title']);
		$this->assertSame(
			['This route declares no steps, so there is nothing to send it along.'],
			$this->compiler->refusals(['id' => 'r', 'steps' => 'not a list'])
		);
	}//end testUnorderedUnlabelledStepsAreNumberedInListOrder()
}//end class
