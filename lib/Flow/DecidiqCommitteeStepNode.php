<?php

/**
 * Decidiq committee-step flow node.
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
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Flow;

use DateTime;
use OCA\Decidiq\Service\ApprovalRouteFlowCompiler;
use OCA\Decidiq\Service\CommitteeMeetingAgenda;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCP\IL10N;
use OCP\WorkflowEngine\IManager;
use Psr\Log\LoggerInterface;
use RuntimeException;
use UnexpectedValueException;

/**
 * A committee step of an approval route: the subject goes on the committee's
 * next meeting, and the route waits for what the committee decides there.
 *
 * The first entry puts the subject on the agenda of the body's next regular
 * meeting that still takes items, records the agenda item in the node's resume
 * slot and suspends. A body with no such meeting yet keeps the step waiting:
 * every heartbeat tries again, so the subject lands on the first meeting that
 * is scheduled. Every later entry reads the body's decision on that agenda
 * item: `adopted` grants the step (`approved`), `rejected` rejects it, and
 * anything else waits another heartbeat. The outcome is written under the
 * step's `outcomeKey`, the same place a user task writes its own, so the
 * compiled exits route it.
 *
 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
 */
class DecidiqCommitteeStepNode implements ICallFlowNode, IFlowNodeConfigKeys {
	/**
	 * The catalogue id.
	 *
	 * @var string
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public const NODE_ID = 'decidiq.committee-step';

	/**
	 * Minutes between two looks at the committee's decision, when the step names none.
	 *
	 * @var int
	 */
	private const DEFAULT_HEARTBEAT_MINUTES = 60;

	/**
	 * The fewest minutes between two looks.
	 *
	 * @var int
	 */
	private const MIN_HEARTBEAT_MINUTES = 15;

	/**
	 * The config keys this node reads.
	 *
	 * @var list<string>
	 */
	private const CONFIG_KEYS = ['committeeBody', 'title', 'outcomeKey', 'heartbeatMinutes'];

	/**
	 * Constructor.
	 *
	 * @param CommitteeMeetingAgenda $agenda The committee's meetings and decisions.
	 * @param IL10N                  $l10n   Translates the node's catalogue texts.
	 * @param LoggerInterface        $logger The logger.
	 */
	public function __construct(
		private readonly CommitteeMeetingAgenda $agenda,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * This node's catalogue id.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function getId(): string {
		return self::NODE_ID;
	}//end getId()

	/**
	 * This node's name in the catalogue.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function getDisplayName(): string {
		return $this->l10n->t('Committee step');
	}//end getDisplayName()

	/**
	 * What this node does, for the catalogue.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function getDescription(): string {
		return $this->l10n->t('Put the item on the committee\'s next meeting, and pause the flow until the committee has decided.');
	}//end getDescription()

	/**
	 * The node's icon.
	 *
	 * @return string The icon name.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function getIcon(): string {
		return 'account-group';
	}//end getIcon()

	/**
	 * Where the node may be used.
	 *
	 * @param int $scope The workflow scope.
	 *
	 * @return bool True for admin and user flows.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function isAvailableForScope(int $scope): bool {
		return in_array($scope, [IManager::SCOPE_ADMIN, IManager::SCOPE_USER], true);
	}//end isAvailableForScope()

	/**
	 * The config keys this node reads.
	 *
	 * @return list<string> The keys.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function configKeys(): array {
		return self::CONFIG_KEYS;
	}//end configKeys()

	/**
	 * Refuse a step that names no committee or no outcome key.
	 *
	 * @param array<string, mixed> $config The step's config.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the committee or the outcome key is missing.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function validateConfig(array $config): void {
		if (CommitteeMeetingAgenda::refOf(value: ($config['committeeBody'] ?? null)) === '') {
			throw new UnexpectedValueException($this->l10n->t('Name the committee whose meeting decides this step.'));
		}

		if (trim((string)($config['outcomeKey'] ?? '')) === '') {
			throw new UnexpectedValueException($this->l10n->t('Name the key the committee\'s outcome is written under.'));
		}
	}//end validateConfig()

	/**
	 * Place the subject, or read the committee's decision on it.
	 *
	 * @param FlowNodeCall $call The call: the items, the step's config and the run context.
	 *
	 * @return array<int, mixed> The items, with the step's outcome once the committee decided.
	 *
	 * @throws FlowSuspension While the committee has not decided.
	 * @throws RuntimeException When the node has no resume slot or no subject.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	public function execute(FlowNodeCall $call): array {
		$config = $call->config;
		$this->validateConfig(config: $config);

		$resume = ($call->context[FlowNodeResumeState::CONTEXT_KEY] ?? null);
		if (($resume instanceof FlowNodeResumeState) === false) {
			// Without a slot every heartbeat would place the subject again.
			throw new RuntimeException(self::NODE_ID.' requires a node resume slot');
		}

		$item = trim((string)$resume->get(key: 'agendaItem', default: ''));
		if ($item === '') {
			$this->place(items: $call->items, config: $config, resume: $resume);
			throw $this->suspension(config: $config);
		}

		$outcome = $this->agenda->outcomeOn(agendaItemId: $item);
		if ($outcome === '') {
			throw $this->suspension(config: $config);
		}

		$granted = ApprovalRouteFlowCompiler::OUTCOME_REJECTED;
		if ($outcome === 'adopted') {
			$granted = ApprovalRouteFlowCompiler::OUTCOME_APPROVED;
		}

		return self::withOutcome(
			items: $call->items,
			key: trim((string)$config['outcomeKey']),
			outcome: ['outcome' => $granted, 'committeeOutcome' => $outcome, 'agendaItem' => $item]
		);
	}//end execute()

	/**
	 * Put the subject on the committee's next meeting, or leave the step waiting for one.
	 *
	 * @param array<int, mixed>   $items  The run's items; the first is the subject.
	 * @param array<string, mixed> $config The step's config.
	 * @param FlowNodeResumeState $resume The node's resume slot.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the run carries no subject.
	 */
	private function place(array $items, array $config, FlowNodeResumeState $resume): void {
		$json    = self::subjectJson(items: $items);
		$subject = self::subjectOf(json: $json);

		$body    = CommitteeMeetingAgenda::refOf(value: $config['committeeBody']);
		$meeting = $this->agenda->nextMeeting(bodyId: $body);
		if ($meeting === null) {
			$this->logger->info(
				'Decidiq committee step: the committee has no meeting that takes items yet; trying again next heartbeat',
				['body' => $body, 'subject' => $subject, 'node' => $resume->nodeId()]
			);
			return;
		}

		$placed = $this->agenda->placeOn(
			meeting: $meeting,
			title: self::titleFor(json: $json, config: $config),
			description: trim((string)($config['title'] ?? ''))
		);
		$resume->merge(
			values: [
				'agendaItem' => CommitteeMeetingAgenda::refOf(value: ($placed['id'] ?? ($placed['@self']['id'] ?? null))),
				'meeting'    => (string)$meeting['id'],
				'subject'    => $subject,
				'placedAt'   => (new DateTime())->format('c'),
			]
		);
	}//end place()

