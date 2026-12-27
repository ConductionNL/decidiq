<?php

/**
 * Decidiq Motion Forwarding Service
 *
 * Forwards a motion to another governance body: copies it into the target
 * body, cross-links both copies with an audit note, and notifies when the
 * instance requires approval for forwarding.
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
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-3
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Decidiq\Activity\DecidiqProvider;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IAppConfig;
use OCP\IUserManager;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * The forward-a-motion path, extracted from MotionService.
 *
 * MotionService::forwardMotion() was a 110-line method that read the
 * forwarding configuration, authorised the actor, copied the motion, wrote
 * two audit notes and conditionally notified — five concerns in one body.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-3
 *
 * @psalm-api Built by Nextcloud's container for a routes.php controller, which psalm cannot see.
 */
class MotionForwardingService {
	/**
	 * Constructor for the MotionForwardingService.
	 *
	 * @param ContainerInterface $container The DI container (for ObjectService / IAppConfig / MotionNotifier)
	 * @param IUserManager $userManager Nextcloud user manager for UID lookup
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IUserManager $userManager,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Forward a motion to another governance body.
	 *
	 * @param string $motionId The motion UUID to forward
	 * @param string $targetBodyId The target governance body UUID
	 * @param string $actorId The Nextcloud user ID of the person forwarding
	 * @param string $justification The reason for forwarding
	 *
	 * @return array<string,mixed> The created forwarded Motion object
	 *
	 * @throws RuntimeException When the actor or the motion is not found
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-3
	 */
	public function forward(string $motionId, string $targetBodyId, string $actorId, string $justification): array {
		$appConfig = $this->container->get(IAppConfig::class);

		// Who may forward is decided before this call, on the backend:
		// MotionController::forward() checks the actor's role in the motion's
		// governance body against `motion_forwarding_roles` (REQ-MFC-003).
		// Here the actor only has to be a real account.
		if ($this->userManager->get($actorId) === null) {
			throw new RuntimeException('The person forwarding the motion was not found.');
		}

		$sourceMotionData = $this->sourceMotion(motionId: $motionId);

		$forwardedMotion = $this->buildForwardedMotion(
			sourceMotionData: $sourceMotionData,
			forwarding: ['motionId' => $motionId, 'targetBodyId' => $targetBodyId, 'actorId' => $actorId, 'justification' => $justification]
		);
		$created         = $this->saveForwarded(forwardedMotion: $forwardedMotion);

		$sourceMotionData = $this->noteForwarding(
			sourceMotionData: $sourceMotionData,
			forwarded: ['motionId' => $motionId, 'targetBodyId' => $targetBodyId, 'forwardedMotionId' => ($created['id'] ?? $created['uuid'] ?? null)]
		);

		$this->notifyIfApprovalRequired(
			appConfig: $appConfig,
			notice: [
				'actorId'           => $actorId,
				'forwardedMotionId' => (string)($created['id'] ?? $created['uuid'] ?? ''),
				'targetBodyId'      => $targetBodyId,
				'title'             => (string)($sourceMotionData['title'] ?? ''),
			]
		);

		$this->publishForwarded(
			title: (string)($sourceMotionData['title'] ?? ''),
			targetBodyId: $targetBodyId,
			forwardedMotionId: (string)($created['id'] ?? $created['uuid'] ?? '')
		);

		return $created;
	}//end forward()

	/**
	 * Log "Motie doorgestuurd naar [body name]" in the activity feed.
	 *
	 * The entry names the target body and links to the forwarded motion. A
	 * failure to read the body or publish the entry never undoes the forward.
	 *
	 * @param string $title             The motion's title.
	 * @param string $targetBodyId      The governance body it went to.
	 * @param string $forwardedMotionId The forwarded copy's id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
	 */
	private function publishForwarded(string $title, string $targetBodyId, string $forwardedMotionId): void {
		try {
			$this->container->get(ActivityPublisherService::class)->publishGovernanceEvent(
				activity: [
					'subject'    => DecidiqProvider::SUBJECT_MOTION_FORWARDED,
					'title'      => $title,
					'status'     => $this->bodyName(bodyId: $targetBodyId),
					'objectType' => 'decision',
					'objectUuid' => $forwardedMotionId,
					'segment'    => 'motions',
				]
			);
		} catch (Throwable) {
			// The activity feed is a record of the forward, not part of it.
			return;
		}

	}//end publishForwarded()

