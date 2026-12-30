<?php

/**
 * Registration and moderation of requests to speak at a meeting.
 *
 * The states, the frozen citizen fields after approval and the required
 * rejection reason are declared on the speaking-request schema. What a
 * declaration cannot say lives here: whether the body offers speaking rights
 * at all, whether the request names an agenda item when it must (and not when
 * it must not), and whether the registration deadline (meeting start minus the
 * policy's hours) has passed, which compares across objects (design D3).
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
 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-register/spec.md#requirement-req-ins-004-registration-api-enforces-policy-and-closes-at-the-deadline
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use Exception;
use OCA\Decidiq\Exception\SpeakingRequestRefusedException;
use OCA\Decidiq\Kernel\Contracts\SpeakingRequestServiceInterface;
use OCA\Decidiq\Support\TranslatesText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use Override;

/**
 * Checks a request against the body's speaking policy and moderates it.
 *
 * @psalm-api Reached through SpeakingRequestServiceInterface, so psalm sees no caller of its public methods.
 */
class SpeakingRequestService implements SpeakingRequestServiceInterface {
	use TranslatesText;


	private const REGISTER = 'decidiq';

	private const SCHEMA = 'speaking-request';

	/**
	 * Policy lookups and rules.
	 *
	 * @var SpeakingPolicyRules
	 */
	private readonly SpeakingPolicyRules $policies;

	private const TOPIC_KEYS = ['speakerName', 'organisation', 'topicText', 'requestedMinutes'];

