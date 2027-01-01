<?php

/**
 * Decidiq Agenda Item Submissions
 *
 * A member of a meeting's body adds an item to that meeting, or withdraws
 * their own, until the meeting opens.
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
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use OCA\Decidiq\Support\TranslatesText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Http;
use OCP\IL10N;
use Throwable;

/**
 * Adds and withdraws a member's agenda items while the meeting is `draft` or `scheduled`.
 *
 * Every check runs before anything is written: the meeting exists and has not
 * opened, and the caller holds a membership of the meeting's body that is active
 * today. The status comes from the body's `agendaSubmission` and the submitter is
 * the caller, never a request field. The write itself runs with the app's own
 * authority, because the object API no longer lets every signed-in user create an
 * agenda item.
 *
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
class AgendaItemSubmissions {
	use TranslatesText;

	/**
	 * The register every object lives in.
	 */
	private const REGISTER = 'decidiq';

	/**
	 * The lifecycles in which members may still change the agenda.
	 */
	public const OPEN_LIFECYCLES = ['draft', 'scheduled'];

	/**
	 * The order number of a proposal, which waits off the agenda.
	 */
	public const OFF_AGENDA_ORDER = 999;

	/**
	 * The refusal once the meeting has started.
	 */
	public const STARTED_MESSAGE = 'The meeting has started; ask the chair to add the item';

	/**
	 * The item types a member may choose, as the AgendaItem schema lists them.
	 */
	public const ITEM_TYPES = ['informational', 'discussion', 'decision'];

	/**
	 * Construct the service.
	 *
	 * @param ObjectServiceInterface $objectService       Reads and writes OpenRegister objects.
	 * @param ParticipantResolver    $participantResolver Resolves a meeting's governance body.
	 * @param WrittenRoundStore      $store               Reads every matching row, page by page.
	 * @param IL10N|null             $l10n                Translates the messages; null keeps the English source.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ParticipantResolver $participantResolver,
		private readonly WrittenRoundStore $store,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * Add an item to a meeting for a member of its body.
	 *
	 * @param string               $meetingId The meeting.
	 * @param string               $userId    The caller's Nextcloud user id.
	 * @param array<string, mixed> $input     The request: `title`, optional `description` and `itemType`.
	 * @param DateTimeImmutable    $today     The day of the request.
	 *
	 * @return array{status: int, body: array<string, mixed>} The HTTP status and the stored item, or the refusal.
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
	 */
	public function add(string $meetingId, string $userId, array $input, DateTimeImmutable $today): array {
		$title = trim((string)($input['title'] ?? ''));
		if ($title === '') {
			return self::refusal(status: Http::STATUS_BAD_REQUEST, message: $this->translate(text: 'An agenda item needs a title.'));
		}

		$itemType = self::itemTypeOf(input: $input);
		if ($itemType === null) {
			$message = $this->translate(text: 'Choose informational, discussion or decision as the item type.');
			return self::refusal(status: Http::STATUS_BAD_REQUEST, message: $message);
		}

		$refused = $this->refuseUnlessOpenToMember(meetingId: $meetingId, userId: $userId, today: $today);
		if ($refused !== null) {
			return $refused;
		}

		$item = [
			'title' => $title,
			'description' => trim((string)($input['description'] ?? '')),
			'itemType' => $itemType,
			'meeting' => $meetingId,
			'submitter' => $userId,
		];

		$item = array_merge($item, $this->placementOf(meetingId: $meetingId));

		return ['status' => Http::STATUS_CREATED, 'body' => $this->save(item: $item)];
	}//end add()

	/**
	 * Where a member's item goes: after the last item when the body takes items directly, otherwise
	 * proposed and off the agenda until the chair accepts it.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return array<string, mixed> The item's `orderNumber`, and `status` for a proposal.
	 */
	private function placementOf(string $meetingId): array {
		if ($this->submissionOf(meetingId: $meetingId) === 'direct') {
			return ['orderNumber' => ($this->lastOrderNumber(meetingId: $meetingId) + 1)];
		}

		return ['status' => 'proposed', 'orderNumber' => self::OFF_AGENDA_ORDER];
	}//end placementOf()

	/**
	 * The item type a request asks for: `discussion` when it names none, null when it names one the schema does not list.
	 *
	 * @param array<string, mixed> $input The request.
	 *
	 * @return string|null The item type, or null when it is not allowed.
	 */
	private static function itemTypeOf(array $input): ?string {
		$itemType = trim((string)($input['itemType'] ?? ''));
		if ($itemType === '') {
			return 'discussion';
		}

		if (in_array($itemType, self::ITEM_TYPES, true) === false) {
			return null;
		}

		return $itemType;
	}//end itemTypeOf()

	/**
	 * Withdraw the caller's own item from a meeting that has not opened, and renumber the rest.
	 *
	 * @param string            $meetingId The meeting.
	 * @param string            $itemId    The item to withdraw.
	 * @param string            $userId    The caller's Nextcloud user id.
	 * @param DateTimeImmutable $today     The day of the request.
	 *
	 * @return array{status: int, body: array<string, mixed>} The HTTP status and the outcome, or the refusal.
	 *
	 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
	 */
	public function withdraw(string $meetingId, string $itemId, string $userId, DateTimeImmutable $today): array {
		$item = $this->find(id: $itemId, schema: 'agenda-item');
		if ($item === null || self::idOf(value: ($item['meeting'] ?? null)) !== $meetingId) {
			return self::refusal(status: Http::STATUS_NOT_FOUND, message: $this->translate(text: 'Agenda item not found.'));
		}

		if (($item['submitter'] ?? null) !== $userId) {
			return self::refusal(status: Http::STATUS_FORBIDDEN, message: $this->translate(text: 'Only the member who added the item can withdraw it.'));
		}

		$refused = $this->refuseUnlessOpenToMember(meetingId: $meetingId, userId: $userId, today: $today);
		if ($refused !== null) {
			return $refused;
		}

		$this->objectService->deleteObject(
			new ObjectDeletion(uuid: $itemId, target: new ObjectFindTarget(register: self::REGISTER, schema: 'agenda-item')),
			_rbac: false,
			_multitenancy: false
		);
		$this->renumber(meetingId: $meetingId);

		return ['status' => Http::STATUS_OK, 'body' => ['withdrawn' => $itemId]];
	}//end withdraw()

	/**
	 * The refusal when the meeting is missing, has opened, or the caller is no active member of its body.
	 *
	 * @param string            $meetingId The meeting.
	 * @param string            $userId    The caller.
	 * @param DateTimeImmutable $today     The day of the request.
	 *
	 * @return array{status: int, body: array<string, mixed>}|null Null when the caller may change the agenda.
	 */
	private function refuseUnlessOpenToMember(string $meetingId, string $userId, DateTimeImmutable $today): ?array {
		$meeting = $this->find(id: $meetingId, schema: 'meeting');
		if ($meeting === null) {
			return self::refusal(status: Http::STATUS_NOT_FOUND, message: $this->translate(text: 'Meeting not found.'));
		}

		$bodyId = $this->bodyOf(meetingId: $meetingId);
		if ($bodyId === '' || $this->isActiveMember(bodyId: $bodyId, userId: $userId, today: $today) === false) {
			return self::refusal(status: Http::STATUS_FORBIDDEN, message: $this->translate(text: 'Only a member of this body can add items to its meetings.'));
		}

		$lifecycle = (string)($meeting['lifecycle'] ?? 'draft');
		if (in_array($lifecycle, self::OPEN_LIFECYCLES, true) === false) {
			return self::refusal(status: Http::STATUS_FORBIDDEN, message: $this->translate(text: self::STARTED_MESSAGE));
		}

		return null;
	}//end refuseUnlessOpenToMember()

	/**
	 * The meeting's governance body: its own `governanceBody`, else the resolver's answer; '' when neither.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return string
	 */
	private function bodyOf(string $meetingId): string {
		$bodyId = self::idOf(value: ($this->find(id: $meetingId, schema: 'meeting')['governanceBody'] ?? null));
		if ($bodyId === null) {
			$bodyId = $this->participantResolver->resolveGovernanceBodyId(meetingId: $meetingId);
		}

		return (string)($bodyId ?? '');
	}//end bodyOf()

	/**
	 * Whether the user holds a membership of the body that is active on the day.
	 *
	 * @param string            $bodyId The governance body.
	 * @param string            $userId The Nextcloud user id.
	 * @param DateTimeImmutable $today  The day.
	 *
	 * @return bool
	 */
	private function isActiveMember(string $bodyId, string $userId, DateTimeImmutable $today): bool {
		foreach ($this->findAll(schema: 'membership', filters: ['governanceBody' => $bodyId]) as $membership) {
			if (self::isActiveOn(membership: $membership, day: $today->format('Y-m-d')) === false) {
				continue;
			}

			$person = $this->find(id: (string)(self::idOf(value: ($membership['person'] ?? null)) ?? ''), schema: 'person');
			if ($person !== null && trim((string)($person['nextcloudUserId'] ?? '')) === $userId) {
				return true;
			}
		}

		return false;
	}//end isActiveMember()

	/**
	 * Whether a membership's start and end dates include the day (REQ-PMB-011's active window).
	 *
	 * @param array<string, mixed> $membership The membership.
	 * @param string               $day        The day, `Y-m-d`.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/person-and-membership/spec.md#requirement-req-pmb-011-membership-schema-orgmembership-relationship
	 */
	public static function isActiveOn(array $membership, string $day): bool {
		$start = substr(trim((string)($membership['startDate'] ?? '')), 0, 10);
		$end   = substr(trim((string)($membership['endDate'] ?? '')), 0, 10);

		return ($start === '' || $start <= $day) && ($end === '' || $end >= $day);
	}//end isActiveOn()

	/**
	 * The body's `agendaSubmission` for a meeting: `direct`, or `proposal` when not set.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return string
	 */
	private function submissionOf(string $meetingId): string {
		$bodyId = $this->bodyOf(meetingId: $meetingId);
		foreach ($this->findAll(schema: 'body-governance-configuration', filters: ['governanceBody' => $bodyId]) as $configuration) {
			if (($configuration['agendaSubmission'] ?? null) === 'direct') {
				return 'direct';
			}
		}

		return 'proposal';
	}//end submissionOf()

	/**
	 * The meeting's items that are on the agenda: not proposed and not rejected.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return list<array<string, mixed>> Sorted by order number.
	 */
	private function agendaItems(string $meetingId): array {
		$items = array_values(
			array_filter(
				$this->findAll(schema: 'agenda-item', filters: ['meeting' => $meetingId]),
				static fn (array $item): bool => in_array(($item['status'] ?? null), ['proposed', 'rejected'], true) === false
			)
		);
		usort($items, static fn (array $left, array $right): int => ((int)($left['orderNumber'] ?? 0) <=> (int)($right['orderNumber'] ?? 0)));

		return $items;
	}//end agendaItems()

	/**
	 * The highest order number on the meeting's agenda, 0 for an empty agenda.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return int
	 */
	private function lastOrderNumber(string $meetingId): int {
		$last = 0;
		foreach ($this->agendaItems(meetingId: $meetingId) as $item) {
			$last = max($last, (int)($item['orderNumber'] ?? 0));
		}

		return $last;
	}//end lastOrderNumber()

	/**
	 * Give the meeting's agenda items order numbers 1..n in their current order.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return void
	 */
	private function renumber(string $meetingId): void {
		$number = 1;
		foreach ($this->agendaItems(meetingId: $meetingId) as $item) {
			if ((int)($item['orderNumber'] ?? 0) !== $number) {
				$item['orderNumber'] = $number;
				$this->save(item: $item);
			}

			$number++;
		}
	}//end renumber()

	/**
	 * One object as an array, or null when it does not exist.
	 *
	 * @param string $id     The object.
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, mixed>|null
	 */
	private function find(string $id, string $schema): ?array {
		if ($id === '') {
			return null;
		}

		try {
			$entity = $this->objectService->find(
				id: $id,
				options: new ObjectFindOptions(register: self::REGISTER, schema: $schema),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable) {
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return $entity->jsonSerialize();
	}//end find()

	/**
	 * The objects of a schema that match the filters, as arrays.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function findAll(string $schema, array $filters): array {
		return $this->store->findAll(schema: $schema, filters: $filters);
	}//end findAll()

	/**
	 * Store an agenda item with the app's authority.
	 *
	 * @param array<string, mixed> $item The item.
	 *
	 * @return array<string, mixed> The stored item.
	 */
	private function save(array $item): array {
		$saved = $this->objectService->saveObject(
			object: $item,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: 'agenda-item')),
			_rbac: false,
			_multitenancy: false
		);

		return $saved->jsonSerialize();
	}//end save()

	/**
	 * The id a reference holds: a uuid string or an expanded object.
	 *
	 * @param mixed $value The reference.
	 *
	 * @return string|null
	 */
	private static function idOf(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['uuid'] ?? null));
		}

		if (is_scalar($value) === false || trim((string)$value) === '') {
			return null;
		}

		return trim((string)$value);
	}//end idOf()

	/**
	 * A refusal as status and body.
	 *
	 * @param int    $status  The HTTP status.
	 * @param string $message The message.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 */
	private static function refusal(int $status, string $message): array {
		return ['status' => $status, 'body' => ['message' => $message]];
	}//end refusal()
}//end class
