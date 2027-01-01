<?php

/**
 * Decidiq Live Agenda Item Editor
 *
 * Edits and removes one agenda item of a meeting on behalf of its chair or
 * secretary, after the route has passed AgendaAuthorizationGuard.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use InvalidArgumentException;
use OCA\Decidiq\Kernel\Contracts\AgendaServiceInterface;
use OCA\Decidiq\Listener\EntityPayloadReader;
use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * The chair's edits of one live agenda item.
 *
 * The AgendaItem schema lets only administrators and an item's owner change
 * it through the object API, so a chair who is not an admin could not change
 * an item someone else created. The routes check the chair or secretary with
 * AgendaAuthorizationGuard first; this class then writes with the app's
 * authority (live-agenda-chair-rights, REQ-LIV-005). Never call it from a
 * route that has not passed the guard.
 *
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-005-the-chairs-agenda-rights-come-from-the-body-role-not-from-ownership-or-admin
 */
class LiveAgendaItemEditor {

	/**
	 * The properties a chair may change on an item.
	 *
	 * The meeting, the order and the outcome fields are not among them: the
	 * order moves through reorder, the rest through their own routes.
	 */
	public const EDITABLE = ['title', 'description', 'itemType', 'estimatedDuration', 'public'];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister object service
	 * @param AgendaServiceInterface $agenda        Renumbers the meeting's items after a removal
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly AgendaServiceInterface $agenda,
	) {
	}//end __construct()

	/**
	 * Add an item to the meeting's agenda, after the last one.
	 *
	 * @param string               $meetingId UUID of the Meeting, which must be in session
	 * @param array<string, mixed> $item      The new item; only the editable properties are kept, and a title is required
	 *
	 * @return array<string, mixed> The item as stored.
	 *
	 * @throws InvalidArgumentException When the meeting is not in session, or the item has no title.
	 *
	 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
	 */
	public function add(string $meetingId, array $item): array {
		$this->requireInSession(meetingId: $meetingId, action: 'added');

		$new = self::newItem(item: $item);
		$new['meeting']     = $meetingId;
		$new['orderNumber'] = (count($this->remainingInOrder(meetingId: $meetingId, removedId: '')) + 1);

		$saved = $this->objectService->saveObject(
			object: $new,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'agenda-item')),
			_rbac: false,
			_multitenancy: false
		);

		return (new EntityPayloadReader())->payloadOf(entity: $saved);
	}//end add()

	/**
	 * The editable properties of a new item, with its title checked and its type filled in.
	 *
	 * @param array<string, mixed> $item The new item as given.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the item has no title.
	 */
	private static function newItem(array $item): array {
		$new = array_intersect_key($item, array_flip(self::EDITABLE));
		if (trim((string)($new['title'] ?? '')) === '') {
			throw new InvalidArgumentException('An agenda item needs a title.');
		}

		// The schema requires an item type; a chair's quick add is a discussion item, as a member's proposal is.
		if (trim((string)($new['itemType'] ?? '')) === '') {
			$new['itemType'] = 'discussion';
		}

		return $new;
	}//end newItem()

	/**
	 * Change the editable properties of an item of the meeting.
	 *
	 * @param string               $meetingId UUID of the Meeting the item must belong to
	 * @param string               $itemId    UUID of the agenda item
	 * @param array<string, mixed> $changes   The properties to set; others are refused
	 *
	 * @return array<string, mixed> The changed properties, as stored.
	 *
	 * @throws InvalidArgumentException When the item is not on this meeting, or nothing editable is given.
	 *
	 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-005-the-chairs-agenda-rights-come-from-the-body-role-not-from-ownership-or-admin
	 */
	public function update(string $meetingId, string $itemId, array $changes): array {
		$this->requireOnMeeting(meetingId: $meetingId, itemId: $itemId);

		$editable = array_intersect_key($changes, array_flip(self::EDITABLE));
		if ($editable === []) {
			throw new InvalidArgumentException('Give at least one of: ' . implode(', ', self::EDITABLE) . '.');
		}

		$this->objectService->patchObject(
			(new RegisterOptions())->patch(schema: 'agenda-item', objectId: $itemId, data: $editable),
			_rbac: false,
			_multitenancy: false
		);

		return $editable;
	}//end update()

	/**
	 * Remove an item of the meeting and number the rest 1..n in their order.
	 *
	 * @param string $meetingId UUID of the Meeting the item must belong to
	 * @param string $itemId    UUID of the agenda item
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the meeting is not in session, or the item is not on this meeting.
	 *
	 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
	 */
	public function remove(string $meetingId, string $itemId): void {
		$this->requireInSession(meetingId: $meetingId, action: 'removed');
		$this->requireOnMeeting(meetingId: $meetingId, itemId: $itemId);

		$this->objectService->deleteObject(
			new ObjectDeletion(uuid: $itemId, target: new ObjectFindTarget(register: 'decidiq', schema: 'agenda-item')),
			_rbac: false,
			_multitenancy: false
		);

		$this->agenda->reorderItems($meetingId, $this->remainingInOrder(meetingId: $meetingId, removedId: $itemId));
	}//end remove()

	/**
	 * Refuse unless the meeting is in session ('opened'): the chair removes items during the meeting.
	 *
	 * @param string $meetingId UUID of the Meeting
	 * @param string $action    What the chair does to the item: added or removed
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the meeting is missing or not in session.
	 */
	private function requireInSession(string $meetingId, string $action): void {
		$entity  = $this->objectService->find(id: $meetingId, options: (new RegisterOptions())->find(schema: 'meeting'));
		$meeting = [];
		if ($entity !== null) {
			$meeting = (new EntityPayloadReader())->payloadOf(entity: $entity);
		}

		if (($meeting['lifecycle'] ?? null) !== 'opened') {
			throw new InvalidArgumentException('Agenda items can only be ' . $action . ' while the meeting is in session.');
		}
	}//end requireInSession()

	/**
	 * Refuse an item that is not on the meeting the route names.
	 *
	 * @param string $meetingId UUID of the Meeting
	 * @param string $itemId    UUID of the agenda item
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the item is missing or on another meeting.
	 */
	private function requireOnMeeting(string $meetingId, string $itemId): void {
		$entity = $this->objectService->find(id: $itemId, options: (new RegisterOptions())->find(schema: 'agenda-item'));
		$item = [];
		if ($entity !== null) {
			$item = (new EntityPayloadReader())->payloadOf(entity: $entity);
		}

		if ((string)($item['meeting'] ?? '') !== $meetingId) {
			throw new InvalidArgumentException('This agenda item is not on this meeting.');
		}
	}//end requireOnMeeting()

	/**
	 * The ids of the meeting's other items, by their current order number.
	 *
	 * @param string $meetingId UUID of the Meeting
	 * @param string $removedId UUID of the item just removed
	 *
	 * @return string[]
	 */
	private function remainingInOrder(string $meetingId, string $removedId): array {
		$rows = [];
		$items = $this->objectService->findAll(
			['filters' => ['register' => 'decidiq', 'schema' => 'agenda-item', '_relations.meeting' => $meetingId]]
		);
		foreach ($items as $entity) {
			$row = $entity;
			if (is_array($entity) === false) {
				$row = (new EntityPayloadReader())->payloadOf(entity: $entity);
			}

			$id  = (string)($row['id'] ?? '');
			if ($id !== '' && $id !== $removedId) {
				$rows[] = ['id' => $id, 'order' => (int)($row['orderNumber'] ?? PHP_INT_MAX)];
			}
		}

		usort($rows, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);

		return array_column($rows, 'id');
	}//end remainingInOrder()
}//end class
