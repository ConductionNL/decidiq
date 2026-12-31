<?php

/**
 * Decidiq request-decision flow node.
 *
 * @category Flow
 * @package  OCA\Decidiq\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/flow-request-decision/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Flow;

use DateTime;
use OCA\Decidiq\Kernel\Contracts\FlowDecisionServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCP\IL10N;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Ask decidiq for a decision about the flow's object, and wait for it.
 *
 * The successor of dossiq's `dossiq.requestDecision`, contributed by the app
 * that owns deciding. It accepts that node's config keys name for name and
 * writes the same output, so dossiq's flows move onto it one to one. What it
 * does differently is listed in the change's proposal: the subject comes from
 * the item rather than a hardcoded case, and each step gets its own decision.
 *
 * 🔴 IT FAILS CLOSED. A raise that does not produce a decision fails the step.
 * Carrying on would let a later step assume an approval nobody gave.
 *
 * 🔴 THE DECISION DECIDES, NOT THE SIGNAL. Every re-entry, whether a wake from
 * {@see \OCA\Decidiq\Listener\FlowDecisionConcludedListener} or a heartbeat
 * with nothing in hand, reads the decision back and routes on its state. A
 * conclusion whose wake was lost is therefore recovered on the next heartbeat
 * instead of wedging the run, and a wake can never answer for an open decision.
 *
 * 🔴 UNREADABLE IS NOT GONE. A read that could not be answered buys another
 * heartbeat; only an answered "no such decision" fails the step.
 *
 * @spec openspec/specs/flow-request-decision/spec.md
 *
 * @psalm-api Reached through ICallFlowNode, so psalm sees no caller of its public methods.
 */
class DecidiqRequestDecisionNode implements ICallFlowNode, IFlowNodeConfigKeys {
	use HeartbeatFlowNode;


	/**
	 * The catalogue id. Fixed: dossiq's repair step rewrites flows onto it.
	 *
	 * @var string
	 */
	public const NODE_ID = 'decidiq.request-decision';

	/**
	 * The item key the outcome lands under when the step names none.
	 *
	 * @var string
	 */
	public const DEFAULT_SIGNAL_KEY = 'decisionOutcome';

	/**
	 * The decision type when the step names none.
	 *
	 * @var string
	 */
	public const DEFAULT_DECISION_TYPE = 'advice';

	/**
	 * Minutes between heartbeats when the step names none. A decision convenes
	 * people, so a half-hourly safety net would be noise.
	 *
	 * @var integer
	 */
	private const DEFAULT_HEARTBEAT_MINUTES = 120;

	/**
	 * The shortest heartbeat honoured.
	 *
	 * @var integer
	 */
	private const MIN_HEARTBEAT_MINUTES = 15;

	/**
	 * The config vocabulary: `dossiq.requestDecision`'s, plus `governanceBody`,
	 * the body that decides (REQ-FRD-007).
	 *
	 * @var array<int, string>
	 */
	private const CONFIG_KEYS = ['question', 'decisionType', 'advisor', 'signalKey', 'heartbeatMinutes', 'governanceBody'];

	/**
	 * Constructor.
	 *
	 * @param FlowDecisionServiceInterface $decisions Raises and reads back the decision
	 * @param IL10N $l10n The localisation service
	 * @param LoggerInterface $logger The logger
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-001-decidiq-contributes-a-request-decision-node
	 */
	public function __construct(
		private readonly FlowDecisionServiceInterface $decisions,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The node's display name.
	 *
	 * @return string The translated name
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-001-decidiq-contributes-a-request-decision-node
	 */
	#[Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Request a decision');
	}//end getDisplayName()

	/**
	 * What the node does.
	 *
	 * @return string The translated description
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-001-decidiq-contributes-a-request-decision-node
	 */
	#[Override]
	public function getDescription(): string {
		return $this->l10n->t('Ask Decidiq to decide about this item, and pause the flow until it has.');
	}//end getDescription()

	/**
	 * The node's icon.
	 *
	 * @return string The icon name
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-001-decidiq-contributes-a-request-decision-node
	 */
	#[Override]
	public function getIcon(): string {
		return 'gavel';
	}//end getIcon()

