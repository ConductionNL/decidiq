<?php

/**
 * Writes the effective date of a governing-document version just put in effect onto its document.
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
 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use OCA\Decidiq\Kernel\Contracts\GoverningDocumentConsolidatorInterface;
use OCA\Decidiq\Service\GoverningDocumentConsolidationService;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Keeps GoverningDocument.currentEffectiveDate, which the register lists, in
 * step with the version in effect (REQ-GDR-006). Fail-soft: the version is
 * already saved, so a failure is logged and the column stays as it was.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class GoverningDocumentCurrentDateListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param GoverningDocumentConsolidatorInterface $consolidation Writes the date.
	 * @param LoggerInterface                                $logger        The log.
	 */
	public function __construct(
		private readonly GoverningDocumentConsolidatorInterface $consolidation,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record the effective date of a version that was just put in effect.
	 *
	 * @param Event $event The after-save event.
	 *
	 * @return void
	 *
	 * @listener-placement inline cheap-bounded — one find of the document, and
	 *     one save only when its date changes. Deferred, the register would
	 *     list the old date right after the version took effect.
	 *
	 * @spec openspec/changes/archive/2026-11-28-governing-documents-register
	 */
	#[Override]
	public function handle(Event $event): void {
		$entity = self::savedObject(event: $event);
		if (is_object($entity) === false) {
			return;
		}

		$row = (new EntityPayloadReader())->payloadOf(entity: $entity);
		if (self::namesAnotherSchema(row: $row) === true) {
			return;
		}

		try {
			$updated = $this->consolidation->recordCurrentEffectiveDate(version: $row);
			if ($updated === true) {
				$this->logger->debug(
					message: 'Decidiq: the current effective date of a governing document was updated',
					context: ['document' => (string)($row['document'] ?? '')]
				);
			}
		} catch (Throwable $e) {
			$this->logger->warning(
				message: 'Decidiq: the current effective date of a governing document could not be updated',
				context: ['error' => $e->getMessage()]
			);
		}
	}//end handle()

	/**
	 * The object an after-save event carries: the new object on an update,
	 * the object on a create, null on any other event.
	 *
	 * @param Event $event The event.
	 *
	 * @return mixed
	 */
	private static function savedObject(Event $event): mixed {
		if ($event instanceof ObjectUpdatedEvent) {
			return $event->getNewObject();
		}

		if ($event instanceof ObjectCreatedEvent) {
			return $event->getObject();
		}

		return null;
	}//end savedObject()

	/**
	 * Whether the row clearly names a schema other than the version; a numeric
	 * id or no slug is the version it was routed as.
	 *
	 * @param array<string, mixed> $row The saved row.
	 *
	 * @return bool
	 */
	private static function namesAnotherSchema(array $row): bool {
		$schema = ($row['_schemaSlug'] ?? ($row['_schema'] ?? null));
		if (is_string($schema) === false || $schema === '' || ctype_digit($schema) === true) {
			return false;
		}

		return strtolower($schema) !== GoverningDocumentConsolidationService::VERSION_SCHEMA;
	}//end namesAnotherSchema()
}//end class
