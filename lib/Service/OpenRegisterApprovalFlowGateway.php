<?php

/**
 * The approval-flow gateway over OpenRegister's flow services.
 *
 * A thin adapter: every decision about what the flow is lives in the compiler
 * and every decision about whether a send is allowed lives in the starter.
 * This class only looks a flow up by its key, stores and publishes it when it
 * is new, and queues a run. OpenRegister's services are fetched by name, so
 * decidiq loads without them and fails loudly, by name, when they are absent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeInterface;
use OCP\IUserSession;
use Override;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * Stores, publishes and runs compiled approval routes in OpenRegister.
 *
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
 */
class OpenRegisterApprovalFlowGateway implements ApprovalFlowGateway {
	private const FLOW_SERVICE    = 'OCA\\OpenRegister\\Service\\Flow\\FlowServiceInterface';
	private const VERSION_SERVICE = 'OCA\\OpenRegister\\Service\\Flow\\FlowVersionService';
	private const RUN_SERVICE     = 'OCA\\OpenRegister\\Service\\Flow\\FlowRunService';
	private const QUEUE_OPTIONS   = 'OCA\\OpenRegister\\Service\\Flow\\FlowRunQueueOptions';
	private const PUBLISH_OPTIONS = 'OCA\\OpenRegister\\Service\\Flow\\FlowPublishOptions';
	private const ADVANCER        = 'OCA\\OpenRegister\\Service\\Flow\\FlowRunAdvancerInterface';
	private const SCHEMA_MAPPER   = 'OCA\\OpenRegister\\Db\\SchemaMapper';
	private const TASK_MAPPER     = 'OCA\\OpenRegister\\Db\\TaskMapper';
	private const RUN_MAPPER      = 'OCA\\OpenRegister\\Db\\FlowRunMapper';
	private const FLOW_MAPPER     = 'OCA\\OpenRegister\\Db\\FlowMapper';
	private const COMPLETION      = 'OCA\\OpenRegister\\Service\\Task\\TaskFormCompletionInterface';
	private const COMPLETION_REQ  = 'OCA\\OpenRegister\\Service\\Task\\FormCompletionRequest';
	private const TASK_ANSWER     = 'OCA\\OpenRegister\\Service\\Task\\TaskAnswer';
	private const TASK_SERVICE    = 'OCA\\OpenRegister\\Service\\Task\\TaskServiceInterface';
	private const TASK_ACTOR_REF  = 'OCA\\OpenRegister\\Kernel\\Contracts\\Value\\TaskActorRef';
	private const TASK_DELEGATION = 'OCA\\OpenRegister\\Kernel\\Contracts\\Value\\TaskDelegation';

	/**
	 * The run states this gateway reads back from its first pass.
	 */
	private const STATUS_QUEUED = 'queued';
	private const STATUS_FAILED = 'failed';

	/**
	 * The task-row shape of a step that waits on a committee, not a person.
	 *
	 * @var array<string, mixed>
	 */
	private const UNTASKED_ROW = [
		'uuid'       => '',
		'run'        => '',
		'flow'       => '',
		'node'       => '',
		'title'      => '',
		'assignee'   => '',
		'dueAt'      => '',
		'terminal'   => false,
		'outcome'    => '',
		'decidedBy'  => '',
		'decidedAt'  => '',
		'comment'    => '',
		'lapsed'     => false,
		'createdAt'  => '',
		'candidates' => [],
		'outcomes'   => [],
		'waitingOn'  => 'committee',
		'agendaItem' => '',
	];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container   Resolves OpenRegister's flow services.
	 * @param IUserSession       $userSession Who sends.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * The published flow for a compiled route, stored and published the first time it is asked for.
	 *
	 * @param array<string, mixed> $document The compiled flow; its `name` is the key.
	 *
	 * @return string The flow's uuid.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-001-a-route-template-compiles-to-a-flow-of-user-tasks
	 */
	#[Override]
	public function publishedFlowFor(array $document): string {
		$flows = $this->service(name: self::FLOW_SERVICE);
		$name  = (string)($document['name'] ?? '');
		foreach ($flows->findAll(limit: 500) as $flow) {
			if ((string)$flow->getName() === $name) {
				return (string)$flow->getUuid();
			}
		}

		$stored = $flows->save(data: $document);
		$class  = $this->optionsClass(name: self::PUBLISH_OPTIONS);
		$this->service(name: self::VERSION_SERVICE)->publish(
			flow: $stored,
			options: new $class(publishedBy: $this->userSession->getUser()?->getUID())
		);

		return (string)$stored->getUuid();
	}//end publishedFlowFor()