	/**
	 * Refuse a decision request with no question.
	 *
	 * @param array $config The step configuration
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the question is missing
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-001-decidiq-contributes-a-request-decision-node
	 */
	#[Override]
	public function validateConfig(array $config): void {
		if (trim((string)($config['question'] ?? '')) === '') {
			throw new UnexpectedValueException(
				$this->l10n->t('Say what is being decided, or the decision cannot be presented.')
			);
		}
	}//end validateConfig()

	/**
	 * Raise the decision on the first pass; on every later pass, read it back.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run-level metadata
	 *
	 * @return array The items, each carrying the outcome
	 *
	 * @throws FlowSuspension While the decision is outstanding, or unreadable
	 * @throws RuntimeException When the node has no resume slot, the raise
	 *                          fails, or the decision was refused, gone or withdrawn
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-002-the-decision-is-about-the-object-the-flow-carries
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-004-the-step-advances-on-its-decision-not-on-a-signal
	 */
	#[Override]
	public function execute(FlowNodeCall $call): array {
		$items   = $call->items;
		$config  = $call->config;
		$context = $call->context;
		$this->validateConfig(config: $config);

		$resume = ($context[FlowNodeResumeState::CONTEXT_KEY] ?? null);
		if (($resume instanceof FlowNodeResumeState) === false) {
			// No slot means nowhere to record the ref: every heartbeat would
			// raise ANOTHER decision and nothing could name the one to read.
			throw new RuntimeException(self::NODE_ID . ' requires a node resume slot');
		}

		$ref = trim((string)$resume->get(key: 'decisionRef', default: ''));
		if ($ref === '') {
			$this->raise(items: $items, config: $config, context: $context, resume: $resume);

			throw $this->suspension(config: $config);
		}

		return $this->onReEntry(call: $call, resume: $resume, ref: $ref);
	}//end execute()

	/**
	 * Read the decision back and act on its state.
	 *
	 * DECIDED advances; OPEN and UNREADABLE suspend without touching the slot;
	 * WITHDRAWN, GONE and REFUSED fail, because no number of heartbeats changes
	 * any of them.
	 *
	 * @param FlowNodeCall        $call   The node call: input items, step configuration and run-level metadata
	 * @param FlowNodeResumeState $resume This node's resume slot
	 * @param string              $ref    The decision this node raised
	 *
	 * @return array The items, each carrying the outcome
	 *
	 * @throws FlowSuspension While the decision is outstanding, or unreadable
	 * @throws RuntimeException When the read is refused, or the decision is gone or withdrawn
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-004-the-step-advances-on-its-decision-not-on-a-signal
	 */
	private function onReEntry(FlowNodeCall $call, FlowNodeResumeState $resume, string $ref): array {
		$config  = $call->config;
		$context = $call->context;
		$actor   = $this->actorOrWait(context: $context, config: $config, ref: $ref, resume: $resume);
		$read = $this->readOrWait(ref: $ref, actor: $actor, config: $config, resume: $resume);
		$this->failOnDeadEnd(state: $read['state'], ref: $ref, actor: $actor);

		if ($read['state'] !== FlowDecisionServiceInterface::STATE_DECIDED) {
			// Still open. Suspend again, and do NOT touch the slot.
			throw $this->suspension(config: $config);
		}

		return $this->placeOutcome(
			items: $call->items,
			config: $config,
			outcome: $this->outcomeFor(read: $read, ref: $ref, context: $context, resume: $resume)
		);
	}//end onReEntry()

	/**
	 * The acting identity of the run, or a suspension (logged) when it names none.
	 *
	 * @param array<string, mixed> $context The flow context
	 * @param array<string, mixed> $config  The node's configuration
	 * @param string               $ref     The decision id
	 * @param FlowNodeResumeState  $resume  The node's resume state
	 *
	 * @return string The acting identity
	 */
	private function actorOrWait(array $context, array $config, string $ref, FlowNodeResumeState $resume): string {
		$actor = $this->actorFor(context: $context, resume: $resume);
		if ($actor === '') {
			$this->logger->warning(
				'Decidiq request-decision: this run names no acting identity, so decision ' . $ref
					. ' cannot be read back; waiting for its conclusion instead',
				['node' => $resume->nodeId()]
			);

			throw $this->suspension(config: $config);
		}

		return $actor;
	}//end actorOrWait()

