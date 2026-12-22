<?php

/**
 * Decidiq Publication Repository
 *
 * Owns every OpenRegister object read/write of the publication flow:
 * persisting PublicationPayload and PublicationRecord objects, loading a
 * record, setting the withdraw-side `depublicationDate` predicate, and
 * stamping the source object's published state. Splitting this persistence
 * responsibility out of PublicationService keeps the orchestrator focused on
 * the flow itself.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/public-publication/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Exception\MissingObjectException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * OpenRegister persistence gateway for the publication flow.
 *
 * Every write goes through the ordinary OR object API on register-owned
 * schemas — there is no magic predicate and no app-local storage. The
 * best-effort writes (depublication date, source published stamp) degrade
 * gracefully with a logged warning, exactly as they did inline.
 *
 * @spec openspec/specs/public-publication/spec.md
 */
class PublicationRepository {
	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger.
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Persist a derived payload as an immutable PublicationPayload object.
	 *
	 * @param array<string,mixed> $payload The allow-list payload.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return string The created payload object UUID.
	 */
	public function persistPayload(array $payload): string {
		$saved = $this->objectService()->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'publication-payload'))
		);

		return $this->extractId(saved: $saved);
	}//end persistPayload()

	/**
	 * Persist (create or update) a PublicationRecord object.
	 *
	 * @param array<string,mixed> $record The record data.
	 * @param string|null $uuid Existing UUID for an update, null to create.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return string The record object UUID.
	 */
	public function persistRecord(array $record, ?string $uuid = null): string {
		if ($uuid !== null) {
			$this->objectService()->saveObject(
				object: $record,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'publication-record'), uuid: $uuid)
			);
			return $uuid;
		}

		$saved = $this->objectService()->saveObject(
			object: $record,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'publication-record'))
		);

		return $this->extractId(saved: $saved);
	}//end persistRecord()

	/**
	 * Load a PublicationRecord by UUID.
	 *
	 * @param string $recordId The record UUID.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @throws MissingObjectException When the record does not exist.
	 *
	 * @return array<string,mixed> The record data.
	 */
	public function loadRecord(string $recordId): array {
		$entity = $this->objectService()->find(id: $recordId, options: new ObjectFindOptions(register: 'decidiq', schema: 'publication-record'));
		if ($entity === null) {
			throw new MissingObjectException(message: 'Publication record not found: ' . $recordId);
		}

		return $entity->jsonSerialize();
	}//end loadRecord()

	/**
	 * Set `depublicationDate` on a payload object so OR's public-group RBAC rule
	 * stops returning it — the withdraw side of the published-predicate.
	 *
	 * This is a normal field write on a register-owned object via the standard
	 * OR object API. There is no magic-mapper limitation: PublicationPayload is
	 * a register-owned schema on the ordinary RBAC save path.
	 *
	 * @param string $payloadId UUID of the PublicationPayload object.
	 * @param string $timestamp The depublication timestamp (ATOM).
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return void
	 */
	public function setDepublicationDate(string $payloadId, string $timestamp): void {
		try {
			$objectService = $this->objectService();
			$entity = $objectService->find(id: $payloadId, options: new ObjectFindOptions(register: 'decidiq', schema: 'publication-payload'));
			if ($entity === null) {
				return;
			}

			$data = $entity->jsonSerialize();
			$data['depublicationDate'] = $timestamp;

			$objectService->saveObject(
				object: $data,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: 'decidiq', schema: 'publication-payload'),
					uuid: $payloadId
				)
			);
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq publication: failed to set depublicationDate on payload', ['exception' => $e->getMessage()]);
		}//end try

	}//end setDepublicationDate()

	/**
	 * Mark (or unmark) the source object's published state in the same write,
	 * routed through the eligibility guard so the value is flow-owned.
	 *
	 * A non-null `$publishedAt` publishes the source; null resets it to
	 * internal.
	 *
	 * @param string $sourceType One of decision|agenda|minutes.
	 * @param string $sourceId UUID of the source object.
	 * @param array<string,mixed>|null $source Resolved source data (re-fetched when null).
	 * @param string|null $publishedAt Publication timestamp, or null to unpublish.
	 *
	 * @spec openspec/specs/decision-management/spec.md
	 *
	 * @return void
	 */
	public function markSourcePublished(string $sourceType, string $sourceId, ?array $source, ?string $publishedAt): void {
		if ($sourceType !== 'decision') {
			// Only the Decision schema carries the isPublished/publishedAt fields.
			return;
		}

		try {
			$this->saveStamped(sourceId: $sourceId, source: $source, publishedAt: $publishedAt);
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq publication: failed to stamp source published state', ['exception' => $e->getMessage()]);
		}//end try

	}//end markSourcePublished()

	/**
	 * Save the decision with its publication state; nothing happens when it no longer exists.
	 *
	 * @param string                   $sourceId    UUID of the decision.
	 * @param array<string,mixed>|null $source      Resolved source data, re-fetched when null.
	 * @param string|null              $publishedAt Publication timestamp, or null to unpublish.
	 *
	 * @return void
	 */
	private function saveStamped(string $sourceId, ?array $source, ?string $publishedAt): void {
		$source = $this->sourceOrRow(sourceId: $sourceId, source: $source);
		if ($source === null) {
			return;
		}

		$this->objectService()->saveObject(
			object: $this->withPublication(source: $source, publishedAt: $publishedAt),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'decision'), uuid: $sourceId)
		);
	}//end saveStamped()

	/**
	 * The resolved source, or the decision re-fetched when none was given.
	 *
	 * @param string              $sourceId UUID of the decision.
	 * @param array<string,mixed>|null $source Resolved source data, if any.
	 *
	 * @return array<string,mixed>|null
	 */
	private function sourceOrRow(string $sourceId, ?array $source): ?array {
		return ($source ?? $this->decisionRow(sourceId: $sourceId));
	}//end sourceOrRow()

	/**
	 * The source stamped public with its timestamp, or internal when there is none.
	 *
	 * @param array<string,mixed> $source      The decision data.
	 * @param string|null         $publishedAt Publication timestamp, or null to unpublish.
	 *
	 * @return array<string,mixed>
	 */
	private function withPublication(array $source, ?string $publishedAt): array {
		$source['isPublished'] = 'internal';
		if ($publishedAt !== null) {
			$source['isPublished'] = 'public';
		}

		$source['publishedAt'] = $publishedAt;
		return $source;
	}//end withPublication()

	/**
	 * Re-fetch a decision's data, or null when it no longer exists.
	 *
	 * @param string $sourceId UUID of the decision.
	 *
	 * @return array<string,mixed>|null The decision data.
	 */
	private function decisionRow(string $sourceId): ?array {
		$entity = $this->objectService()->find(id: $sourceId, options: new ObjectFindOptions(register: 'decidiq', schema: 'decision'));
		if ($entity === null) {
			return null;
		}

		return $entity->jsonSerialize();

	}//end decisionRow()

	/**
	 * Lazily resolve the OpenRegister ObjectService.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return object The ObjectService instance.
	 */
	private function objectService(): object {
		return $this->objectService;
	}//end objectService()

	/**
	 * Extract a UUID from an ObjectService save result (object or array).
	 *
	 * @param mixed $saved The save result.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * A miss is logged as a warning, so an object saved without a derivable
	 * id is loud instead of a silent '' reference (#400).
	 *
	 * @return string The UUID, or '' when it cannot be determined.
	 */
	private function extractId(mixed $saved): string {
		$id = '';
		if (is_object($saved) === true) {
			$id = $this->extractObjectId(saved: $saved);
		}

		if (is_array($saved) === true) {
			$id = $this->stringId(id: ($saved['id'] ?? $saved['uuid'] ?? ($saved['@self']['id'] ?? null)));
		}

		if ($id === '') {
			$this->logger->warning('Decidiq publication: saved object has no derivable id', ['type' => get_debug_type($saved)]);
		}

		return $id;
	}//end extractId()

	/**
	 * Extract a UUID from an ObjectEntity-like save result.
	 *
	 * Reads the serialized id only. `ObjectEntity::getUuid()` is served by
	 * `Entity::__call()`, so a `method_exists()` guard on it was false for
	 * every real entity and never ran; `jsonSerialize()` injects `id` from the
	 * uuid, so it is the one path production takes (#400).
	 *
	 * @param object $saved The save result.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return string The UUID, or '' when it cannot be determined.
	 */
	private function extractObjectId(object $saved): string {
		if (method_exists($saved, 'jsonSerialize') === false) {
			return '';
		}

		$data = $saved->jsonSerialize();

		return $this->stringId(id: ($data['id'] ?? $data['uuid'] ?? ($data['@self']['id'] ?? null)));
	}//end extractObjectId()

	/**
	 * Normalise a candidate id to a non-empty string, or ''.
	 *
	 * @param mixed $id The candidate id.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return string The id when it is a string, '' otherwise.
	 */
	private function stringId(mixed $id): string {
		if (is_string($id) === true) {
			return $id;
		}

		return '';
	}//end stringId()
}//end class
