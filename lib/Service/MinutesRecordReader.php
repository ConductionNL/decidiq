<?php

/**
 * Decidiq Minutes Record Reader
 *
 * Loads a Minutes object under the caller's OpenRegister ACL and resolves the
 * Meeting it links to.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @spec openspec/specs/resolution-minutes/spec.md
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Exception\MissingObjectException;
use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Reads a Minutes object and its linked Meeting.
 *
 * @spec openspec/specs/resolution-minutes/spec.md
 */
class MinutesRecordReader {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 * @param LoggerInterface $logger The logger
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Fetch a Minutes object, or null when the caller cannot read it.
	 *
	 * The register and schema are set on the object service first, so
	 * OpenRegister's session-based ACL applies to the find (OWASP A01): a
	 * caller without read access gets null.
	 *
	 * @param string $minutesId UUID of the Minutes object
	 *
	 * @return array<string,mixed>|null The Minutes data, or null
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	public function find(string $minutesId): ?array {
		$this->objectService->setRegister('decidiq');
		$this->objectService->setSchema('minutes');
		$minutesEntity = $this->objectService->find($minutesId);

		if ($minutesEntity === null) {
			return null;
		}

		return $minutesEntity->getObject();
	}//end find()

	/**
	 * Fetch a Minutes object or fail.
	 *
	 * @param string $minutesId UUID of the Minutes object
	 *
	 * @throws MissingObjectException When the caller cannot read the Minutes object
	 *
	 * @return array<string,mixed> The Minutes data
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	public function require(string $minutesId): array {
		$minutes = $this->find(minutesId: $minutesId);
		if ($minutes === null) {
			throw new MissingObjectException(
				message: 'Minutes not found.'
			);
		}

		return $minutes;
	}//end require()

	/**
	 * Resolve the Meeting linked to a Minutes object.
	 *
	 * The link is either an embedded meeting carrying an id, returned as is, or
	 * a meeting UUID, fetched from the register.
	 *
	 * @param array<string,mixed> $minutes The Minutes object data
	 * @param string $failureLog The warning logged when the meeting fetch fails
	 *
	 * @throws RuntimeException With code 503 when OpenRegister fails on the fetch
	 *
	 * @return array<string,mixed>|null The Meeting data, or null when none is linked or found
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	public function linkedMeeting(array $minutes, string $failureLog): ?array {
		$meetingRelation = $minutes['relations']['meeting'] ?? $minutes['meeting'] ?? null;

		if (is_array($meetingRelation) === true) {
			return self::embeddedMeeting(relation: $meetingRelation);
		}

		// A null relation casts to '' and is rejected here.
		$meetingId = (string)$meetingRelation;
		if ($meetingId === '') {
			return null;
		}

		return $this->fetchMeeting(meetingId: $meetingId, failureLog: $failureLog);

	}//end linkedMeeting()

	/**
	 * An embedded Meeting relation, or null when it carries no id.
	 *
	 * @param array<string,mixed> $relation The embedded relation
	 *
	 * @return array<string,mixed>|null
	 */
	private static function embeddedMeeting(array $relation): ?array {
		if (isset($relation['id']) === true && $relation['id'] !== '') {
			return $relation;
		}

		return null;

	}//end embeddedMeeting()

	/**
	 * The Meeting with this id, or null when OpenRegister does not find it.
	 *
	 * @param string $meetingId  The Meeting's id
	 * @param string $failureLog The warning logged when the fetch fails
	 *
	 * @throws RuntimeException With code 503 when OpenRegister fails on the fetch
	 *
	 * @return array<string,mixed>|null
	 */
	private function fetchMeeting(string $meetingId, string $failureLog): ?array {
		try {
			return $this->objectService->find(id: $meetingId, options: new ObjectFindOptions(register: 'decidiq', schema: 'meeting'))?->getObject();
		} catch (Throwable $e) {
			$this->logger->warning($failureLog, ['exception' => $e->getMessage(), 'meetingId' => $meetingId]);
			// A 503 lets the caller tell a transient OpenRegister outage from a
			// missing relation (null above).
			throw new RuntimeException(
				'OpenRegister service is temporarily unavailable. Please try again later.',
				503,
				$e
			);
		}//end try

	}//end fetchMeeting()

	/**
	 * Resolve an agenda item's display title and payload (fail-soft to the UUID and no payload).
	 *
	 * The payload carries the item's links, which the minutes document lists for members
	 * (agenda-item-links, REQ-AIL-004).
	 *
	 * @param string $agendaItemId UUID of the agenda item
	 *
	 * @return array{title: string, item: array<string, mixed>} The title (the UUID when unresolvable) and the payload
	 *
	 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-004-links-show-wherever-members-follow-the-agenda
	 */
	public function agendaItem(string $agendaItemId): array {
		if ($agendaItemId === '') {
			return ['title' => 'Agendapunt', 'item' => []];
		}

		try {
			return $this->lookupAgendaItem(agendaItemId: $agendaItemId);
		} catch (Throwable $e) {
			$this->logger->debug(
				'Decidiq: agenda item title lookup failed for document generation',
				['agendaItemId' => $agendaItemId, 'error' => $e->getMessage()]
			);
		}

		return ['title' => $agendaItemId, 'item' => []];
	}//end agendaItem()

	/**
	 * The title, or else the name, of an agenda item with its payload; its UUID and no payload when it is missing.
	 *
	 * @param string $agendaItemId UUID of the agenda item
	 *
	 * @return array{title: string, item: array<string, mixed>}
	 */
	private function lookupAgendaItem(string $agendaItemId): array {
		$entity = $this->objectService->find(id: $agendaItemId, options: (new RegisterOptions())->find(schema: 'agenda-item'));
		if ($entity === null) {
			return ['title' => $agendaItemId, 'item' => []];
		}

		$item = $entity->getObject();
		return ['title' => (string)($item['title'] ?? ($item['name'] ?? $agendaItemId)), 'item' => $item];
	}//end lookupAgendaItem()

	/**
	 * Save the Minutes object with its generated-document record (fail-soft).
	 *
	 * @param string              $minutesId UUID of the Minutes object
	 * @param array<string,mixed> $minutes   The Minutes object data with the record appended
	 *
	 * @return void
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	public function saveWithDocument(string $minutesId, array $minutes): void {
		try {
			$this->objectService->saveObject(
				object: $minutes,
				options: (new RegisterOptions())->save(schema: 'minutes', uuid: $minutesId)
			);
		} catch (Throwable $e) {
			// The document itself was persisted; a failed bookkeeping write must
			// not fail the request. Log and continue.
			$this->logger->warning(
				'Decidiq: failed to record generated document on minutes object',
				['minutesId' => $minutesId, 'error' => $e->getMessage()]
			);
		}
	}//end saveWithDocument()
}//end class