	/**
	 * Read the decision back, or suspend for another heartbeat when it cannot be read.
	 *
	 * @param string               $ref    The decision id
	 * @param string               $actor  The acting identity
	 * @param array<string, mixed> $config The node's configuration
	 * @param FlowNodeResumeState  $resume The node's resume state
	 *
	 * @return array<string, mixed> What the decision service read
	 */
	private function readOrWait(string $ref, string $actor, array $config, FlowNodeResumeState $resume): array {
		$read = $this->decisions->readState(decisionId: $ref, actorId: $actor);
		if ($read['state'] === FlowDecisionServiceInterface::STATE_UNREADABLE) {
			$this->logger->warning(
				'Decidiq request-decision: could not read decision ' . $ref . '; waiting another heartbeat',
				['node' => $resume->nodeId(), 'actor' => $actor]
			);

			throw $this->suspension(config: $config);
		}

		return $read;
	}//end readOrWait()

	/**
	 * Fail the step on a state no heartbeat can change.
	 *
	 * @param string $state The read state
	 * @param string $ref The decision this node raised
	 * @param string $actor The identity the read was scoped to
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the state is refused, gone or withdrawn
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-004-the-step-advances-on-its-decision-not-on-a-signal
	 */
	private function failOnDeadEnd(string $state, string $ref, string $actor): void {
		if ($state === FlowDecisionServiceInterface::STATE_REFUSED) {
			throw new RuntimeException(
				sprintf(
					'Decidiq refused to report decision %s to "%s", the identity this run raised it as, '
						. 'so %s cannot tell whether it was taken.',
					$ref,
					$actor,
					self::NODE_ID
				)
			);
		}

		if ($state === FlowDecisionServiceInterface::STATE_GONE) {
			throw new RuntimeException(
				sprintf('Decision %s, which %s was waiting on, no longer exists.', $ref, self::NODE_ID)
			);
		}

		if ($state === FlowDecisionServiceInterface::STATE_WITHDRAWN) {
			throw new RuntimeException(
				sprintf('Decision %s was withdrawn, so the question %s asked will never be answered.', $ref, self::NODE_ID)
			);
		}
	}//end failOnDeadEnd()

	/**
	 * The identity the read back is scoped to: the one that raised it.
	 *
	 * Decidiq stamps a decision's owner from the uid that saved it, so reading
	 * as anybody else is refused. The run's current identity is the fallback
	 * for a slot that recorded none.
	 *
	 * @param array $context Run-level metadata
	 * @param FlowNodeResumeState $resume This node's resume slot
	 *
	 * @return string The uid, or '' when this run names none
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-004-the-step-advances-on-its-decision-not-on-a-signal
	 */
	private function actorFor(array $context, FlowNodeResumeState $resume): string {
		$recorded = trim((string)$resume->get(key: 'raisedBy', default: ''));
		if ($recorded !== '') {
			return $recorded;
		}

		return trim((string)($context[FlowRunService::RUN_AS_CONTEXT_KEY] ?? ''));
	}//end actorFor()

	/**
	 * The outcome the flow routes on, taken from the decision.
	 *
	 * The decision's fields are written LAST so a wake's payload can add
	 * detail and never override the answer. `recovered` records that no wake
	 * was in hand, so a run advanced by its heartbeat can be found afterwards.
	 *
	 * @param array{state: string, status: string, envelope: array<string, mixed>} $read The read answer
	 * @param string $ref The decision this node raised
	 * @param array $context Run-level metadata
	 * @param FlowNodeResumeState $resume This node's resume slot
	 *
	 * @return array<string, mixed> The outcome bag
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-005-the-output-matches-dossiqrequestdecision
	 */
	private function outcomeFor(array $read, string $ref, array $context, FlowNodeResumeState $resume): array {
		$signal = ($context[FlowRunService::SIGNAL_CONTEXT_KEY] ?? null);
		if (is_array($signal) === false) {
			$signal = [];
		}

		$status = $read['status'];
		$envelope = $read['envelope'];
		$recovered = ($signal === []);
		if ($recovered === true) {
			$this->logger->info(
				'Decidiq request-decision: a heartbeat delivered the outcome of decision ' . $ref
					. '; its conclusion never reached the run',
				['node' => $resume->nodeId(), 'status' => $status]
			);
		}

		return array_merge(
			$signal,
			[
				'decision' => $status,
				'status' => $status,
				'decisionRef' => $ref,
				'node' => $resume->nodeId(),
				'decidedAt' => (string)($envelope['decidedAt'] ?? ''),
				'signed' => (bool)($envelope['signed'] ?? false),
				'recovered' => $recovered,
			]
		);
	}//end outcomeFor()