	/**
	 * Queue one run of a flow with its subject, and walk it to its first step now.
	 *
	 * Queued and then advanced inline, the way OpenRegister's own synchronous
	 * run does: the run record exists first, so the run log and retry see it.
	 * Left to the 60-second flow worker, the first approver's task appeared up
	 * to a minute (or, with no cron, never) after Send; the sender saw a route
	 * running with nobody asked. The first pass stops at the first user task,
	 * so this stays one short request.
	 *
	 * A run parked by OpenRegister (a delegation awaiting consent) is left
	 * parked. A first pass that fails is refused here, before the decision is
	 * marked running, so the proposal can be sent again.
	 *
	 * @param string              $flowId  The flow.
	 * @param string              $subject The subject's uuid.
	 * @param ApprovalFlowSubject $home    Where the subject lives; a decision by default.
	 *
	 * @return string The run's uuid.
	 *
	 * @throws RuntimeException When OpenRegister refuses the run or its first pass fails.
	 *
	 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-002-sending-a-proposal-starts-one-flow-run-with-the-decision-as-its-subject
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	#[Override]
	public function startRun(string $flowId, string $subject, ApprovalFlowSubject $home=new ApprovalFlowSubject()): string {
		$class = $this->optionsClass(name: self::QUEUE_OPTIONS);
		$options = new $class(
			subject: ['uuid' => $subject, 'register' => $home->register, 'schema' => $home->schema],
			trigger: 'manual',
			context: ['source' => 'decidiq-approval-route'],
			user: $this->userSession->getUser()?->getUID()
		);

		$run = $this->service(name: self::RUN_SERVICE)->queueRun(flowId: $flowId, options: $options);
		if ((string)$run->getStatus() === self::STATUS_QUEUED) {
			$run = $this->service(name: self::ADVANCER)->advance(run: $run, rethrow: false);
		}

		if ((string)$run->getStatus() === self::STATUS_FAILED) {
			throw new RuntimeException(sprintf('The approval route could not start: %s', (string)$run->getError()));
		}

		return (string)$run->getUuid();
	}//end startRun()

	/**
	 * A subject's register and schema, with the route and send fields its schema declares.
	 *
	 * Read through OpenRegister's SchemaMapper by slug. A schema that cannot be
	 * read declares nothing, so the flow writes nothing onto the subject rather
	 * than a field OpenRegister would refuse.
	 *
	 * @param string $register The subject's register slug.
	 * @param string $schema   The subject's schema slug.
	 *
	 * @return ApprovalFlowSubject The subject.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	#[Override]
	public function subjectOf(string $register, string $schema): ApprovalFlowSubject {
		$properties = [];
		try {
			$found = $this->service(name: self::SCHEMA_MAPPER)->find($schema);
			if (is_object($found) === true && method_exists($found, 'getProperties') === true) {
				$properties = array_keys((array)$found->getProperties());
			}
		} catch (Throwable $e) {
			$properties = [];
		}

		return new ApprovalFlowSubject(register: $register, schema: $schema, properties: array_map('strval', $properties));
	}//end subjectOf()

	/**
	 * The open tasks approval-route runs raised on one subject.
	 *
	 * @param string $subject The subject's uuid.
	 *
	 * @return list<array{run: string, flow: string, node: string, title: string, assignee: string, dueAt: string}> The open tasks.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	#[Override]
	public function openRouteTasksOn(string $subject): array {
		$open = [];
		foreach ($this->routeTasksOn(subject: $subject) as $task) {
			if ($task['terminal'] === false) {
				$open[] = self::openTaskRow(task: $task);
			}
		}

		return $open;
	}//end openRouteTasksOn()

	/**
	 * The contract's row shape of an open task; the full row is routeTasksOn()'s.
	 *
	 * @param array<string, mixed> $task A task row from routeTasksOn().
	 *
	 * @return array{run: string, flow: string, node: string, title: string, assignee: string, dueAt: string}
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	private static function openTaskRow(array $task): array {
		return [
			'run'      => (string)$task['run'],
			'flow'     => (string)$task['flow'],
			'node'     => (string)$task['node'],
			'title'    => (string)$task['title'],
			'assignee' => (string)$task['assignee'],
			'dueAt'    => (string)$task['dueAt'],
		];
	}//end openTaskRow()

	/**
	 * Every task approval-route runs raised on one subject, open and finished, oldest first.
	 *
	 * An OpenRegister without a task store has never run a route as a flow, so
	 * it answers none. Any other failure is thrown: a clearance answer that
	 * could not read the run must not read as cleared.
	 *
	 * @param string $subject The subject's uuid.
	 *
	 * @return list<array<string, mixed>> The tasks.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	#[Override]
	public function routeTasksOn(string $subject): array {
		if (trim($subject) === '' || class_exists(self::TASK_MAPPER) === false) {
			return [];
		}

		$flowNames = [];
		$rows      = [];
		foreach ($this->service(name: self::TASK_MAPPER)->findByObjectUuid($subject) as $task) {
			$run = (string)$task->getRunUuid();
			if ($run === '') {
				continue;
			}

			if (array_key_exists($run, $flowNames) === false) {
				$flowNames[$run] = $this->flowNameOfRun(run: $run);
			}

			if (str_starts_with($flowNames[$run], ApprovalRouteFlowCompiler::FLOW_NAME_PREFIX) === false) {
				continue;
			}

			$rows[] = [
				'uuid'      => (string)$task->getUuid(),
				'run'       => $run,
				'flow'      => $flowNames[$run],
				'node'      => (string)$task->getNodeId(),
				'title'     => (string)$task->getTitle(),
				'assignee'  => (string)$task->getAssignee(),
				'dueAt'     => self::moment(value: $task->getDueAt()),
				'terminal'  => ($task->getIsTerminal() === true),
				'outcome'   => (string)$task->getOutcome(),
				'decidedBy' => (string)$task->getCompletedBy(),
				'decidedAt' => self::moment(value: $task->getCompletedAt()),
				'comment'   => (string)$task->getComment(),
				'lapsed'    => ((array)($task->getMetadata() ?? []))['timedOut'] ?? false,
				'createdAt' => self::moment(value: $task->getCreated()),
				'candidates' => array_values(array_map('strval', (array)($task->getCandidateUsers() ?? []))),
				'outcomes'  => array_values(array_map('strval', (array)(((array)($task->getMetadata() ?? []))['outcomes'] ?? []))),
			];
		}//end foreach

		return array_merge($rows, $this->waitingWithoutTask(subject: $subject, rows: $rows));
	}//end routeTasksOn()

	/**
	 * The `<run>|<node>` keys of the task rows that are still open.
	 *
	 * @param list<array<string, mixed>> $rows The task rows already read.
	 *
	 * @return array<string, true> The open node keys.
	 */
	private function openNodeKeys(array $rows): array {
		$open = [];
		foreach ($rows as $row) {
			if ($row['terminal'] === false) {
				$open[$row['run'].'|'.$row['node']] = true;
			}
		}

		return $open;
	}