	/**
	 * The subject's object, as the run's first item carries it; empty when none.
	 *
	 * @param array<int, mixed> $items The run's items; the first is the subject.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	private static function subjectJson(array $items): array {
		if (is_array($items[0] ?? null) === false) {
			return [];
		}

		return (array)($items[0]['json'] ?? []);
	}//end subjectJson()

	/**
	 * The subject's id.
	 *
	 * @param array<string, mixed> $json The subject's object.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the run carries no subject.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	private static function subjectOf(array $json): string {
		$self    = (array)($json['@self'] ?? []);
		$subject = CommitteeMeetingAgenda::refOf(value: ($self['id'] ?? ($json['id'] ?? ($json['uuid'] ?? null))));
		if ($subject === '') {
			throw new RuntimeException(self::NODE_ID.' had no subject to put on the agenda');
		}

		return $subject;
	}//end subjectOf()

	/**
	 * The agenda item's title: the subject's own, else the step's configured one.
	 *
	 * @param array<string, mixed> $json   The subject's object.
	 * @param array<string, mixed> $config The step's config.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	private static function titleFor(array $json, array $config): string {
		$title = trim((string)($json['title'] ?? ''));
		if ($title === '') {
			return trim((string)($config['title'] ?? ''));
		}

		return $title;
	}//end titleFor()

	/**
	 * The items with the step's outcome written under its key.
	 *
	 * @param array<int, mixed>    $items   The items.
	 * @param string               $key     The step's outcome key.
	 * @param array<string, mixed> $outcome The outcome.
	 *
	 * @return array<int, mixed> The items.
	 */
	private static function withOutcome(array $items, string $key, array $outcome): array {
		$out = [];
		foreach ($items as $item) {
			if (is_array($item) === true) {
				$json         = (array)($item['json'] ?? []);
				$json[$key]   = $outcome;
				$item['json'] = $json;
			}

			$out[] = $item;
		}

		return $out;
	}//end withOutcome()

	/**
	 * Wait until the next look at the committee.
	 *
	 * @param array<string, mixed> $config The step's config.
	 *
	 * @return FlowSuspension The suspension.
	 */
	private function suspension(array $config): FlowSuspension {
		$minutes = (int)($config['heartbeatMinutes'] ?? self::DEFAULT_HEARTBEAT_MINUTES);
		if ($minutes < self::MIN_HEARTBEAT_MINUTES) {
			$minutes = self::MIN_HEARTBEAT_MINUTES;
		}

		return new FlowSuspension(
			resumeAt: (new DateTime())->modify('+'.$minutes.' minutes'),
			reason: sprintf('waiting for the committee: %s', trim((string)($config['title'] ?? '')))
		);
	}//end suspension()
}//end class
