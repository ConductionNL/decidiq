<?php

/**
 * Decidiq PlannedAgendaTrackGuardListener
 *
 * Keeps the tracks of the long-term agenda one level deep.
 *
 * @category Listener
 * @package  OCA\Decidiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-planning-long-term-agenda-tracks-and-report/specs/termijnagenda-register/spec.md#requirement-req-ltat-002-tracks-are-one-level-deep
 */

declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Refuses a planned agenda item whose `parentItem` would make tracks more than one level deep.
 *
 * Three refusals, each naming the topic in words: a parent that is itself a
 * track, an item that already has tracks of its own getting a parent, and an
 * item pointing at itself. A schema rule cannot test a property of the
 * referenced object, so this is the save guard seam (ADR-031). When the topic
 * or the item's tracks cannot be read the save is refused rather than let a
 * second level slip in.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-11-24-planning-long-term-agenda-tracks-and-report/specs/termijnagenda-register/spec.md#requirement-req-ltat-002-tracks-are-one-level-deep
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class PlannedAgendaTrackGuardListener implements IEventListener {

	/**
	 * The schema this guard is about.
	 *
	 * @var string
	 */
	public const SCHEMA = 'planned-agenda-item';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService Reads the topic and the item's tracks.
	 * @param LoggerInterface        $logger        The log.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Stop the save of an item that would nest tracks deeper than one level.
	 *
	 * @param Event $event The before-save event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-planning-long-term-agenda-tracks-and-report/specs/termijnagenda-register/spec.md#requirement-req-ltat-002-tracks-are-one-level-deep
	 */
	#[Override]
	public function handle(Event $event): void {
		$saved = $this->savedRow(event: $event);
		if ($saved === []) {
			return;
		}

		$parentId = self::reference(value: ($saved['row']['parentItem'] ?? null));
		if ($parentId === '') {
			return;
		}

		$refusal = $this->refusal(row: $saved['row'], ids: ['own' => $this->ownId(row: $saved['row'], entity: $saved['entity']), 'parent' => $parentId]);
		if ($refusal !== null) {
			$saved['event']->setErrors(['message' => $refusal]);
			$saved['event']->stopPropagation();
		}
	}//end handle()

	/**
	 * The row, entity and save event, or an empty array when the event is not a save of an item.
	 *
	 * @param Event $event The before-save event.
	 *
	 * @return array{row: array<string, mixed>, entity: object, event: ObjectCreatingEvent|ObjectUpdatingEvent}|array{} Empty on any other event.
	 */
	private function savedRow(Event $event): array {
		if ($event instanceof ObjectCreatingEvent === false && $event instanceof ObjectUpdatingEvent === false) {
			return [];
		}

		// The new object on an update, the object on a create.
		$entity = (new SaveGuardEvent())->entityOf(event: $event);
		if (is_object($entity) === false) {
			return [];
		}

		$row = (new EntityPayloadReader())->payloadOf(entity: $entity);
		if ($this->isAnotherSchema(row: $row) === true) {
			return [];
		}

		return ['row' => $row, 'entity' => $entity, 'event' => $event];
	}//end savedRow()

	/**
	 * The item's own id: from the row, else the entity's uuid, else ''.
	 *
	 * @param array<string, mixed> $row    The item being saved.
	 * @param object               $entity The entity being saved.
	 *
	 * @return string The id, '' on a create without one.
	 *
	 * @spec openspec/changes/archive/2026-11-24-planning-long-term-agenda-tracks-and-report/specs/termijnagenda-register/spec.md#requirement-req-ltat-002-tracks-are-one-level-deep
	 */
	private function ownId(array $row, object $entity): string {
		$ownId = self::reference(value: ($row['id'] ?? ($row['uuid'] ?? ($row['@self']['id'] ?? null))));
		if ($ownId === '' && method_exists($entity, 'getUuid') === true && is_string($entity->getUuid()) === true) {
			return $entity->getUuid();
		}

		return $ownId;
	}//end ownId()

	/**
	 * Why the item may not get this parent, or null when it may.
	 *
	 * @param array<string, mixed>                $row The item being saved.
	 * @param array{own: string, parent: string} $ids The item's own id ('' on a create without one) and the topic it names.
	 *
	 * @return string|null The refusal.
	 */
	private function refusal(array $row, array $ids): ?string {
		if ($ids['own'] !== '' && $ids['own'] === $ids['parent']) {
			return 'The item was not saved: it cannot be a track of itself.';
		}

		try {
			return $this->nestingRefusal(row: $row, ids: $ids);
		} catch (Throwable $e) {
			$this->logger->warning(message: 'Decidiq: the tracks of a long-term agenda item could not be checked', context: ['error' => $e->getMessage()]);
			return 'The item was not saved: its topic could not be checked. Try again in a moment.';
		}
	}//end refusal()

	/**
	 * Why the item may not hang under its topic: the topic is itself a track,
	 * or the item already has tracks of its own. Null when it may, or when the
	 * topic is not found.
	 *
	 * @param array<string, mixed>                $row The item being saved.
	 * @param array{own: string, parent: string} $ids The item's own id and the topic it names.
	 *
	 * @return string|null The refusal.
	 */
	private function nestingRefusal(array $row, array $ids): ?string {
		$parent = $this->parent(parentId: $ids['parent']);
		if ($parent === null) {
			return null;
		}

		return ($this->trackRefusal(parent: $parent) ?? $this->ownTracksRefusal(row: $row, link: ['own' => $ids['own'], 'parent' => $parent]));
	}//end nestingRefusal()

	/**
	 * The refusal for a topic that is itself a track, or null.
	 *
	 * @param array<string, mixed> $parent The topic the item names.
	 *
	 * @return string|null The refusal.
	 */
	private function trackRefusal(array $parent): ?string {
		if (self::reference(value: ($parent['parentItem'] ?? null)) === '') {
			return null;
		}

		return sprintf(
			'The item was not saved: "%s" is itself a track, so it cannot have tracks. Add this track to its topic instead.',
			self::subjectOf(item: $parent)
		);
	}//end trackRefusal()

	/**
	 * The refusal for an item that already has tracks of its own, or null.
	 *
	 * @param array<string, mixed>                                $row  The item being saved.
	 * @param array{own: string, parent: array<string, mixed>} $link The item's own id ('' on a create) and its topic.
	 *
	 * @return string|null The refusal.
	 */
	private function ownTracksRefusal(array $row, array $link): ?string {
		if ($link['own'] === '' || $this->hasTracks(itemId: $link['own']) === false) {
			return null;
		}

		return sprintf(
			'The item was not saved: "%s" has tracks of its own, so it cannot become a track of "%s".',
			self::subjectOf(item: $row),
			self::subjectOf(item: $link['parent'])
		);
	}//end ownTracksRefusal()

	/**
	 * The topic an item names, or null when it does not exist (the reference check answers that).
	 *
	 * @param string $parentId The topic's id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function parent(string $parentId): ?array {
		try {
			$entity = $this->objectService->find(
				id: $parentId,
				options: new ObjectFindOptions(register: 'decidiq', schema: self::SCHEMA),
				_rbac: false
			);
		} catch (DoesNotExistException) {
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return (array) $entity->jsonSerialize();
	}//end parent()

	/**
	 * Whether any item names this one as its topic.
	 *
	 * @param string $itemId The item.
	 *
	 * @return bool
	 */
	private function hasTracks(string $itemId): bool {
		$rows = $this->objectService->findAll(
			[
				'filters' => ['register' => 'decidiq', 'schema' => self::SCHEMA, 'parentItem' => $itemId],
				'limit' => 1,
			]
		);

		return $rows !== [];
	}//end hasTracks()


	/**
	 * Whether the row clearly names a schema other than the planned agenda item.
	 *
	 * @param array<string, mixed> $row The row being saved.
	 *
	 * @return bool
	 */
	private function isAnotherSchema(array $row): bool {
		foreach (['_schemaSlug', '_schema', 'schema'] as $key) {
			$candidate = ($row[$key] ?? null);
			if (is_string($candidate) === true && $candidate !== '' && ctype_digit($candidate) === false) {
				return strtolower($candidate) !== self::SCHEMA;
			}
		}

		return false;
	}//end isAnotherSchema()

	/**
	 * An item's subject, for a refusal a person reads.
	 *
	 * @param array<string, mixed> $item The item.
	 *
	 * @return string
	 */
	private static function subjectOf(array $item): string {
		$subject = trim((string) ($item['subject'] ?? ''));
		if ($subject === '') {
			return 'this item';
		}

		return $subject;
	}//end subjectOf()

	/**
	 * A reference as a uuid string: a plain id, or an object carrying one.
	 *
	 * @param mixed $value The stored reference.
	 *
	 * @return string The id, or '' when there is none.
	 */
	private static function reference(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['uuid'] ?? null));
		}

		$id = '';
		if (is_string($value) === true) {
			$id = trim($value);
		}

		return $id;
	}//end reference()
}//end class
