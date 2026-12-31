<?php

/**
 * Decidiq ORI meeting visibility
 *
 * What an anonymous ORI caller sees of meetings and agenda items.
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
 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\OriMeetingVisibilityInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use Override;

/**
 * Pure predicates for the public visibility of a meeting and an agenda item.
 *
 * A meeting is public when it is marked `isPublic: true` and has left draft
 * without being cancelled. An agenda item is public when it is not marked
 * non-public, is not internal or confidential, and belongs to a public meeting.
 * Every missing field fails closed except an unset `public` or `confidentiality`
 * on an agenda item, which the schema treats as public.
 *
 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
 *
 * @psalm-api Reached through OriMeetingVisibilityInterface, so psalm sees no caller of its public methods.
 */
final class OriMeetingVisibility implements OriMeetingVisibilityInterface {

	/**
	 * The meeting lifecycle states an anonymous caller may see.
	 *
	 * @var list<string>
	 */
	public const PUBLIC_MEETING_STATES = ['scheduled', 'opened', 'paused', 'adjourned', 'closed'];

	/**
	 * The ORI resources this rule judges.
	 *
	 * @var list<string>
	 */
	public const RESOURCES = ['events', 'agendaitems'];

	/**
	 * Meetings read in this request: id => meeting (null = absent).
	 *
	 * @var array<string, array<string, mixed>|null>
	 */
	private array $meetings = [];

	/**
	 * Constructor.
	 *
	 * @param object $objectService The OpenRegister object service the caller reads with
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public function __construct(
		private readonly object $objectService,
	) {
	}//end __construct()

	/**
	 * Whether this rule judges an ORI resource.
	 *
	 * @param string $resource The ORI resource slug
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	#[Override]
	public function judges(string $resource): bool {
		return in_array($resource, self::RESOURCES, true);
	}//end judges()

	/**
	 * The OpenRegister filters for a judged resource's list: only meetings marked
	 * public are read; agenda items are judged one by one.
	 *
	 * @param string                    $resource The ORI resource slug
	 * @param array<string, mixed>      $filters  The register and schema filters
	 *
	 * @return array<string, mixed> The filters
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	#[Override]
	public function filters(string $resource, array $filters): array {
		if ($resource === 'events') {
			$filters['isPublic'] = true;
		}

		return $filters;
	}//end filters()

	/**
	 * The objects of a list an anonymous caller may see; other resources pass unchanged.
	 *
	 * @param string   $resource The ORI resource slug
	 * @param iterable $objects  The objects the list read
	 *
	 * @return iterable The visible objects
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	#[Override]
	public function visibleObjects(string $resource, iterable $objects): iterable {
		if ($this->judges(resource: $resource) === false) {
			return $objects;
		}

		$visible = [];
		foreach ($objects as $object) {
			$data = self::objectData(object: $object);
			if (is_array($data) === true && $this->shows(resource: $resource, object: $data) === true) {
				$visible[] = $data;
			}
		}

		return $visible;
	}//end visibleObjects()

	/**
	 * An object as data: its serialised form when it can serialise itself.
	 *
	 * @param mixed $object An object or row from the listing
	 *
	 * @return mixed The data to judge
	 */
	private static function objectData(mixed $object): mixed {
		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			return $object->jsonSerialize();
		}

		return $object;
	}//end objectData()

	/**
	 * Whether an anonymous caller may see one meeting or agenda item.
	 *
	 * @param string               $resource `events` or `agendaitems`
	 * @param array<string, mixed> $object   The meeting or agenda item
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	#[Override]
	public function shows(string $resource, array $object): bool {
		if ($resource === 'events') {
			return self::isPublicMeeting(meeting: $object);
		}

		if (self::isPublicItemOnItsOwn(item: $object) === false) {
			return false;
		}

		$meetingId = self::meetingIdOf(item: $object);
		if ($meetingId === null) {
			return false;
		}

		$meeting = $this->meeting(id: $meetingId);

		return self::isPublicMeeting(meeting: $meeting);
	}//end shows()

	/**
	 * The meeting with this id, read once per request; null when it does not exist.
	 *
	 * @param string $id The meeting id
	 *
	 * @return array<string, mixed>|null The meeting
	 */
	private function meeting(string $id): ?array {
		if (array_key_exists($id, $this->meetings) === true) {
			return $this->meetings[$id];
		}

		$meeting = null;
		try {
			$entity = $this->objectService->find(id: $id, options: new ObjectFindOptions(register: 'decidiq', schema: 'meeting'));
			if ($entity !== null) {
				$meeting = $entity->jsonSerialize();
			}
		} catch (DoesNotExistException $e) {
			$meeting = null;
		}

		$this->meetings[$id] = $meeting;

		return $meeting;
	}//end meeting()

	/**
	 * Whether a meeting is public.
	 *
	 * @param array<string, mixed>|null $meeting The meeting, or null when unknown
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public static function isPublicMeeting(?array $meeting): bool {
		if ($meeting === null || ($meeting['isPublic'] ?? null) !== true) {
			return false;
		}

		return in_array(($meeting['lifecycle'] ?? null), self::PUBLIC_MEETING_STATES, true);
	}//end isPublicMeeting()

	/**
	 * Whether an agenda item is public on its own, before its meeting is read.
	 *
	 * @param array<string, mixed> $item The agenda item
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public static function isPublicItemOnItsOwn(array $item): bool {
		if (($item['public'] ?? null) === false) {
			return false;
		}

		$confidentiality = ($item['confidentiality'] ?? null);

		return $confidentiality === null || $confidentiality === '' || $confidentiality === 'public';
	}//end isPublicItemOnItsOwn()

	/**
	 * Whether an agenda item is public, given its meeting.
	 *
	 * @param array<string, mixed>      $item    The agenda item
	 * @param array<string, mixed>|null $meeting Its meeting, or null when unknown
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public static function isPublicAgendaItem(array $item, ?array $meeting): bool {
		return self::isPublicItemOnItsOwn(item: $item) === true && self::isPublicMeeting(meeting: $meeting) === true;
	}//end isPublicAgendaItem()

	/**
	 * The id of the meeting an agenda item belongs to.
	 *
	 * @param array<string, mixed> $item The agenda item
	 *
	 * @return string|null The meeting id, or null when the item names none
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public static function meetingIdOf(array $item): ?string {
		$meeting = ($item['meeting'] ?? null);
		if (is_array($meeting) === true) {
			$meeting = ($meeting['id'] ?? ($meeting['uuid'] ?? null));
		}

		if (is_string($meeting) === false || $meeting === '') {
			return null;
		}

		return $meeting;
	}//end meetingIdOf()
}//end class