	/**
	 * Write the outcome onto every item, under the configured key.
	 *
	 * @param array $items The items to pass on
	 * @param array $config The step configuration
	 * @param array<string, mixed> $outcome The outcome bag
	 *
	 * @return array The items, each carrying the outcome
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-005-the-output-matches-dossiqrequestdecision
	 */
	private function placeOutcome(array $items, array $config, array $outcome): array {
		$key = trim((string)($config['signalKey'] ?? ''));
		if ($key === '') {
			$key = self::DEFAULT_SIGNAL_KEY;
		}

		return self::withOutcome(items: $items, key: $key, outcome: $outcome);
	}//end placeOutcome()

	/**
	 * Raise the decision once, and remember which one it is.
	 *
	 * @param array $items The input items; the first carries the object
	 * @param array $config The step configuration
	 * @param array $context Run-level metadata
	 * @param FlowNodeResumeState $resume This node's resume slot
	 *
	 * @return void
	 *
	 * @throws RuntimeException When there is no object, or the decision cannot be raised
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-002-the-decision-is-about-the-object-the-flow-carries
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-003-the-step-fails-closed
	 */
	private function raise(array $items, array $config, array $context, FlowNodeResumeState $resume): void {
		$subject = $this->subjectOf(items: $items);
		if ($subject['subjectId'] === '') {
			throw new RuntimeException(self::NODE_ID . ' had no object to decide on');
		}

		$request = $this->decisionRequest(config: $config, context: $context);
		$request['subject'] = $subject;
		$request['externalReference'] = $this->externalReference(context: $context, resume: $resume, subjectId: $subject['subjectId']);
		$request['governanceBody']    = $this->governanceBodyFor(items: $items, config: $config);

		$request['decisionRef'] = $this->raiseOrStop(request: $request);
		$this->suspendOn(resume: $resume, raised: $request);
	}//end raise()

	/**
	 * What the step asks: the decision type, the question and who asks it.
	 *
	 * @param array $config  The step configuration
	 * @param array $context Run-level metadata
	 *
	 * @return array{decisionType: string, context: array{question: string, advisor: string}, actorId: string}
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-002-the-decision-is-about-the-object-the-flow-carries
	 */
	private function decisionRequest(array $config, array $context): array {
		$decisionType = trim((string)($config['decisionType'] ?? ''));
		if ($decisionType === '') {
			$decisionType = self::DEFAULT_DECISION_TYPE;
		}

		return [
			'decisionType' => $decisionType,
			'context'      => [
				'question' => trim((string)($config['question'] ?? '')),
				'advisor'  => trim((string)($config['advisor'] ?? '')),
			],
			'actorId'      => trim((string)($context[FlowRunService::RUN_AS_CONTEXT_KEY] ?? '')),
		];
	}//end decisionRequest()

	/**
	 * Raise the decision, or stop the run.
	 *
	 * Runs under the run's `runAs`: OpenRegister's RegistryStepDispatcher
	 * executes every contributed node inside ObjectService::runAs(), so the
	 * decision's owner is the run's acting identity, which is the identity the
	 * read back names.
	 *
	 * @param array $request The decision request, as {@see raise()} builds it
	 *
	 * @return string The decision reference
	 *
	 * @throws RuntimeException When the decision cannot be raised
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-003-the-step-fails-closed
	 */
	private function raiseOrStop(array $request): string {
		try {
			return $this->decisions->raise(
				decisionType: $request['decisionType'],
				externalReference: $request['externalReference'],
				subject: $request['subject'],
				context: $request['context'],
				actorId: $request['actorId'],
				governanceBody: $request['governanceBody']
			);
		} catch (Throwable $e) {
			throw $this->raiseFailed(subjectId: $request['subject']['subjectId'], error: $e);
		}
	}//end raiseOrStop()

