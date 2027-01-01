<?php

/**
 * Decidiq Agenda Proposal Decision
 *
 * The chair's answer to a proposed agenda item: accept puts it on the agenda
 * after the last item, reject marks it rejected and tells the proposer why.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-005-the-chairs-agenda-rights-come-from-the-body-role-not-from-ownership-or-admin
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use InvalidArgumentException;
use OCA\Decidiq\Listener\EntityPayloadReader;
use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * Accepts or rejects a proposed agenda item of a meeting.
 *
 * The caller has already passed the agenda guard; the write runs with the
 * app's authority, because the proposal belongs to its proposer, not to the chair.
 *
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-005-the-chairs-agenda-rights-come-from-the-body-role-not-from-ownership-or-admin
 */
class AgendaProposalDecision {

	/**
	 * The status a proposal has while it waits for the chair.
	 */
	public const PROPOSED = 'proposed';

	/**
	 * The status of an accepted proposal.
	 */
	public const ACCEPTED = 'accepted';

	/**
	 * The status of a rejected proposal.
	 */
	public const REJECTED = 'rejected';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister object service
	 * @param InAppNoticeSender      $notices       Tells the proposer about a rejection
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly InAppNoticeSender $notices,
	) {
	}//end __construct()

	/**
	 * Accept or reject a proposal of the meeting.
	 *
	 * @param string $meetingId UUID of the Meeting the proposal must belong to
	 * @param string $itemId    UUID of the proposed agenda item
	 * @param string $decision  'accept' or 'reject'
	 * @param string $reason    Why it is rejected; passed on to the proposer
	 *
	 * @return array<string, mixed> The properties written.
	 *
	 * @throws InvalidArgumentException When the decision is unknown, or the item is not a waiting proposal of this meeting.
	 *
	 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-005-the-chairs-agenda-rights-come-from-the-body-role-not-from-ownership-or-admin
	 */
	public function decide(string $meetingId, string $itemId, string $decision, string $reason=''): array {
		if ($decision !== 'accept' && $decision !== 'reject') {
			throw new InvalidArgumentException('The decision is accept or reject.');
		}

		$entity = $this->objectService->find(id: $itemId, options: (new RegisterOptions())->find(schema: 'agenda-item'));
		$item   = [];
		if ($entity !== null) {
			$item = (new EntityPayloadReader())->payloadOf(entity: $entity);
		}

		if ((string)($item['meeting'] ?? '') !== $meetingId || ($item['status'] ?? null) !== self::PROPOSED) {
			throw new InvalidArgumentException('This is not a waiting proposal on this meeting.');
		}

		$changes = ['status' => self::REJECTED];
		if ($decision === 'accept') {
			$changes = ['status' => self::ACCEPTED, 'orderNumber' => ($this->itemsOnAgenda(meetingId: $meetingId) + 1)];
		}

		$this->objectService->patchObject(
			(new RegisterOptions())->patch(schema: 'agenda-item', objectId: $itemId, data: $changes),
			_rbac: false,
			_multitenancy: false
		);

		if ($decision === 'reject') {
			$this->tellProposer(entity: $entity, item: $item, itemId: $itemId, reason: $reason);
		}

		return $changes;
	}//end decide()

	/**
	 * How many items of the meeting are on the agenda (everything that is not a proposal or rejected).
	 *
	 * @param string $meetingId UUID of the Meeting
	 *
	 * @return int
	 */
	private function itemsOnAgenda(string $meetingId): int {
		$count = 0;
		$items = $this->objectService->findAll(
			['filters' => ['register' => 'decidiq', 'schema' => 'agenda-item', '_relations.meeting' => $meetingId]]
		);
		foreach ($items as $entity) {
			$row = $entity;
			if (is_array($entity) === false) {
				$row = (new EntityPayloadReader())->payloadOf(entity: $entity);
			}

			if (in_array($row['status'] ?? null, [self::PROPOSED, self::REJECTED], true) === false) {
				$count++;
			}
		}

		return $count;
	}//end itemsOnAgenda()

	/**
	 * Send the proposer an in-app notice that the proposal was rejected, with the reason.
	 *
	 * @param mixed                $entity The stored item
	 * @param array<string, mixed> $item   Its payload
	 * @param string               $itemId UUID of the item
	 * @param string               $reason Why it was rejected
	 *
	 * @return void
	 */
	private function tellProposer(mixed $entity, array $item, string $itemId, string $reason): void {
		$proposer = '';
		if (is_object($entity) === true && method_exists($entity, 'getOwner') === true) {
			$proposer = (string)($entity->getOwner() ?? '');
		}

		if ($proposer === '') {
			return;
		}

		$this->notices->send(
			recipientId: $proposer,
			inApp: [
				'subject'    => 'agenda_proposal_rejected',
				'parameters' => ['title' => (string)($item['title'] ?? ''), 'reason' => $reason],
				'objectType' => 'agenda-item',
				'objectId'   => $itemId,
			]
		);
	}//end tellProposer()
}//end class
