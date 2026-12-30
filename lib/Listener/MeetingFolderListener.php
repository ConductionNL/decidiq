<?php

/**
 * Decidiq Meeting Folder Listener
 *
 * Creates the structured Files folder tree when a meeting object is
 * created in OpenRegister (nextcloud-integration spec, Files requirement).
 *
 * @category Listener
 * @package  OCA\Decidiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use OCA\Decidiq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Decidiq\Kernel\Contracts\MeetingFolderServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Forwards meeting OR creation events to MeetingFolderService
 * (the fail-soft OR-event listener pattern).
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class MeetingFolderListener implements IEventListener {

	/**
	 * The OR schema slug this listener cares about.
	 *
	 * @var string
	 */
	public const SCHEMA_MEETING = 'meeting';

	/**
	 * Constructor.
	 *
	 * @param MeetingFolderServiceInterface $folderService Meeting folder service
	 * @param ListenerSchemaResolverInterface $schemaResolver Resolves the entity's schema slug
	 * @param LoggerInterface $logger Logger
	 */
	public function __construct(
		private readonly MeetingFolderServiceInterface $folderService,
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle a meeting OR creation event.
	 *
	 * @param Event $event The event to handle
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return void
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatedEvent === false) {
			return;
		}

		try {
			$entity = $event->getObject();
			if ($entity === null) {
				return;
			}

			$row = $this->extractRow(entity: $entity);
			if ($this->schemaResolver->matchesSchema(
				entity: $entity,
				expectedSlug: self::SCHEMA_MEETING,
				row: $row
			) === false
			) {
				return;
			}

			if (isset($row['id']) === false) {
				// Entity::__call() serves getUuid(), so the method_exists()
				// guard this replaces was false for every real entity.
				$row['id'] = $this->schemaResolver->readValue(entity: $entity, getter: 'getUuid');
			}

			$this->folderService->ensureMeetingFolders(meeting: $row);
		} catch (Throwable $e) {
			// Fail soft: folder creation must never break the object write path.
			$this->logger->warning(
				'Decidiq: meeting folder listener failed',
				['exception' => $e->getMessage()]
			);
		}//end try

	}//end handle()

	/**
	 * Extract the serialized payload from an OR object entity.
	 *
	 * Prefers `getObject()`; falls back to `jsonSerialize()` when the former
	 * is absent or yields nothing.
	 *
	 * @param object $entity OR object entity
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return array<string, mixed> Serialized payload, or [] when unavailable
	 */
	private function extractRow(object $entity): array {
		return (new EntityPayloadReader())->payloadOf(entity: $entity);
	}//end extractRow()
}//end class