	/**
	 * Node id to label for a flow's nodes.
	 *
	 * @param array<array-key, mixed> $nodes The flow's nodes.
	 *
	 * @return array<string, string> The labels by node id.
	 */
	private function nodeLabels(array $nodes): array {
		$labels = [];
		foreach ($nodes as $node) {
			$labels[(string)($node['id'] ?? '')] = (string)($node['label'] ?? '');
		}

		return $labels;
	}

	/**
	 * The steps an approval run waits on that have no task: a committee step waits on a meeting, not a person.
	 *
	 * Read from the subject's active approval runs: every step node holding a
	 * token with no open task of that run is a step still waiting, in the shape
	 * of a task row with an empty `uuid` and `waitingOn: committee`, and the
	 * agenda item the step put the subject on, when it has one.
	 *
	 * @param string                     $subject The subject's uuid.
	 * @param list<array<string, mixed>> $rows    The task rows already read.
	 *
	 * @return list<array<string, mixed>> The waiting steps.
	 */
	private function waitingWithoutTask(string $subject, array $rows): array {
		$scopeClass = 'OCA\\OpenRegister\\Db\\FlowRunSubjectScope';
		if (class_exists($scopeClass) === false) {
			return [];
		}

		$openNodes = $this->openNodeKeys(rows: $rows);
		$waiting   = [];
		foreach ($this->service(name: self::RUN_MAPPER)->findActive(new $scopeClass(subject: $subject)) as $run) {
			$waiting = [...$waiting, ...$this->waitingStepsOfRun(run: $run, openNodes: $openNodes)];
		}

		return $waiting;
	}//end waitingWithoutTask()