	/**
	 * A governance body's name, or its id when it cannot be read.
	 *
	 * @param string $bodyId The governance body's id.
	 *
	 * @return string The name to show.
	 */
	private function bodyName(string $bodyId): string {
		try {
			$this->objectService->setRegister('decidiq');
			$this->objectService->setSchema('governance-body');
			$body = $this->objectService->find($bodyId);
		} catch (Throwable) {
			return $bodyId;
		}

		$name = '';
		if ($body !== null) {
			$name = trim((string)($body->getObject()['name'] ?? ''));
		}

		if ($name === '') {
			return $bodyId;
		}

		return $name;

	}//end bodyName()

	/**
	 * The source motion's data.
	 *
	 * ADR-005: motions are `decision` objects discriminated by decisionType=motion.
	 *
	 * @param string $motionId The motion UUID.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When there is no such motion.
	 */
	private function sourceMotion(string $motionId): array {
		$this->objectService->setRegister('decidiq');
		$this->objectService->setSchema('decision');
		$sourceMotionObject = $this->objectService->find($motionId);
		$sourceMotionData   = [];
		if ($sourceMotionObject !== null) {
			$sourceMotionData = $sourceMotionObject->getObject();
		}

		if ($sourceMotionObject === null || ($sourceMotionData['decisionType'] ?? null) !== 'motion') {
			throw new RuntimeException('Motion not found.');
		}

		return $sourceMotionData;
	}//end sourceMotion()