	private const CONTACT_KEYS = ['name', 'email', 'phone', 'address'];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object facade.
	 * @param ITimeFactory           $time          The clock.
	 * @param SpeakingSlots|null     $slots         Builds the agenda, public and queue views.
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ITimeFactory $time,
		private readonly ?SpeakingSlots $slots = null,
		private readonly ?IL10N $l10n = null,
	) {
		$this->policies = new SpeakingPolicyRules(objectService: $objectService, time: $time, l10n: $l10n);
	}//end __construct()

	/**
	 * The internal agenda view of a meeting's speaking requests: per agenda
	 * item and for the meeting block, the approved slots in order and the
	 * pending requests.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @throws SpeakingRequestRefusedException 404 when the meeting is unknown.
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-agenda-live/spec.md#requirement-req-ins-007-approved-insprekers-render-as-speaking-slots-on-the-agenda
	 */
	#[Override]
	public function agenda(string $meetingId): array {
		$this->requireMeeting(meetingId: $meetingId);
		return $this->slots()->internal(requests: $this->requestsOf(meetingId: $meetingId));
	}//end agenda()

	/**
	 * The public view of a meeting's speakers, as the body's policy allows.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return array{display: string, agenda: array<string, array<string, mixed>>}
	 *
	 * @throws SpeakingRequestRefusedException 404 when the meeting is unknown.
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-agenda-live/spec.md#requirement-req-ins-008-anonymised-public-agenda-view-per-policy
	 */
	#[Override]
	public function publicAgenda(string $meetingId): array {
		$meeting = $this->requireMeeting(meetingId: $meetingId);
		$policy  = $this->policies->findPolicy(bodyId: $this->policies->bodyOf(meeting: $meeting, supplied: ''));
		$display = (string)($policy['publicDisplay'] ?? 'count');
		if (in_array($display, SpeakingSlots::DISPLAYS, true) === false) {
			$display = 'count';
		}

		return [
			'display' => $display,
			'agenda'  => $this->slots()->public(requests: $this->requestsOf(meetingId: $meetingId), display: $display),
		];
	}//end publicAgenda()

	/**
	 * The approved speakers of an agenda item as speaker queue entries, in
	 * order, to put ahead of the entries the chair adds.
	 *
	 * @param string $meetingId    The meeting.
	 * @param string $agendaItemId The agenda item, or '' for the meeting block.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws SpeakingRequestRefusedException 404 when the meeting is unknown.
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-agenda-live/spec.md#requirement-req-ins-009-approved-insprekers-preload-the-speaker-queue-and-status-flows-back
	 */
	#[Override]
	public function queue(string $meetingId, string $agendaItemId): array {
		$this->requireMeeting(meetingId: $meetingId);
		return $this->slots()->queue(requests: $this->requestsOf(meetingId: $meetingId), agendaItemId: trim($agendaItemId));
	}//end queue()

	/**
	 * Record that an approved speaker spoke or did not show up.
	 *
	 * The whole request is saved again with only its status changed, so
	 * every other field (the contribution, the transcript segment) survives.
	 *
	 * @param string $requestId The speaking request.
	 * @param string $outcome   spoke or no-show.
	 *
	 * @return array<string, mixed> The saved request.
	 *
	 * @throws SpeakingRequestRefusedException 400 for another outcome, 404 for an unknown request,
	 *                                         409 when the request is not approved.
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-agenda-live/spec.md#requirement-req-ins-009-approved-insprekers-preload-the-speaker-queue-and-status-flows-back
	 */
	#[Override]
	public function markOutcome(string $requestId, string $outcome): array {
		if (in_array($outcome, ['spoke', 'no-show'], true) === false) {
			throw new SpeakingRequestRefusedException(message: 'The outcome is spoke or no-show.', status: 400);
		}

		$request = $this->read(schema: self::SCHEMA, id: $requestId);
		if ($request === null) {
			throw new SpeakingRequestRefusedException(message: $this->translate(text: 'Speaking request not found.'), status: 404);
		}

		if (($request['lifecycle'] ?? '') !== 'approved') {
			throw new SpeakingRequestRefusedException(
				message: $this->translate(text: 'Only an approved speaking request can be marked as spoken or no-show.'),
				status: 409
			);
		}

		$request['lifecycle'] = $outcome;
		return $this->write(request: ['id' => $requestId] + $request);
	}//end markOutcome()

	/**
	 * The speaking requests of a meeting, each with its id.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function requestsOf(string $meetingId): array {
		$rows = $this->objectService->findAll(
			config: ['filters' => ['register' => self::REGISTER, 'schema' => self::SCHEMA, 'meeting' => $meetingId]],
			_rbac: false,
			_multitenancy: false
		);

		$requests = [];
		foreach ($rows as $row) {
			$request = $row->jsonSerialize();
			if ((string)($request['meeting'] ?? '') !== $meetingId) {
				// The filter may match loosely; only this meeting's requests count.
				continue;
			}

			$request['id'] = (string)$row->getUuid();
			$requests[]    = $request;
		}

		return $requests;
	}//end requestsOf()

	/**
	 * The slot builder.
	 *
	 * @return SpeakingSlots
	 */
	private function slots(): SpeakingSlots {
		return $this->slots ?? new SpeakingSlots();
	}//end slots()

	/**
	 * The meeting a speaking request is for, or an empty string when it does not exist.
	 *
	 * @param string $requestId The speaking request.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-register/spec.md#requirement-req-ins-005-griffier-moderation-approve-reject-refer
	 */
	#[Override]
	public function meetingOf(string $requestId): string {
		return (string)($this->read(schema: self::SCHEMA, id: $requestId)['meeting'] ?? '');
	}//end meetingOf()

	/**
	 * Register a request to speak, checked against the body's speaking policy.
	 *
	 * @param array<string, mixed> $input    meeting, agendaItem, governanceBody, topic and contactDetails.
	 * @param RegistrationDeadline $deadline Enforced, or Waived when the secretariat registers past it.
	 *
	 * @return array<string, mixed> The stored request, with its id.
	 *
	 * @throws SpeakingRequestRefusedException When the policy refuses it.
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-register/spec.md#requirement-req-ins-004-registration-api-enforces-policy-and-closes-at-the-deadline
	 */
	#[Override]
	public function register(array $input, RegistrationDeadline $deadline=RegistrationDeadline::Enforced): array {
		$meetingId = trim((string)($input['meeting'] ?? ''));
		$meeting   = $this->requireMeeting(meetingId: $meetingId);
		$bodyId    = $this->policies->bodyOf(meeting: $meeting, supplied: trim((string)($input['governanceBody'] ?? '')));
		$policy    = $this->policies->policyOf(bodyId: $bodyId);
		$itemId    = $this->checkAgendaItem(policy: $policy, meetingId: $meetingId, itemId: trim((string)($input['agendaItem'] ?? '')));

		$topic = $this->requireTopic(topic: $this->pick(value: ($input['topic'] ?? []), keys: self::TOPIC_KEYS), policy: $policy);

		$late = $this->policies->deadlinePassed(meeting: $meeting, policy: $policy);
		if ($late === true && $deadline === RegistrationDeadline::Enforced) {
			throw new SpeakingRequestRefusedException(
				message: sprintf('Registration for this meeting closed %d hours before it starts.', $this->policies->deadlineHours(policy: $policy)),
				status: 409
			);
		}

		$request = [
			'meeting'        => $meetingId,
			'governanceBody' => $bodyId,
			'topic'          => $topic,
			'contactDetails' => $this->pick(value: ($input['contactDetails'] ?? []), keys: self::CONTACT_KEYS),
			'lifecycle'      => 'registered',
		];
		$request += $this->optionalFlags(itemId: $itemId, late: $late);

		return $this->write(request: $request);
	}//end register()

	/**
	 * The topic with its speaking time filled in; refuses a topic without speaker or text.
	 *
	 * @param array<string, mixed> $topic  The picked topic fields.
	 * @param array<string, mixed> $policy The body's policy.
	 *
	 * @return array<string, mixed> The topic.
	 *
	 * @throws SpeakingRequestRefusedException When the speaker's name or the topic is missing.
	 */
	private function requireTopic(array $topic, array $policy): array {
		if (trim((string)($topic['speakerName'] ?? '')) === '' || trim((string)($topic['topicText'] ?? '')) === '') {
			throw new SpeakingRequestRefusedException(
				message: $this->translate(text: 'A speaking request needs the speaker\'s name and the topic.'),
				status: 400
			);
		}

		$topic['requestedMinutes'] = (int)($topic['requestedMinutes'] ?? $this->policies->defaultMinutes(policy: $policy));
		return $topic;
	}//end requireTopic()

	/**
	 * The request fields that are only set when they apply.
	 *
	 * @param string|null $itemId The agenda item, if any.
	 * @param bool        $late   Whether it registered after the deadline.
	 *
	 * @return array<string, mixed>
	 */
	private function optionalFlags(?string $itemId, bool $late): array {
		$flags = [];
		if ($itemId !== null) {
			$flags['agendaItem'] = $itemId;
		}

		if ($late === true) {
			$flags['registeredAfterDeadline'] = true;
		}

		return $flags;
	}//end optionalFlags()

	/**
	 * Approve a registered request with a speaking time and a place in the order.
	 *
	 * @param string   $requestId The speaking request.
	 * @param int|null $minutes   The speaking time, or null for the policy's default.
	 * @param int|null $position  The order, or null for the next free place.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws SpeakingRequestRefusedException When it is not registered.
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-register/spec.md#requirement-req-ins-005-griffier-moderation-approve-reject-refer
	 */
	#[Override]
	public function approve(string $requestId, ?int $minutes=null, ?int $position=null): array {
		$request = $this->requireRegistered(requestId: $requestId);
		$this->assertAtLeastOne(minutes: $minutes, position: $position);

		$policy = $this->policies->findPolicy(bodyId: (string)($request['governanceBody'] ?? ''));

		$request['lifecycle']       = 'approved';
		$request['allottedMinutes'] = ($minutes ?? $this->policies->defaultMinutes(policy: $policy));
		$request['position']        = ($position ?? $this->policies->nextPosition(request: $request));

		return $this->write(request: $request);
	}//end approve()

	/**
	 * Refuse a speaking time or order below 1, when given.
	 *
	 * @param int|null $minutes  The allotted minutes, or null.
	 * @param int|null $position The place in the order, or null.
	 *
	 * @return void
	 *
	 * @throws SpeakingRequestRefusedException 400 when either is below 1.
	 */
	private function assertAtLeastOne(?int $minutes, ?int $position): void {
		if (self::isBelowOne(value: $minutes) === true || self::isBelowOne(value: $position) === true) {
			throw new SpeakingRequestRefusedException(message: $this->translate(text: 'Speaking time and order must be at least 1.'), status: 400);
		}
	}//end assertAtLeastOne()

	/**
	 * Whether a value is given and below 1.
	 *
	 * @param int|null $value The value, or null.
	 *
	 * @return bool
	 */
	private static function isBelowOne(?int $value): bool {
		return $value !== null && $value < 1;
	}//end isBelowOne()

	/**
	 * Reject a registered request with a reason.
	 *
	 * @param string $requestId The speaking request.
	 * @param string $reason    Why it is rejected.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws SpeakingRequestRefusedException When the reason is empty or it is not registered.
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-register/spec.md#requirement-req-ins-005-griffier-moderation-approve-reject-refer
	 */
	#[Override]
	public function reject(string $requestId, string $reason): array {
		if (trim($reason) === '') {
			throw new SpeakingRequestRefusedException(message: $this->translate(text: 'A rejection needs a reason.'), status: 400);
		}

		$request = $this->requireRegistered(requestId: $requestId);
		$request['lifecycle']       = 'rejected';
		$request['rejectionReason'] = trim($reason);

		return $this->write(request: $request);
	}//end reject()

	/**
	 * Move a registered request to another meeting and agenda item; the status stays.
	 *
	 * @param string      $requestId    The speaking request.
	 * @param string      $meetingId    The new meeting.
	 * @param string|null $agendaItemId The new agenda item, or null for the meeting as a whole.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws SpeakingRequestRefusedException When it is not registered or the target is not usable.
	 *
	 * @spec openspec/changes/archive/2026-11-24-inspreekrecht-plenair/specs/inspraak-register/spec.md#requirement-req-ins-005-griffier-moderation-approve-reject-refer
	 */
	#[Override]
	public function refer(string $requestId, string $meetingId, ?string $agendaItemId=null): array {
		$request   = $this->requireRegistered(requestId: $requestId);
		$meetingId = trim($meetingId);
		$meeting   = $this->requireMeeting(meetingId: $meetingId);
		$bodyId    = $this->policies->bodyOf(meeting: $meeting, supplied: (string)($request['governanceBody'] ?? ''));
		$policy    = $this->policies->policyOf(bodyId: $bodyId);
		$itemId    = $this->checkAgendaItem(policy: $policy, meetingId: $meetingId, itemId: trim((string)$agendaItemId));

		$request['meeting']        = $meetingId;
		$request['governanceBody'] = $bodyId;
		unset($request['agendaItem']);
		if ($itemId !== null) {
			$request['agendaItem'] = $itemId;
		}

		return $this->write(request: $request);
	}//end refer()

	/**
	 * The meeting, or a 404.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws SpeakingRequestRefusedException When it does not exist.
	 */
	private function requireMeeting(string $meetingId): array {
		$meeting = $this->read(schema: 'meeting', id: $meetingId);
		if ($meeting === null) {
			throw new SpeakingRequestRefusedException(message: $this->translate(text: 'Meeting not found.'), status: 404);
		}

		return $meeting;
	}//end requireMeeting()

	/**
	 * The agenda item the request names, checked against the policy's level.
	 *
	 * @param array<string, mixed> $policy    The speaking policy.
	 * @param string               $meetingId The meeting.
	 * @param string               $itemId    The agenda item, or ''.
	 *
	 * @return string|null The agenda item, or null for meeting-level speaking.
	 *
	 * @throws SpeakingRequestRefusedException When the item is missing, not allowed or of another meeting.
	 */
	private function checkAgendaItem(array $policy, string $meetingId, string $itemId): ?string {
		if (($policy['level'] ?? 'agenda-item') === 'meeting') {
			return $this->meetingLevelItem(itemId: $itemId);
		}

		if ($itemId === '') {
			throw new SpeakingRequestRefusedException(
				message: $this->translate(text: 'This body takes requests to speak on one agenda item; name the item.'),
				status: 400
			);
		}

		if ($this->itemOnMeeting(itemId: $itemId, meetingId: $meetingId) === false) {
			throw new SpeakingRequestRefusedException(
				message: $this->translate(text: 'The agenda item is not on this meeting\'s agenda.'),
				status: 400
			);
		}

		return $itemId;
	}//end checkAgendaItem()

	/**
	 * Whether the agenda item exists and is on the meeting.
	 *
	 * @param string $itemId    The agenda item id
	 * @param string $meetingId The meeting id
	 *
	 * @return bool
	 */
	private function itemOnMeeting(string $itemId, string $meetingId): bool {
		$item = $this->read(schema: 'agenda-item', id: $itemId);
		if ($item === null) {
			return false;
		}

		return (string)($item['meeting'] ?? '') === $meetingId;
	}//end itemOnMeeting()

	/**
	 * Refuse an agenda item on a body that takes requests at the meeting level.
	 *
	 * @param string $itemId The agenda item id the request names
	 *
	 * @return null Always null: the request is for the meeting as a whole
	 *
	 * @throws SpeakingRequestRefusedException When the request names an agenda item
	 */
	private function meetingLevelItem(string $itemId): null {
		if ($itemId !== '') {
			throw new SpeakingRequestRefusedException(
				message: 'This body takes requests to speak at the meeting as a whole, not on one agenda item.',
				status: 400
			);
		}

		return null;
	}//end meetingLevelItem()

	/**
	 * A registered request, or a refusal naming why it cannot be moderated.
	 *
	 * @param string $requestId The speaking request.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws SpeakingRequestRefusedException When it does not exist or is no longer registered.
	 */
	private function requireRegistered(string $requestId): array {
		$request = $this->read(schema: self::SCHEMA, id: $requestId);
		if ($request === null) {
			throw new SpeakingRequestRefusedException(message: $this->translate(text: 'Speaking request not found.'), status: 404);
		}

		if (($request['lifecycle'] ?? '') !== 'registered') {
			throw new SpeakingRequestRefusedException(
				message: $this->translate(text: 'Only a registered speaking request can be approved, rejected or referred.'),
				status: 409
			);
		}

		return ['id' => $requestId] + $request;
	}//end requireRegistered()

	/**
	 * Only the listed keys of an object-shaped input.
	 *
	 * @param mixed              $value The input.
	 * @param array<int, string> $keys  The keys to keep.
	 *
	 * @return array<string, mixed>
	 */
	private function pick(mixed $value, array $keys): array {
		if (is_array($value) === false) {
			return [];
		}

		return array_intersect_key($value, array_flip($keys));
	}//end pick()

	/**
	 * Read one object in system context.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function read(string $schema, string $id): ?array {
		if ($id === '') {
			return null;
		}

		$entity = $this->objectService->find(
			id: $id,
			options: new ObjectFindOptions(register: self::REGISTER, schema: $schema),
			_rbac: false,
			_multitenancy: false
		);
		if ($entity === null) {
			return null;
		}

		$data = $entity->jsonSerialize();
		unset($data['id'], $data['@self']);
		return $data;
	}//end read()

	/**
	 * Write the whole request in system context, so every field is carried forward.
	 *
	 * @param array<string, mixed> $request The complete request, with its id when it exists.
	 *
	 * @return array<string, mixed> The stored request, with its id.
	 */
	private function write(array $request): array {
		$uuid = null;
		if (isset($request['id']) === true && $request['id'] !== '') {
			$uuid = (string)$request['id'];
		}

		unset($request['id'], $request['@self']);
		$saved = $this->objectService->saveObject(
			object: $request,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA),
				uuid: $uuid
			),
			_rbac: false,
			_multitenancy: false
		);

		$stored = $saved->jsonSerialize();
		unset($stored['@self']);
		return ['id' => (string)$saved->getUuid()] + $stored;
	}//end write()
}//end class
