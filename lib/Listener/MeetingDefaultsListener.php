<?php

/**
 * Decidiq Meeting Defaults Listener
 *
 * Fills the fields a new meeting was created without from its meeting type,
 * then from its governance body (change meeting-rules-from-body-and-type).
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
 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-001-a-new-meeting-takes-its-type-and-body-defaults
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Pre-save hook on OpenRegister's ObjectCreatingEvent for meetings.
 *
 * A meeting created with a `type` (MeetingType) gets, for each field left
 * empty: the type's governance body, `quorumRequired` from the type's
 * `defaultQuorum` or else the body's `quorum`, an `endDate` of
 * `scheduledDate` plus the type's `defaultDurationMinutes`, and the type's
 * `initialLifecycle`. OpenRegister applies schema defaults before this hook
 * runs, so `lifecycle` arrives as `draft`: a type's initial stage replaces
 * `draft`. `isPublic` has no schema default, so a meeting entered without one
 * takes the type's `isPublic`, else `true` when its governance body's
 * `publishingPolicy` is `public`; still absent reads as staff-only. The fill goes back through
 * setModifiedData(), which OpenRegister merges before the insert.
 *
 * Fails soft: a lookup error leaves the meeting as entered.
 *
 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-001-a-new-meeting-takes-its-type-and-body-defaults
 *
 * @implements IEventListener<Event>
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class MeetingDefaultsListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface        $logger        Logger
	 * @param ObjectServiceInterface $objectService Reads the meeting type and body
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Fill the new meeting's empty fields.
	 *
	 * @param Event $event The event
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-001-a-new-meeting-takes-its-type-and-body-defaults
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent === false) {
			return;
		}

		try {
			$patch = $this->patchFor(meeting: (array)$event->getObject()->getObject());
			if ($patch !== []) {
				$event->setModifiedData(array_merge($event->getModifiedData(), $patch));
			}
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: meeting defaults skipped', ['exception' => $e->getMessage()]);
		}

	}//end handle()

	/**
	 * The fields to set on a meeting about to be created, empty for another schema.
	 *
	 * @param array<string, mixed> $meeting The meeting as it will be saved
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-001-a-new-meeting-takes-its-type-and-body-defaults
	 */
	private function patchFor(array $meeting): array {
		if (strtolower((string)($meeting['_schemaSlug'] ?? 'meeting')) !== 'meeting') {
			return [];
		}

		$type  = $this->load(id: $this->referenceId(value: ($meeting['type'] ?? null)), schema: 'meeting-type');
		$patch = [];
		if ($type !== null) {
			$patch = $this->defaultsFor(meeting: $meeting, type: $type);
		}

		return array_merge($patch, $this->bodyPublishingDefault(meeting: array_merge($meeting, $patch)));
	}//end patchFor()

	/**
	 * The fields to fill, from the type and then the body.
	 *
	 * @param array<string, mixed> $meeting The meeting as it will be saved
	 * @param array<string, mixed> $type    Its meeting type
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-001-a-new-meeting-takes-its-type-and-body-defaults
	 */
	private function defaultsFor(array $meeting, array $type): array {
		$patch = [];

		$bodyId = $this->referenceId(value: ($meeting['governanceBody'] ?? null));
		if ($bodyId === null) {
			$bodyId = $this->referenceId(value: ($type['governanceBody'] ?? null));
			if ($bodyId !== null) {
				$patch['governanceBody'] = $bodyId;
			}
		}

		$quorum = $this->quorum(meeting: $meeting, type: $type, bodyId: $bodyId);
		if ($quorum !== null) {
			$patch['quorumRequired'] = $quorum;
		}

		$endDate = $this->endDate(meeting: $meeting, minutes: ($type['defaultDurationMinutes'] ?? null));
		if ($endDate !== null) {
			$patch['endDate'] = $endDate;
		}

		return array_merge($patch, $this->stageDefaults(meeting: $meeting, type: $type));

	}//end defaultsFor()

	/**
	 * The quorum for a meeting entered without one: the type's, else the body's.
	 *
	 * @param array<string, mixed> $meeting The meeting
	 * @param array<string, mixed> $type    Its meeting type
	 * @param string|null          $bodyId  Its governance body
	 *
	 * @return int|null Null when nothing is to be filled
	 *
	 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-001-a-new-meeting-takes-its-type-and-body-defaults
	 */
	private function quorum(array $meeting, array $type, ?string $bodyId): ?int {
		if ($this->isEmpty(value: ($meeting['quorumRequired'] ?? null)) === false) {
			return null;
		}

		return $this->positiveInt(value: ($type['defaultQuorum'] ?? $this->bodyQuorum(bodyId: $bodyId)));

	}//end quorum()

	/**
	 * The quorum configured on a governance body.
	 *
	 * @param string|null $bodyId Its governance body
	 *
	 * @return mixed The stored quorum, or null
	 */
	private function bodyQuorum(?string $bodyId): mixed {
		return ($this->load(id: $bodyId, schema: 'governance-body')['quorum'] ?? null);

	}//end bodyQuorum()

	/**
	 * The value when it is a positive integer, else null.
	 *
	 * @param mixed $value The candidate
	 *
	 * @return int|null
	 */
	private function positiveInt(mixed $value): ?int {
		if (is_int($value) === false || $value <= 0) {
			return null;
		}

		return $value;

	}//end positiveInt()

	/**
	 * The type's initial stage (replacing the schema default `draft`) and its
	 * public flag (only when the meeting has none).
	 *
	 * @param array<string, mixed> $meeting The meeting
	 * @param array<string, mixed> $type    Its meeting type
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-001-a-new-meeting-takes-its-type-and-body-defaults
	 */
	private function stageDefaults(array $meeting, array $type): array {
		return array_merge(
			$this->lifecycleDefault(meeting: $meeting, type: $type),
			$this->publicDefault(meeting: $meeting, type: $type)
		);

	}//end stageDefaults()

	/**
	 * The type's initial lifecycle, when the meeting still has the schema default.
	 *
	 * @param array<string, mixed> $meeting The meeting
	 * @param array<string, mixed> $type    Its meeting type
	 *
	 * @return array<string, mixed>
	 */
	private function lifecycleDefault(array $meeting, array $type): array {
		$initial = (string)($type['initialLifecycle'] ?? '');
		if ($initial !== '' && $initial !== 'draft' && in_array(($meeting['lifecycle'] ?? null), [null, '', 'draft'], true) === true) {
			return ['lifecycle' => $initial];
		}

		return [];

	}//end lifecycleDefault()

	/**
	 * The type's public flag, when the meeting has none.
	 *
	 * @param array<string, mixed> $meeting The meeting
	 * @param array<string, mixed> $type    Its meeting type
	 *
	 * @return array<string, mixed>
	 */
	private function publicDefault(array $meeting, array $type): array {
		if (($meeting['isPublic'] ?? null) === null && is_bool($type['isPublic'] ?? null) === true) {
			return ['isPublic' => $type['isPublic']];
		}

		return [];

	}//end publicDefault()

	/**
	 * A meeting entered without a public flag, by a type that set none,
	 * follows its governance body's publishingPolicy: 'public' makes it
	 * public; anything else leaves it staff-only. An entered value wins.
	 *
	 * @param array<string, mixed> $meeting The meeting with the type defaults applied
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/p3-citizen-participation/spec.md#requirement-meeting-public-visibility-flag
	 */
	private function bodyPublishingDefault(array $meeting): array {
		if (($meeting['isPublic'] ?? null) !== null) {
			return [];
		}

		$body = $this->load(id: $this->referenceId(value: ($meeting['governanceBody'] ?? null)), schema: 'governance-body');
		if (($body['publishingPolicy'] ?? null) !== 'public') {
			return [];
		}

		return ['isPublic' => true];

	}//end bodyPublishingDefault()

	/**
	 * The end of the meeting: its start plus the type's planned length, when
	 * no end was entered.
	 *
	 * @param array<string, mixed> $meeting The meeting
	 * @param mixed                $minutes The type's defaultDurationMinutes
	 *
	 * @return string|null ISO 8601, or null when nothing is to be filled
	 *
	 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-001-a-new-meeting-takes-its-type-and-body-defaults
	 */
	private function endDate(array $meeting, mixed $minutes): ?string {
		$start = $this->startOf(meeting: $meeting);
		if ($this->isEmpty(value: ($meeting['endDate'] ?? null)) === false || $start === '' || $this->positiveInt(value: $minutes) === null) {
			return null;
		}

		return (new DateTimeImmutable($start))->add(new DateInterval('PT' . $minutes . 'M'))->format(DateTimeInterface::ATOM);

	}//end endDate()

	/**
	 * The scheduled start of the meeting as a string, '' when absent.
	 *
	 * @param array<string, mixed> $meeting The meeting
	 *
	 * @return string
	 */
	private function startOf(array $meeting): string {
		return (string)($meeting['scheduledDate'] ?? '');

	}//end startOf()

	/**
	 * Load one object as an array, or null.
	 *
	 * @param string|null $id     The object id
	 * @param string      $schema The schema slug
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-001-a-new-meeting-takes-its-type-and-body-defaults
	 */
	private function load(?string $id, string $schema): ?array {
		if ($id === null) {
			return null;
		}

		return $this->entityObject(id: $id, schema: $schema);

	}//end load()

	/**
	 * Find one object, or null when it is missing or the lookup fails.
	 *
	 * @param string $id     The object id
	 * @param string $schema The schema slug
	 *
	 * @return array<string, mixed>|null
	 */
	private function entityObject(string $id, string $schema): ?array {
		try {
			$entity = $this->objectService->find(id: $id, options: new ObjectFindOptions(register: 'decidiq', schema: $schema));
		} catch (Throwable) {
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return $entity->getObject();

	}//end entityObject()

	/**
	 * The id a reference holds: a uuid string or an expanded object.
	 *
	 * @param mixed $value The stored reference
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-001-a-new-meeting-takes-its-type-and-body-defaults
	 */
	private function referenceId(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['uuid'] ?? null));
		}

		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;

	}//end referenceId()

	/**
	 * Whether a field counts as not entered.
	 *
	 * @param mixed $value The value
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-001-a-new-meeting-takes-its-type-and-body-defaults
	 */
	private function isEmpty(mixed $value): bool {
		return $value === null || $value === '' || $value === 0;

	}//end isEmpty()
}//end class
