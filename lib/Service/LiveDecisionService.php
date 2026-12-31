<?php

/**
 * Decidiq Live Decision Service
 *
 * Service for recording decisions during active meetings via the live decision panel.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use Exception;
use OCA\Decidiq\Exception\MissingObjectException;
use OCA\Decidiq\Kernel\Contracts\LiveDecisionServiceInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Stateless service that records decisions during active meetings.
 *
 * Verifies that the Meeting lifecycle is 'opened', creates Decision objects,
 * auto-creates draft Minutes if needed, and links decisions to minutes.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-2
 *
 * @psalm-api Reached through LiveDecisionServiceInterface, so psalm sees no caller of its public methods.
 */
class LiveDecisionService implements LiveDecisionServiceInterface {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container
	 * @param LoggerInterface $logger The logger
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-2
	 */
	public function __construct(
		private ContainerInterface $container,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Record a decision during an active meeting.
	 *
	 * Verifies the Meeting lifecycle is 'opened'; creates a Decision object;
	 * calls ensureDraftMinutes to auto-create draft Minutes if needed; links
	 * the Decision to the Minutes via relation; returns the Decision's slug.
	 *
	 * @param string $meetingId The Meeting ID
	 * @param array $decisionData Decision data (title, text, outcome, legalBasis)
	 *
	 * @return string The slug of the created Decision
	 *
	 * @throws MissingObjectException If the Meeting is not found
	 * @throws Exception If the Meeting lifecycle is not 'opened'
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-2.1
	 */
	#[Override]
	public function recordDecision(string $meetingId, array $decisionData): string {
		try {
			$this->assertInSession(meetingId: $meetingId);

			// Ensure draft Minutes exist (side-effect: creates draft if missing).
			$this->ensureDraftMinutes(meetingId: $meetingId);

			$decision = $this->saveDecision(decision: $this->decisionFor(meetingId: $meetingId, decisionData: $decisionData));
			$decisionSlug = $decision['@self']['slug'] ?? $decision['id'] ?? '';

			$this->logger->info("Decision recorded in live mode for meeting $meetingId: $decisionSlug");
			$this->announceRecorded(decision: $decision, decisionSlug: $decisionSlug);

			return $decisionSlug;
		} catch (Exception $e) {
			$this->logger->error('LiveDecisionService::recordDecision failed: ' . $e->getMessage());
			throw $e;
		}//end try
	}//end recordDecision()

	/**
	 * Refuse unless the meeting exists and is in session ('opened').
	 *
	 * @param string $meetingId UUID of the meeting
	 *
	 * @return void
	 *
	 * @throws MissingObjectException When the meeting does not exist
	 * @throws Exception              (409) When the meeting is not in session
	 */
	private function assertInSession(string $meetingId): void {
		$meetingEntity = $this->objectService->find(id: $meetingId, options: new ObjectFindOptions(register: 'decidiq', schema: 'meeting'));
		if ($meetingEntity === null) {
			throw new MissingObjectException(message: 'Meeting not found.');
		}

		if (($meetingEntity->jsonSerialize()['lifecycle'] ?? null) !== 'opened') {
			throw new Exception('A decision can only be recorded while the meeting is in session.', 409);
		}
	}//end assertInSession()

	/**
	 * Save a decision and return it as stored.
	 *
	 * @param array<string, mixed> $decision The decision to save
	 *
	 * @return array<string, mixed>
	 */
	private function saveDecision(array $decision): array {
		$decisionEntity = $this->objectService->saveObject(
			object: $decision,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'decision'))
		);