	/**
	 * The steps one approval run holds a token on without an open task.
	 *
	 * @param object             $run       The flow run.
	 * @param array<string,bool> $openNodes The `run|node` keys that have an open task.
	 *
	 * @return list<array<string, mixed>> The waiting steps, as task rows.
	 */
	private function waitingStepsOfRun(object $run, array $openNodes): array {
		$flow = $this->approvalFlowOf(run: $run);
		if ($flow === null) {
			return [];
		}

		$at = $this->runAt(run: $run, flow: $flow);
		return array_map(
			fn (string $node): array => self::committeeRow(at: $at, node: $node),
			self::untaskedSteps(run: $run, openNodes: $openNodes)
		);
	}//end waitingStepsOfRun()

	/**
	 * What every committee row of one run shares: its id, its flow's name, the node labels and the resume state.
	 *
	 * @param object $run  The flow run.
	 * @param object $flow The run's approval-route flow.
	 *
	 * @return array<string, mixed> The shared fields.
	 */
	private function runAt(object $run, object $flow): array {
		return [
			'run'    => (string)$run->getUuid(),
			'flow'   => (string)$flow->getName(),
			'labels' => $this->nodeLabels(nodes: (array)($flow->getNodes() ?? [])),
			'resume' => (array)(((array)($run->getContext() ?? []))['resumeState'] ?? []),
		];
	}//end runAt()

	/**
	 * The approval steps a run holds a token on that have no open task.
	 *
	 * @param object             $run       The flow run.
	 * @param array<string,bool> $openNodes The `run|node` keys that have an open task.
	 *
	 * @return list<string> The step node ids.
	 */
	private static function untaskedSteps(object $run, array $openNodes): array {
		$runId = (string)$run->getUuid();
		$steps = [];
		foreach (array_keys((array)($run->getMarking() ?? [])) as $node) {
			if (self::isUntaskedStep(node: (string)$node, hasTask: isset($openNodes[$runId.'|'.$node])) === true) {
				$steps[] = (string)$node;
			}
		}

		return $steps;
	}//end untaskedSteps()

	/**
	 * The run's flow when it is an approval-route flow, else null.
	 *
	 * @param object $run The flow run.
	 *
	 * @return object|null The flow.
	 */
	private function approvalFlowOf(object $run): ?object {
		$flow = $this->flowOfRun(flowId: (string)$run->getFlowId());
		if ($flow === null || str_starts_with((string)$flow->getName(), ApprovalRouteFlowCompiler::FLOW_NAME_PREFIX) === false) {
			return null;
		}

		return $flow;
	}//end approvalFlowOf()

	/**
	 * Whether a marked node is an approval step that waits without a task.
	 *
	 * @param string $node    The node id.
	 * @param bool   $hasTask Whether the run has an open task on it.
	 *
	 * @return bool True for a `step-<n>-<m>` node with no open task.
	 */
	private static function isUntaskedStep(string $node, bool $hasTask): bool {
		return $hasTask === false && preg_match('/^step-\d+-\d+$/', $node) === 1;
	}//end isUntaskedStep()

	/**
	 * One waiting committee step, in the shape of a task row.
	 *
	 * @param array<string, mixed> $at   The run, its flow name, node labels and resume state.
	 * @param string               $node The step's node id.
	 *
	 * @return array<string, mixed> The row.
	 */
	private static function committeeRow(array $at, string $node): array {
		$resume = (array)($at['resume'][$node] ?? []);
		return array_replace(
			self::UNTASKED_ROW,
			[
				'run'        => $at['run'],
				'flow'       => $at['flow'],
				'node'       => $node,
				'title'      => (string)($at['labels'][$node] ?? ''),
				'agendaItem' => (string)($resume['agendaItem'] ?? ''),
			]
		);
	}//end committeeRow()

	/**
	 * A run's flow entity, or null when it is gone.
	 *
	 * @param string $flowId The flow's uuid.
	 *
	 * @return object|null The flow.
	 */
	private function flowOfRun(string $flowId): ?object {
		try {
			return $this->service(name: self::FLOW_MAPPER)->findByUuid($flowId);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return null;
		}
	}//end flowOfRun()

