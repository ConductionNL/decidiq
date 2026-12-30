<?php

/**
 * Decidiq Parallel Session Listener
 *
 * Keeps an evening's parallel sessions in shape: a session is a meeting that
 * points at its evening through parentMeeting (change planning-parallel-sessions).
 *
 * @category Listener
 * @package  OCA\Decidiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-17-planning-parallel-sessions/specs/meeting-management/spec.md#requirement-req-pps-001-an-evening-holds-parallel-sessions-and-each-session-is-a-meeting
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use DateTimeImmutable;
use OCA\Decidiq\Service\DateValueParser;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IDateTimeZone;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Pre-save hook on OpenRegister's ObjectCreatingEvent and ObjectUpdatingEvent
 * for meetings.
 *
 * A meeting with a parentMeeting is a session of that evening. The save is
 * refused (HTTP 422 with the message) when the meeting is its own parent, when
 * the evening is itself a session, when the meeting already has sessions of
 * its own, when the evening does not exist, or when the session starts before
 * the evening, starts after it, or ends after it. A new session takes the
 * evening's governanceBody, meetingMode and isPublic for each of them it was
 * created without; entered values are never overwritten. OpenRegister applies
 * the schema default (isPublic false) before this hook, so through the object
 * API isPublic arrives filled: the Add session action presets it from the
 * evening instead.
 *
 * Fails soft on infrastructure errors: a lookup that throws leaves the save alone.
 *
 * @spec openspec/changes/archive/2026-11-17-planning-parallel-sessions/specs/meeting-management/spec.md#requirement-req-pps-001-an-evening-holds-parallel-sessions-and-each-session-is-a-meeting
 *
 * @implements IEventListener<Event>
 *
 * @psalm-type SessionLink = array{ownId: string|null, parentId: string, parent: array<string, mixed>|null, meeting: array<string, mixed>}
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class ParallelSessionListener implements IEventListener {

	public const NESTED_MESSAGE = 'A session cannot have sessions of its own.';

	public const OWN_PARENT_MESSAGE = 'A meeting cannot be a session of itself.';

	public const MISSING_PARENT_MESSAGE = 'The evening this session belongs to does not exist.';

	/**
	 * The fields a new session takes from its evening when left empty.
	 *
	 * @var string[]
	 */
	private const INHERITED = ['governanceBody', 'meetingMode', 'isPublic'];

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface        $logger        Logger
	 * @param ObjectServiceInterface $objectService Reads the evening and its sessions
	 * @param IDateTimeZone          $timeZone      The zone the refusal names the evening's times in
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly IDateTimeZone $timeZone,
	) {
	}//end __construct()

	/**
	 * Check the session against its evening, and fill a new session's defaults.
	 *
	 * @param Event $event The event
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-17-planning-parallel-sessions/specs/meeting-management/spec.md#requirement-req-pps-001-an-evening-holds-parallel-sessions-and-each-session-is-a-meeting
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent === false && $event instanceof ObjectUpdatingEvent === false) {
			return;
		}

		try {
			$this->checkSession(event: $event);
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: parallel session check skipped', ['exception' => $e->getMessage()]);
		}

	}//end handle()

	/**
	 * Refuse a session that does not fit its evening, else fill a new session's defaults from it.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The meeting being saved.
	 *
	 * @return void
	 */
	private function checkSession(ObjectCreatingEvent|ObjectUpdatingEvent $event): void {
		$entity   = $this->eventObject(event: $event);
		$meeting  = (array)$entity?->getObject();
		$parentId = $this->eveningOf(meeting: $meeting);
		if ($parentId === null) {
			return;
		}

		$link = [
			'ownId' => $this->referenceId(value: ($entity?->getUuid() ?? ($meeting['id'] ?? null))),
			'parentId' => $parentId,
			'parent' => $this->load(id: $parentId),
			'meeting' => $meeting,
		];
		$this->applyToSession(event: $event, link: $link);
	}//end checkSession()

	/**
	 * Refuse the session when it does not fit its evening, else fill a new session's defaults.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The meeting being saved.
	 * @param array<string, mixed>                    $link  The session's id, its evening's id, that evening and the meeting.
	 *
	 * @psalm-param SessionLink $link
	 *
	 * @return void
	 */
	private function applyToSession(ObjectCreatingEvent|ObjectUpdatingEvent $event, array $link): void {
		$refusal = $this->refusal(meeting: $link['meeting'], link: $link);
		if ($refusal !== null) {
			$event->setErrors(['message' => $refusal]);
			$event->stopPropagation();
			return;
		}

		if ($event instanceof ObjectCreatingEvent && $link['parent'] !== null) {
			$this->fillDefaults(event: $event, meeting: $link['meeting'], parent: $link['parent']);
		}
	}//end applyToSession()

	/**
	 * The evening a meeting is a session of, or null for a meeting that is no
	 * session (or an object that is no meeting).
	 *
	 * @param array<string, mixed> $meeting The meeting as it will be saved
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-17-planning-parallel-sessions/specs/meeting-management/spec.md#requirement-req-pps-001-an-evening-holds-parallel-sessions-and-each-session-is-a-meeting
	 */
	private function eveningOf(array $meeting): ?string {
		if (strtolower((string)($meeting['_schemaSlug'] ?? 'meeting')) !== 'meeting') {
			return null;
		}

		return $this->referenceId(value: ($meeting['parentMeeting'] ?? null));

	}//end eveningOf()

	/**
	 * The object an event carries: getObject() on a creating event, the NEW
	 * object on an updating event (the real ObjectUpdatingEvent has no getObject()).
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The pre-save event
	 *
	 * @return object|null
	 *
	 * @spec openspec/changes/archive/2026-11-17-planning-parallel-sessions/specs/meeting-management/spec.md#requirement-req-pps-001-an-evening-holds-parallel-sessions-and-each-session-is-a-meeting
	 */
	private function eventObject(ObjectCreatingEvent|ObjectUpdatingEvent $event): ?object {
		if ($event instanceof ObjectUpdatingEvent) {
			return $event->getNewObject();
		}

		return $event->getObject();

	}//end eventObject()

	/**
	 * Why the session cannot be saved, or null when it can.
	 *
	 * @param array<string, mixed> $meeting The meeting as it will be saved
	 * @param array<string, mixed> $link    The session's id, its evening's id, that evening and the meeting.
	 *
	 * @psalm-param SessionLink $link
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-17-planning-parallel-sessions/specs/meeting-management/spec.md#requirement-req-pps-001-an-evening-holds-parallel-sessions-and-each-session-is-a-meeting
	 */
	private function refusal(array $meeting, array $link): ?string {
		if ($link['ownId'] !== null && $link['ownId'] === $link['parentId']) {
			return self::OWN_PARENT_MESSAGE;
		}

		$parent = $link['parent'];
		if ($parent === null) {
			return self::MISSING_PARENT_MESSAGE;
		}

		return ($this->nestingRefusal(parent: $parent, ownId: $link['ownId']) ?? $this->outsideEvening(meeting: $meeting, parent: $parent));

	}//end refusal()

	/**
	 * The message for a session whose evening is itself a session, or that has
	 * sessions of its own; null otherwise.
	 *
	 * @param array<string, mixed> $parent The evening
	 * @param string|null          $ownId  The session's uuid (null while it is created)
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-17-planning-parallel-sessions/specs/meeting-management/spec.md#requirement-req-pps-001-an-evening-holds-parallel-sessions-and-each-session-is-a-meeting
	 */
	private function nestingRefusal(array $parent, ?string $ownId): ?string {
		if ($this->referenceId(value: ($parent['parentMeeting'] ?? null)) !== null || $this->hasSessions(meetingId: $ownId) === true) {
			return self::NESTED_MESSAGE;
		}

		return null;

	}//end nestingRefusal()

	/**
	 * The message for a session that falls outside its evening, or null.
	 *
	 * @param array<string, mixed> $meeting The session
	 * @param array<string, mixed> $parent  Its evening
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-17-planning-parallel-sessions/specs/meeting-management/spec.md#requirement-req-pps-001-an-evening-holds-parallel-sessions-and-each-session-is-a-meeting
	 */
	private function outsideEvening(array $meeting, array $parent): ?string {
		$evening = ['opens' => $this->moment(value: ($parent['scheduledDate'] ?? null)), 'closes' => $this->moment(value: ($parent['endDate'] ?? null))];
		$session = ['start' => $this->moment(value: ($meeting['scheduledDate'] ?? null)), 'end' => $this->moment(value: ($meeting['endDate'] ?? null))];
		if ($evening['opens'] === null || $session['start'] === null) {
			return null;
		}

		if (self::isOutside(session: $session, evening: $evening) === false) {
			return null;
		}

		return 'A session must take place within its evening, ' . $this->windowText(opens: $evening['opens'], closes: $evening['closes']) . '.';
	}//end outsideEvening()

	/**
	 * Whether a session starts before its evening opens, or starts or ends after it closes.
	 *
	 * @param array{start:DateTimeImmutable,end:?DateTimeImmutable}   $session The session's start and end.
	 * @param array{opens:DateTimeImmutable,closes:?DateTimeImmutable} $evening The evening's opening and closing.
	 *
	 * @return bool True when the session falls outside the evening
	 */
	private static function isOutside(array $session, array $evening): bool {
		if ($session['start'] < $evening['opens']) {
			return true;
		}

		$closes = $evening['closes'];

		return $closes !== null && ($session['start'] > $closes || ($session['end'] !== null && $session['end'] > $closes));
	}//end isOutside()

	/**
	 * The evening's date and times, in the reader's time zone.
	 *
	 * @param DateTimeImmutable      $opens  When the evening opens.
	 * @param DateTimeImmutable|null $closes When it closes, if known.
	 *
	 * @return string For example "3 March 2027 from 19:00 to 23:00"
	 */
	private function windowText(DateTimeImmutable $opens, ?DateTimeImmutable $closes): string {
		// OpenRegister stores date-times in UTC, so the evening's own offset is
		// gone by the time it is read back; the reader's zone names its times.
		$zone   = $this->timeZone->getTimeZone();
		$opens  = $opens->setTimezone($zone);
		$window = $opens->format('j F Y') . ' from ' . $opens->format('H:i');
		if ($closes !== null) {
			$window .= ' to ' . $closes->setTimezone($zone)->format('H:i');
		}

		return $window;
	}//end windowText()

	/**
	 * Give a new session the evening's values for the fields it was created without.
	 *
	 * @param ObjectCreatingEvent  $event   The creating event
	 * @param array<string, mixed> $meeting The new session
	 * @param array<string, mixed> $parent  Its evening
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-17-planning-parallel-sessions/specs/meeting-management/spec.md#requirement-req-pps-001-an-evening-holds-parallel-sessions-and-each-session-is-a-meeting
	 */
	private function fillDefaults(ObjectCreatingEvent $event, array $meeting, array $parent): void {
		$patch = $this->inherited(meeting: $meeting, filled: $event->getModifiedData(), parent: $parent);
		if ($patch !== []) {
			$event->setModifiedData(array_merge($event->getModifiedData(), $patch));
		}

	}//end fillDefaults()

	/**
	 * The evening's values for the fields a new session was created without.
	 *
	 * @param array<string, mixed> $meeting The new session
	 * @param array<string, mixed> $filled  What earlier hooks already filled
	 * @param array<string, mixed> $parent  Its evening
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-17-planning-parallel-sessions/specs/meeting-management/spec.md#requirement-req-pps-001-an-evening-holds-parallel-sessions-and-each-session-is-a-meeting
	 */
	private function inherited(array $meeting, array $filled, array $parent): array {
		$patch = [];
		foreach (self::INHERITED as $field) {
			$own = ($filled[$field] ?? ($meeting[$field] ?? null));
			$value = ($parent[$field] ?? null);
			if (($own === null || $own === '') && $value !== null && $value !== '') {
				$patch[$field] = $value;
			}
		}

		return $patch;

	}//end inherited()

	/**
	 * Whether a saved meeting already has sessions of its own.
	 *
	 * @param string|null $meetingId The meeting (null while it is created)
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-17-planning-parallel-sessions/specs/meeting-management/spec.md#requirement-req-pps-001-an-evening-holds-parallel-sessions-and-each-session-is-a-meeting
	 */
	private function hasSessions(?string $meetingId): bool {
		if ($meetingId === null) {
			return false;
		}

		$rows = $this->objectService->findAll(
			config: ['filters' => ['register' => 'decidiq', 'schema' => 'meeting', 'parentMeeting' => $meetingId], 'limit' => 1],
			_rbac: false,
			_multitenancy: false
		);

		return $rows !== [];

	}//end hasSessions()

	/**
	 * Load the evening as an array, or null when it does not exist.
	 *
	 * @param string $id The evening's id
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-17-planning-parallel-sessions/specs/meeting-management/spec.md#requirement-req-pps-001-an-evening-holds-parallel-sessions-and-each-session-is-a-meeting
	 */
	private function load(string $id): ?array {
		$entity = $this->objectService->find(
			id: $id,
			options: new ObjectFindOptions(register: 'decidiq', schema: 'meeting'),
			_rbac: false,
			_multitenancy: false
		);
		if ($entity === null) {
			return null;
		}

		return $entity->getObject();

	}//end load()

	/**
	 * A date-time value as a moment, or null when it is empty or unreadable.
	 *
	 * @param mixed $value The stored value
	 *
	 * @return DateTimeImmutable|null
	 *
	 * @spec openspec/changes/archive/2026-11-17-planning-parallel-sessions/specs/meeting-management/spec.md#requirement-req-pps-001-an-evening-holds-parallel-sessions-and-each-session-is-a-meeting
	 */
	private function moment(mixed $value): ?DateTimeImmutable {
		return (new DateValueParser())->parse(value: $value);
	}//end moment()

	/**
	 * The id a reference holds: a uuid string or an expanded object.
	 *
	 * @param mixed $value The stored reference
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-17-planning-parallel-sessions/specs/meeting-management/spec.md#requirement-req-pps-001-an-evening-holds-parallel-sessions-and-each-session-is-a-meeting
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
}//end class