	/**
	 * Log a failed raise and name it as the reason the run stops.
	 *
	 * NOT swallowed: softening a failed raise would let the run proceed past a
	 * decision nobody made.
	 *
	 * @param string    $subjectId The object the decision was about
	 * @param Throwable $error     Why the raise failed
	 *
	 * @return RuntimeException The exception that stops the run
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-003-the-step-fails-closed
	 */
	private function raiseFailed(string $subjectId, Throwable $error): RuntimeException {
		$this->logger->error(
			'Decidiq request-decision: could not raise the decision; the run stops here',
			['subject' => $subjectId, 'error' => $error->getMessage()]
		);

		return new RuntimeException('decision_could_not_be_raised: ' . $error->getMessage(), 0, $error);
	}//end raiseFailed()

	/**
	 * Remember which decision was raised, so the run resumes on it.
	 *
	 * @param FlowNodeResumeState $resume This node's resume slot
	 * @param array               $raised The request, with its `decisionRef`
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-002-the-decision-is-about-the-object-the-flow-carries
	 */
	private function suspendOn(FlowNodeResumeState $resume, array $raised): void {
		$slot = [
			'decisionRef' => $raised['decisionRef'],
			'askedAt'     => (new DateTime())->format('c'),
			'question'    => $raised['context']['question'],
		];

		// Recorded only when the run names one, so a run naming none falls
		// back to its live `runAs` rather than to a stored empty string.
		if ($raised['actorId'] !== '') {
			$slot['raisedBy'] = $raised['actorId'];
		}

		$resume->merge(values: $slot);

		$this->logger->info(
			'Decidiq request-decision: raised decision ' . $raised['decisionRef'] . ' and suspended the run',
			['subject' => $raised['subject']['subjectId'], 'node' => $resume->nodeId()]
		);
	}//end suspendOn()

	/**
	 * The governance body that decides: the step's, else the object's own.
	 *
	 * The step's `governanceBody` wins, so a flow author names the deciding
	 * body where the step is configured (dossiq: the body its case type
	 * declares, decision 30 Nov 2026). Without it, an object that carries its
	 * own `governanceBody` (an id, or the body expanded) names it. With
	 * neither, '' is returned and the decision stays in the fail-closed
	 * restricted domain, whose refusal names the missing body: no access is
	 * widened by default.
	 *
	 * @param array $items The input items; the first carries the object
	 * @param array $config The step configuration
	 *
	 * @return string The governance body id, or ''
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-007-the-step-names-the-body-that-decides
	 */
	private function governanceBodyFor(array $items, array $config): string {
		$configured = $this->bodyIdOf(value: ($config['governanceBody'] ?? ''));
		if ($configured !== '') {
			return $configured;
		}

		$first = ($items[0] ?? null);
		if (is_array($first) === false) {
			return '';
		}

		return $this->bodyIdOf(value: (((array)($first['json'] ?? []))['governanceBody'] ?? ''));
	}//end governanceBodyFor()

	/**
	 * A governance body reference as its id, expanded or not.
	 *
	 * @param mixed $value An id, or the body expanded
	 *
	 * @return string The id, or '' when there is none
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-007-the-step-names-the-body-that-decides
	 */
	private function bodyIdOf(mixed $value): string {
		if (is_array($value) === true) {
			return $this->firstString(candidates: [($value['id'] ?? null), ($value['uuid'] ?? null)]);
		}

		return $this->firstString(candidates: [$value]);
	}//end bodyIdOf()

	/**
	 * The reference that makes this step's decision its own.
	 *
	 * `flow-run:<runUuid>:<nodeId>`. It is part of decidiq's idempotency key,
	 * so two decision steps on one object each get their own decision, and a
	 * raise retried after a crash finds the one it already made. It also names
	 * the run for {@see \OCA\Decidiq\Listener\FlowDecisionConcludedListener}.
	 * Without a run uuid (an engine that does not hand one) it falls back to
	 * the object id, which is what dossiq's node used.
	 *
	 * @param array $context Run-level metadata
	 * @param FlowNodeResumeState $resume This node's resume slot
	 * @param string $subjectId The object the decision is about
	 *
	 * @return string The external reference
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-002-the-decision-is-about-the-object-the-flow-carries
	 */
	private function externalReference(array $context, FlowNodeResumeState $resume, string $subjectId): string {
		$runUuid = trim((string)($context['runUuid'] ?? ''));
		if ($runUuid === '') {
			return $subjectId;
		}

		return $this->decisions->runReference(runUuid: $runUuid, nodeId: $resume->nodeId());
	}//end externalReference()

