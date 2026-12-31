<?php

/**
 * Decidiq PlannedAgendaTopicRefreshListener
 *
 * A topic on the long-term agenda counts its tracks (trackCount,
 * openTrackCount). OpenRegister materialises those counts from the topic's
 * x-openregister-aggregate-refs when the topic itself is saved, so a track
 * that is added, changed or deleted re-saves its topic (and, when a track
 * moves, its previous topic), the same way GoalProgressRefreshListener keeps
 * a goal's rollups current.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\Decidiq\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/termijnagenda-register/spec.md#requirement-req-ltat-001-a-long-term-agenda-item-can-be-a-track-under-a-topic
 */

declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use OCA\Decidiq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Re-saves a track's topic so OpenRegister materialises its track counts.
 *
 * @implements IEventListener<Event>
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class PlannedAgendaTopicRefreshListener implements IEventListener {

	/**
	 * The planned agenda item schema: topics and tracks alike.
	 */
	public const SCHEMA = 'planned-agenda-item';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface          $objectService  OpenRegister's object service.
	 * @param ListenerSchemaResolverInterface $schemaResolver Tells whether an event is about a planned agenda item.
	 * @param LoggerInterface                 $logger         Logger.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Re-save the topic (and a previous topic) of a track that was created, changed or deleted.
	 *
	 * @param Event $event The object event.
	 *
	 * @return void
	 * @listener-placement inline correctness — a topic's track counts are materialised only when the topic
	 *   is saved, so a deferred re-save would show stale counts right after the track changes; bounded to
	 *   the track's own topics.
	 *
	 * @spec openspec/specs/termijnagenda-register/spec.md#requirement-req-ltat-001-a-long-term-agenda-item-can-be-a-track-under-a-topic
	 */
	#[Override]
	public function handle(Event $event): void {
		['new' => $new, 'old' => $old] = $this->payloadsOf(event: $event);

		$entity = $this->entityOf(event: $event);
		if ($entity === null
			|| $this->schemaResolver->matchesSchema(entity: $entity, expectedSlug: self::SCHEMA, row: ($new ?? $old ?? [])) === false
		) {
			return;
		}

		foreach ($this->affectedTopics(new: $new, old: $old) as $topicId) {
			$this->refresh(topicId: $topicId);
		}
	}//end handle()

	/**
	 * The topics whose counts a change can move: the old and the new topic, once each.
	 *
	 * Nothing when neither the topic nor the lifecycle changed.
	 *
	 * @param array<string, mixed>|null $new The track after the change, null on a delete.
	 * @param array<string, mixed>|null $old The track before the change, null on a create.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/termijnagenda-register/spec.md#requirement-req-ltat-001-a-long-term-agenda-item-can-be-a-track-under-a-topic
	 */
	public function affectedTopics(?array $new, ?array $old): array {
		if ($new !== null && $old !== null
			&& self::topicOf(row: $new) === self::topicOf(row: $old)
			&& ($new['lifecycle'] ?? null) === ($old['lifecycle'] ?? null)
		) {
			return [];
		}

		$ids = [self::topicOf(row: $old), self::topicOf(row: $new)];

		return array_values(array_unique(array_filter($ids, static fn (string $id): bool => $id !== '')));
	}//end affectedTopics()

	/**
	 * Re-save one topic unchanged, as a system operation, so its counts are materialised.
	 *
	 * @param string $topicId The topic.
	 *
	 * @return void
	 */
	private function refresh(string $topicId): void {
		try {
			$topic = $this->storedTopic(topicId: $topicId);
			if ($topic === null) {
				return;
			}

			$this->saveAsSystem(topicId: $topicId, topic: $topic);
		} catch (Throwable $exception) {
			$this->logger->warning(
				'Decidiq: the track counts of topic {topic} could not be refreshed: {msg}',
				['topic' => $topicId, 'msg' => $exception->getMessage()]
			);
		}//end try
	}//end refresh()

	/**
	 * The topic's payload without its @self, or null when it does not exist.
	 *
	 * @param string $topicId The topic UUID.
	 *
	 * @return array<string, mixed>|null
	 */
	private function storedTopic(string $topicId): ?array {
		$options = new ObjectFindOptions(register: 'decidiq', schema: self::SCHEMA);
		$found   = $this->objectService->find(id: $topicId, options: $options, _rbac: false, _multitenancy: false);
		if ($found === null) {
			return null;
		}

		$topic = (new EntityPayloadReader())->payloadOf(entity: $found);
		unset($topic['@self']);
		return $topic;
	}//end storedTopic()

	/**
	 * Save the topic as the system, so OpenRegister rewrites its readOnly counts.
	 *
	 * @param string               $topicId The topic UUID.
	 * @param array<string, mixed> $topic   The topic payload.
	 *
	 * @return void
	 */
	private function saveAsSystem(string $topicId, array $topic): void {
		$options = new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: self::SCHEMA), uuid: $topicId);
		// The counts are readOnly; OpenRegister writes them on a system save.
		$this->objectService->runAsSystem(
			fn () => $this->objectService->saveObject(object: $topic, options: $options, _rbac: false, _multitenancy: false)
		);
	}//end saveAsSystem()

	/**
	 * The topic a row names, or an empty string.
	 *
	 * @param array<string, mixed>|null $row The row.
	 *
	 * @return string
	 */
	private static function topicOf(?array $row): string {
		$value = ($row['parentItem'] ?? null);
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['uuid'] ?? null));
		}

		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end topicOf()

	/**
	 * The payload the track has after the event and the one it had before.
	 *
	 * @param Event $event The object event.
	 *
	 * @return array{new: array<string, mixed>|null, old: array<string, mixed>|null} Null where the event has no such side.
	 */
	private function payloadsOf(Event $event): array {
		$reader = new EntityPayloadReader();
		if ($event instanceof ObjectUpdatedEvent === true) {
			return [
				'new' => $reader->payloadOf(entity: $event->getNewObject()),
				'old' => $this->payloadOrNull(reader: $reader, entity: $event->getOldObject()),
			];
		}

		if ($event instanceof ObjectCreatedEvent === true) {
			return ['new' => $this->payloadOrNull(reader: $reader, entity: $event->getObject()), 'old' => null];
		}

		if ($event instanceof ObjectDeletedEvent === true) {
			return ['new' => null, 'old' => $this->payloadOrNull(reader: $reader, entity: $event->getObject())];
		}

		return ['new' => null, 'old' => null];
	}//end payloadsOf()

	/**
	 * The payload of an entity, or null without one.
	 *
	 * @param EntityPayloadReader $reader The reader.
	 * @param object|null         $entity The entity.
	 *
	 * @return array<string, mixed>|null
	 */
	private function payloadOrNull(EntityPayloadReader $reader, ?object $entity): ?array {
		if ($entity === null) {
			return null;
		}

		return $reader->payloadOf(entity: $entity);
	}//end payloadOrNull()

	/**
	 * The entity an event carries.
	 *
	 * @param Event $event The event.
	 *
	 * @return object|null
	 */
	private function entityOf(Event $event): ?object {
		if ($event instanceof ObjectUpdatedEvent === true) {
			return $event->getNewObject();
		}

		if ($event instanceof ObjectCreatedEvent === true || $event instanceof ObjectDeletedEvent === true) {
			return $event->getObject();
		}

		return null;
	}//end entityOf()
}//end class