	/**
	 * The subject of an approval-route run, or null for any other run.
	 *
	 * @param string $run The run's uuid.
	 *
	 * @return array{subject: string, schema: string, flow: string}|null The run's subject, its schema and its flow's name.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	#[Override]
	public function approvalRunSubject(string $run): ?array {
		if (trim($run) === '' || class_exists(self::RUN_MAPPER) === false) {
			return null;
		}

		$flow = $this->flowNameOfRun(run: $run);
		if (str_starts_with($flow, ApprovalRouteFlowCompiler::FLOW_NAME_PREFIX) === false) {
			return null;
		}

		$found   = $this->service(name: self::RUN_MAPPER)->findByUuid($run);
		$subject = (string)$found->getSubjectUuid();
		if ($subject === '') {
			return null;
		}

		return ['subject' => $subject, 'schema' => (string)$found->getSubjectSchema(), 'flow' => $flow];
	}//end approvalRunSubject()

	/**
	 * Complete a step task as a named person, the way the task inbox completes it.
	 *
	 * @param string               $task    The task's uuid.
	 * @param string               $outcome The outcome.
	 * @param string               $comment The reason.
	 * @param array<string, mixed> $answers Form answers, such as `returnToStep`.
	 * @param string               $actor   Who completes it.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When OpenRegister refuses the completion.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	#[Override]
	public function completeTask(string $task, string $outcome, string $comment, array $answers, string $actor): void {
		$answerClass  = $this->optionsClass(name: self::TASK_ANSWER);
		$requestClass = $this->optionsClass(name: self::COMPLETION_REQ);

		$comment = trim($comment);
		if ($comment === '') {
			$comment = null;
		}

		$this->service(name: self::COMPLETION)->complete(
			new $requestClass(
				uuid: $task,
				answer: new $answerClass(outcome: $outcome, resultText: null, comment: $comment),
				data: $answers
			),
			$actor
		);
	}//end completeTask()

	/**
	 * Hand a step task to a mandated delegate, in the name of the person it waits on.
	 *
	 * @param string $task     The task's uuid.
	 * @param string $delegate Who signs under the mandate.
	 * @param string $mandate  The mandate reference relied on.
	 * @param string $assignee The person the task waits on.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When OpenRegister refuses the delegation.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	#[Override]
	public function delegateTask(string $task, string $delegate, string $mandate, string $assignee): void {
		$refClass        = $this->optionsClass(name: self::TASK_ACTOR_REF);
		$delegationClass = $this->optionsClass(name: self::TASK_DELEGATION);

		$this->service(name: self::TASK_SERVICE)->delegate(
			new $refClass(uuid: $task, actor: $assignee),
			new $delegationClass(delegate: $delegate, mandate: $mandate)
		);
	}//end delegateTask()

	/**
	 * A task's moment as ISO 8601, or '' when it has none.
	 *
	 * @param mixed $value The getter's value.
	 *
	 * @return string The moment.
	 */
	private static function moment(mixed $value): string {
		if ($value instanceof DateTimeInterface) {
			return $value->format(DateTimeInterface::ATOM);
		}

		return '';
	}//end moment()

	/**
	 * The name of the flow a run runs, or '' when the run or its flow is gone.
	 *
	 * Read through the mappers, not the caller-scoped flow service: whether a
	 * subject waits on a route does not depend on whether the asker may open
	 * the route's flow, and a flow hidden from the asker must not clear it.
	 *
	 * @param string $run The run's uuid.
	 *
	 * @return string The flow's name.
	 */
	private function flowNameOfRun(string $run): string {
		try {
			$flowId = (string)$this->service(name: self::RUN_MAPPER)->findByUuid($run)->getFlowId();
			return (string)$this->service(name: self::FLOW_MAPPER)->findByUuid($flowId)->getName();
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return '';
		}
	}//end flowNameOfRun()

	/**
	 * One of OpenRegister's flow option classes, by name.
	 *
	 * @param string $name The class.
	 *
	 * @return string The class, known to exist.
	 *
	 * @throws RuntimeException When OpenRegister does not provide it.
	 */
	private function optionsClass(string $name): string {
		if (class_exists($name) === false) {
			throw new RuntimeException(sprintf('The installed OpenRegister has no %s, so approval routes cannot run as flows.', $name));
		}

		return $name;
	}//end optionsClass()

	/**
	 * One of OpenRegister's flow services.
	 *
	 * @param string $name The service class or interface.
	 *
	 * @return object The service.
	 *
	 * @throws RuntimeException When OpenRegister does not provide it.
	 */
	private function service(string $name): object {
		if (class_exists($name) === false && interface_exists($name) === false) {
			throw new RuntimeException(sprintf('The installed OpenRegister has no %s, so approval routes cannot run as flows.', $name));
		}

		return $this->container->get($name);
	}//end service()
}//end class