	/**
	 * The object the decision is about, read from the first item.
	 *
	 * Register and schema come from the item's `@self`, which is how
	 * OpenRegister serialises an object; either may arrive expanded as an
	 * array, in which case its slug (or id) names it. The id prefers `@self.id`
	 * and falls back to `id` and `uuid`, the order OpenRegister's own item
	 * identity uses. The label prefers the object's own title or name over
	 * `@self.name`, which defaults to the uuid.
	 *
	 * @param array $items The input items
	 *
	 * @return array{subjectRegister: string, subjectSchema: string, subjectId: string, subjectLabel: string} The subject
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-002-the-decision-is-about-the-object-the-flow-carries
	 */
	private function subjectOf(array $items): array {
		$json = self::itemJson(items: $items);
		$self = self::selfOf(json: $json);

		return [
			'subjectRegister' => $this->nameOf(value: ($self['register'] ?? '')),
			'subjectSchema' => $this->nameOf(value: ($self['schema'] ?? '')),
			'subjectId' => $this->firstString(
				candidates: [...self::valuesOf(from: $self, keys: ['id']), ...self::valuesOf(from: $json, keys: ['id', 'uuid'])]
			),
			'subjectLabel' => $this->firstString(
				candidates: [...self::valuesOf(from: $json, keys: ['title', 'name']), ...self::valuesOf(from: $self, keys: ['name'])]
			),
		];
	}//end subjectOf()

	/**
	 * The object the first input item carries; empty when there is none.
	 *
	 * @param array $items The input items
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-002-the-decision-is-about-the-object-the-flow-carries
	 */
	private static function itemJson(array $items): array {
		$first = ($items[0] ?? null);
		if (is_array($first) === false) {
			return [];
		}

		return (array)($first['json'] ?? []);
	}//end itemJson()

	/**
	 * The object's `@self` metadata; empty when it has none.
	 *
	 * @param array<string, mixed> $json The object
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-002-the-decision-is-about-the-object-the-flow-carries
	 */
	private static function selfOf(array $json): array {
		$self = ($json['@self'] ?? []);
		if (is_array($self) === false) {
			return [];
		}

		return $self;
	}//end selfOf()

	/**
	 * The values of the keys, in order, null where a key is unset.
	 *
	 * @param array<string, mixed> $from The array to read
	 * @param list<string>         $keys The keys
	 *
	 * @return list<mixed>
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-002-the-decision-is-about-the-object-the-flow-carries
	 */
	private static function valuesOf(array $from, array $keys): array {
		return array_map(static fn (string $key): mixed => ($from[$key] ?? null), $keys);
	}//end valuesOf()

	/**
	 * A register or schema reference as a string, expanded or not.
	 *
	 * @param mixed $value A slug, an id, or an expanded object
	 *
	 * @return string The slug or id, or '' when there is none
	 */
	private function nameOf(mixed $value): string {
		if (is_array($value) === true) {
			return $this->firstString(candidates: [($value['slug'] ?? null), ($value['id'] ?? null)]);
		}

		return $this->firstString(candidates: [$value]);
	}//end nameOf()

	/**
	 * The first non-empty scalar among the candidates, trimmed.
	 *
	 * @param array<int, mixed> $candidates Values in order of preference
	 *
	 * @return string The first usable value, or ''
	 */
	private function firstString(array $candidates): string {
		foreach ($candidates as $candidate) {
			if (is_scalar($candidate) === true && trim((string)$candidate) !== '') {
				return trim((string)$candidate);
			}
		}

		return '';
	}//end firstString()

	/**
	 * What the paused run waits for, for the suspension's reason.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return string The reason.
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-004-the-step-advances-on-its-decision-not-on-a-signal
	 */
	#[Override]
	protected function waitingFor(array $config): string {
		return sprintf('waiting for a decision: %s', trim((string)($config['question'] ?? '')));

	}//end waitingFor()
}//end class