	/**
	 * Save the forwarded motion and return it as an array.
	 *
	 * Under ADR-084 saveObject() hands back an ObjectEntityInterface, and
	 * the caller reads the created motion as an array, so it is normalised here.
	 *
	 * @param array<string, mixed> $forwardedMotion The new motion.
	 *
	 * @return array<string, mixed>
	 */
	private function saveForwarded(array $forwardedMotion): array {
		$this->objectService->setRegister('decidiq');
		$this->objectService->setSchema('decision');

		return $this->objectService->saveObject(
			object: $forwardedMotion,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'decision'))
		)->jsonSerialize();
	}//end saveForwarded()

	/**
	 * Notify when forwarding requires approval.
	 *
	 * Stored as a string by SettingsService; reading it as a bool would
	 * conflict with the stored type.
	 *
	 * @param IAppConfig                                                                        $appConfig The app config.
	 * @param array{actorId: string, forwardedMotionId: string, targetBodyId: string, title: string} $notice    What to announce.
	 *
	 * @return void
	 */
	private function notifyIfApprovalRequired(IAppConfig $appConfig, array $notice): void {
		$requiresApproval = $appConfig->getValueString(AppIdentity::APP_ID, 'motion_forwarding_requires_approval', 'false');
		if (in_array(strtolower(trim($requiresApproval)), ['true', '1'], true) === false) {
			return;
		}

		$this->notifyApprovalRequired(
			actorId: $notice['actorId'],
			forwardedMotionId: $notice['forwardedMotionId'],
			targetBodyId: $notice['targetBodyId'],
			title: $notice['title']
		);
	}//end notifyIfApprovalRequired()

	/**
	 * Build the copy of the motion that lands in the target body.
	 *
	 * @param array<string,mixed>  $sourceMotionData The source motion object
	 * @param array<string,string> $forwarding       The source motion UUID (`motionId`), the target body
	 *                                               (`targetBodyId`), who forwards it (`actorId`) and why
	 *                                               (`justification`).
	 *
	 * @return array<string,mixed> The forwarded motion payload.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-3
	 */
	private function buildForwardedMotion(array $sourceMotionData, array $forwarding): array {
		return array_merge(
			// ADR-005: the copy is a `decision`; `decisionType` carries the
			// motion identity the retired schema used to carry. It is `required`
			// on the Decision schema and defaults to `meeting-outcome`, so
			// omitting it would silently mistype every forwarded motion.
			['decisionType' => 'motion'],
			self::copiedMotionFields(sourceMotionData: $sourceMotionData),
			[
				// ADR-005: `submitted` is the retired Motion vocabulary and is
				// outside the Decision.lifecycle enum, so this write was refused
				// outright. The forwarded copy HAS been submitted to the receiving
				// body, which is exactly what this schema calls `proposed`.
				'lifecycle'   => 'proposed',
				'submittedAt' => $this->nowIso(),
				'relations'   => [
					['register' => 'decidiq', 'schema' => 'governance-body', 'id' => $forwarding['targetBodyId']],
					['register' => 'decidiq', 'schema' => 'decision', 'id' => $forwarding['motionId']],
				],
				'notes'       => [$this->forwardingNote(forwarding: $forwarding)],
			]
		);

	}//end buildForwardedMotion()

	/**
	 * The fields the forwarded copy takes over from the source motion.
	 *
	 * @param array<string,mixed> $sourceMotionData The source motion object.
	 *
	 * @return array<string,mixed> Title, text, motion type, proposer and co-signers.
	 */
	private static function copiedMotionFields(array $sourceMotionData): array {
		return [
			'title'      => $sourceMotionData['title'] ?? '',
			'text'       => $sourceMotionData['text'] ?? '',
			'motionType' => $sourceMotionData['motionType'] ?? 'motion',
			'proposer'   => $sourceMotionData['proposer'] ?? '',
			'coSigners'  => $sourceMotionData['coSigners'] ?? [],
		];

	}//end copiedMotionFields()

	/**
	 * The note on the forwarded copy that records where it came from.
	 *
	 * @param array<string,string> $forwarding The forwarding (see buildForwardedMotion()).
	 *
	 * @return array{title: string, body: string|false} The note.
	 */
	private function forwardingNote(array $forwarding): array {
		return [
			'title' => 'Doorgestuurd van',
			'body'  => json_encode(
				[
					'sourceMotionId' => $forwarding['motionId'],
					'targetBodyId'   => $forwarding['targetBodyId'],
					'forwardedBy'    => $forwarding['actorId'],
					'justification'  => $forwarding['justification'],
					'forwardedAt'    => $this->nowIso(),
				]
			),
		];

	}//end forwardingNote()

	/**
	 * Append the "forwarded to" audit note to the source motion and persist it.
	 *
	 * @param array<string,mixed> $sourceMotionData The source motion object
	 * @param array<string,mixed> $forwarded         The source `motionId`, the `targetBodyId` and the `forwardedMotionId` of the created copy
	 *
	 * @return array<string,mixed> The source motion with the note appended.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-3
	 */
	private function noteForwarding(array $sourceMotionData, array $forwarded): array {
		$objectService     = $this->objectService;
		$motionId          = $forwarded['motionId'];
		$targetBodyId      = $forwarded['targetBodyId'];
		$forwardedMotionId = $forwarded['forwardedMotionId'];
		$sourceMotionData['notes'] = ($sourceMotionData['notes'] ?? []);
		$sourceMotionData['notes'][] = [
			'title' => 'Doorgestuurd naar',
			'body' => json_encode(
				[
					'targetBodyId' => $targetBodyId,
					'forwardedMotionId' => $forwardedMotionId,
					'forwardedAt' => $this->nowIso(),
				]
			),
		];

		$objectService->setRegister('decidiq');
		$objectService->setSchema('decision');
		$objectService->saveObject(
			object: $sourceMotionData,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: 'decidiq', schema: 'decision'),
				uuid: $motionId
			)
		);

		return $sourceMotionData;
	}//end noteForwarding()

	/**
	 * Notify the actor that the forwarded motion awaits approval.
	 *
	 * @param string $actorId The Nextcloud user ID of the person forwarding
	 * @param string $forwardedMotionId The UUID of the created copy
	 * @param string $targetBodyId The target governance body UUID
	 * @param string $title The motion title
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-3
	 */
	private function notifyApprovalRequired(
		string $actorId,
		string $forwardedMotionId,
		string $targetBodyId,
		string $title,
	): void {
		$this->container->get(MotionNotifier::class)->notify(
			userId: $actorId,
			motionId: $forwardedMotionId,
			message: [
				'subject'    => 'motion_forwarded_approval',
				'parameters' => ['title' => $title, 'body' => $targetBodyId],
				'failureLog' => 'Decidiq: notification send failed: ',
			]
		);

	}//end notifyApprovalRequired()

	/**
	 * Current timestamp in ISO 8601 (ATOM) form.
	 *
	 * @return string The formatted timestamp.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-3
	 */
	private function nowIso(): string {
		return (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
	}//end nowIso()
}//end class