		return $decisionEntity->jsonSerialize();
	}//end saveDecision()

	/**
	 * Activity feed (fail-soft): a decision was recorded.
	 *
	 * @param array<string, mixed> $decision     The stored decision
	 * @param string               $decisionSlug Its slug (or id)
	 *
	 * @return void
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	private function announceRecorded(array $decision, string $decisionSlug): void {
		try {
			$this->container->get(\OCA\Decidiq\Service\ActivityPublisherService::class)->publishGovernanceEvent(
				activity: $this->recordedActivity(decision: $decision, decisionSlug: $decisionSlug)
			);
		} catch (Throwable $activityError) {
			$this->logger->debug('Decidiq: activity publish skipped', ['error' => $activityError->getMessage()]);
		}
	}//end announceRecorded()

	/**
	 * The activity entry of a recorded decision.
	 *
	 * @param array<string, mixed> $decision     The stored decision
	 * @param string               $decisionSlug Its slug (or id)
	 *
	 * @return array<string, string>
	 */
	private function recordedActivity(array $decision, string $decisionSlug): array {
		return [
			'subject' => \OCA\Decidiq\Activity\DecidiqProvider::SUBJECT_DECISION_RECORDED,
			'title' => (string)($decision['title'] ?? $decisionSlug),
			'status' => (string)($decision['outcome'] ?? ''),
			'objectType' => 'decision',
			'objectUuid' => (string)($decision['id'] ?? ($decision['@self']['id'] ?? $decisionSlug)),
			'segment' => 'decisions',
		];
	}//end recordedActivity()

	/**
	 * The decision as the Decision schema declares it: its meeting and, when
	 * the live screen sent one, the current agenda item; a type (the dialog's
	 * choice, else resolution); an outcome only when one was taken.
	 *
	 * @param string               $meetingId    The meeting
	 * @param array<string, mixed> $decisionData The request's fields
	 *
	 * @return array<string, mixed> The decision to save
	 *
	 * @spec openspec/specs/agenda-live-management/spec.md#requirement-req-lsc-003-a-decision-is-recorded-when-it-is-taken
	 */
	private function decisionFor(string $meetingId, array $decisionData): array {
		$decision = [
			'title' => (string)($decisionData['title'] ?? ''),
			'text' => (string)($decisionData['text'] ?? ''),
			'decisionType' => (string)($decisionData['decisionType'] ?? ''),
			'decisionDate' => date('c'),
			'isPublished' => 'internal',
			'meeting' => $meetingId,
		];
		if ($decision['decisionType'] === '') {
			$decision['decisionType'] = 'resolution';
		}

		foreach (['outcome', 'legalBasis', 'agendaItem'] as $optional) {
			if (empty($decisionData[$optional]) === false) {
				$decision[$optional] = (string)$decisionData[$optional];
			}
		}

		return $decision;
	}//end decisionFor()

	/**
	 * Ensure a draft Minutes object exists for the Meeting.
	 *
	 * Checks if a Minutes object is linked to the Meeting. If not, creates
	 * a draft Minutes with title "Concept notulen — {meeting.title}",
	 * lifecycle "draft", version 1, and links it to the Meeting.
	 *
	 * @param string $meetingId The Meeting ID
	 *
	 * @return string The slug of the Minutes object (existing or new)
	 *
	 * @psalm-suppress UnusedReturnValue Return preserved for future-callers; current callsites only use
	 *                 the side effect of creating the Minutes record.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-2.1
	 */
	private function ensureDraftMinutes(string $meetingId): string {
		try {
			$existing = $this->existingMinutesSlug(meetingId: $meetingId);
			if ($existing !== null) {
				return $existing;
			}

			return $this->createDraftMinutes(meetingId: $meetingId);
		} catch (Exception $e) {
			$this->logger->error('LiveDecisionService::ensureDraftMinutes failed: ' . $e->getMessage());
			throw $e;
		}//end try
	}//end ensureDraftMinutes()

	/**
	 * The slug of the Minutes already linked to the meeting, or null when there are none.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-minutes-and-decisions-core-t3/tasks.md#task-2.1
	 */
	private function existingMinutesSlug(string $meetingId): ?string {
		// Check if Minutes already exist for this Meeting.
		$params = [
			'_limit' => 999,
			'_offset' => 0,
		];
		$this->objectService->setRegister('decidiq');
		$this->objectService->setSchema('minutes');
		$existingMinutes = $this->objectService->findAll(['filters' => $params]);

		foreach ($existingMinutes as $minutesEntity) {
			$minutes = $minutesEntity->jsonSerialize();
			if ($this->linksMeeting(minutes: $minutes, meetingId: $meetingId) === true) {
				return $minutes['@self']['slug'] ?? $minutes['id'] ?? '';
			}
		}

		return null;
	}//end existingMinutesSlug()

	/**
	 * Whether a Minutes object's Meeting relation names the meeting.
	 *
	 * @param array<string, mixed> $minutes   The Minutes.
	 * @param string               $meetingId The meeting.
	 *
	 * @return bool
	 *
	 * @spec {tag}
	 */
	private function linksMeeting(array $minutes, string $meetingId): bool {
		if (empty($minutes['relations']['Meeting']) === true) {
			return false;
		}

		foreach ($minutes['relations']['Meeting'] as $linkedMeetingId) {
			if ($linkedMeetingId === $meetingId || $linkedMeetingId === ['id' => $meetingId]) {
				return true;
			}
		}

		return false;
	}//end linksMeeting()

	/**
	 * Create draft Minutes for the meeting and return their slug.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return string
	 *
	 * @throws MissingObjectException When the meeting does not exist.
	 *
	 * @spec {tag}
	 */
	private function createDraftMinutes(string $meetingId): string {
		$meetingEntity = $this->objectService->find(id: $meetingId, options: new ObjectFindOptions(register: 'decidiq', schema: 'meeting'));
		$meeting = null;
		if ($meetingEntity !== null) {
			$meeting = $meetingEntity->jsonSerialize();
		}

		if ($meeting === null) {
			throw new MissingObjectException(message: 'Meeting not found.');
		}

		$minutesToCreate = [
			'title' => 'Concept notulen — ' . ($meeting['title'] ?? 'Untitled Meeting'),
			'lifecycle' => 'draft',
			'version' => 1,
			'content' => '',
			'relations' => [
				'Meeting' => [$meetingId],
			],
		];

		$minutesEntity = $this->objectService->saveObject(
			object: $minutesToCreate,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'Minutes'))
		);
		$minutes = $minutesEntity->jsonSerialize();

		$minutesSlug = $minutes['@self']['slug'] ?? $minutes['id'] ?? '';

		$this->logger->info("Draft Minutes created for meeting $meetingId: $minutesSlug");

		return $minutesSlug;
	}//end createDraftMinutes()
}//end class
