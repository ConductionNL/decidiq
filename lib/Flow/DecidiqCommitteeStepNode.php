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
use OCA\Decidiq\Service\ObjectRef;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCP\IL10N;
use Override;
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
 *
 * @psalm-api Reached through ICallFlowNode, so psalm sees no caller of its public methods.
 */
class DecidiqCommitteeStepNode implements ICallFlowNode, IFlowNodeConfigKeys {
	use HeartbeatFlowNode;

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
	 * This node's name in the catalogue.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md
	 */
	#[Override]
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
	#[Override]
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
	#[Override]
	public function getIcon(): string {
		return 'account-group';
	}//end getIcon()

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
	#[Override]
	public function validateConfig(array $config): void {
		if ((new ObjectRef())->idOf(value: ($config['committeeBody'] ?? null)) === '') {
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
	#[Override]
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
		$json    = $this->itemJson(items: $items);
		$subject = $this->subjectOf(json: $json);

		$meeting = $this->nextMeetingOrWait(body: (new ObjectRef())->idOf(value: $config['committeeBody']), subject: $subject, resume: $resume);
		if ($meeting === null) {
			return;
		}

		$description = trim((string)($config['title'] ?? ''));
		$placed      = $this->agenda->placeOn(meeting: $meeting, title: $this->agendaTitle(json: $json, fallback: $description), description: $description);
		$this->recordPlacement(resume: $resume, placed: $placed, meeting: $meeting, subject: $subject);
	}//end place()

	/**
	 * The committee's next meeting that takes items, or null (logged) when there is none yet.
	 *
	 * @param string              $body    The committee body's id
	 * @param string              $subject The subject's id
	 * @param FlowNodeResumeState $resume  The node's resume state
	 *
	 * @return array<string, mixed>|null
	 */
	private function nextMeetingOrWait(string $body, string $subject, FlowNodeResumeState $resume): ?array {
		$meeting = $this->agenda->nextMeeting(bodyId: $body);
		if ($meeting === null) {
			$this->logger->info(
				'Decidiq committee step: the committee has no meeting that takes items yet; trying again next heartbeat',
				['body' => $body, 'subject' => $subject, 'node' => $resume->nodeId()]
			);
		}

		return $meeting;
	}//end nextMeetingOrWait()

	/**
	 * The agenda item's title: the subject's own title, else the step's.
	 *
	 * @param array<string, mixed> $json     The first item's JSON
	 * @param string               $fallback The step's configured title
	 *
	 * @return string
	 */
	private function agendaTitle(array $json, string $fallback): string {
		$title = trim((string)($json['title'] ?? ''));
		if ($title === '') {
			return $fallback;
		}

		return $title;
	}//end agendaTitle()

	/**
	 * Remember where the subject was placed, for the steps after this one.
	 *
	 * @param FlowNodeResumeState  $resume  The node's resume state
	 * @param array<string, mixed> $placed  The agenda item that was created
	 * @param array<string, mixed> $meeting The meeting it was placed on
	 * @param string               $subject The subject's id
	 *
	 * @return void
	 */
	private function recordPlacement(FlowNodeResumeState $resume, array $placed, array $meeting, string $subject): void {
		$resume->merge(
			values: [
				'agendaItem' => (new ObjectRef())->idOf(value: ($placed['id'] ?? ($placed['@self']['id'] ?? null))),
				'meeting'    => (string)$meeting['id'],
				'subject'    => $subject,
				'placedAt'   => (new DateTime())->format('c'),
			]
		);
	}//end recordPlacement()

	/**
	 * The first item's JSON, or an empty array when there is none.
	 *
	 * @param array<int, mixed> $items The items the node received
	 *
	 * @return array<string, mixed>
	 */
	private function itemJson(array $items): array {
		if (is_array($items[0] ?? null) === false) {
			return [];
		}

		return (array)($items[0]['json'] ?? []);
	}//end itemJson()

	/**
	 * The id of the subject to put on the agenda, refused when the item has none.
	 *
	 * @param array<string, mixed> $json The first item's JSON
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the item carries no id
	 */
	private function subjectOf(array $json): string {
		$self    = (array)($json['@self'] ?? []);
		$subject = (new ObjectRef())->idOf(value: ($self['id'] ?? ($json['id'] ?? ($json['uuid'] ?? null))));
		if ($subject === '') {
			throw new RuntimeException(self::NODE_ID.' had no subject to put on the agenda');
		}

		return $subject;
	}//end subjectOf()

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
		return sprintf('waiting for the committee: %s', trim((string)($config['title'] ?? '')));

	}//end waitingFor()
}//end class
