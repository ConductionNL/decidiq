<?php

/**
 * Decidiq Motion Submission Service
 *
 * The co-signatories and the budget impact of a motion: asking participants to
 * co-sign, recording who did, and the budget-impact note.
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
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IUserManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Co-signing and budget impact of a motion; built by MotionService.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
 */
class MotionSubmissionService {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface     $container     The DI container (for MotionNotifier).
	 * @param LoggerInterface        $logger        The logger.
	 * @param IUserManager           $userManager   Nextcloud user manager for UID lookup.
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly IUserManager $userManager,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * The MotionNotifier from the container.
	 *
	 * @return MotionNotifier
	 */
	private function getNotifier(): MotionNotifier {
		return $this->container->get(MotionNotifier::class);
	}//end getNotifier()

	/**
	 * Send co-signature request notifications to listed Participants.
	 *
	 * For each participant ID, fetches the Participant object and sends a
	 * Nextcloud notification with the motion title and a deep link.
	 *
	 * @param string $motionId UUID of the Motion
	 * @param array<string> $participantIds Array of Participant UUIDs to notify
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
	 *
	 * @return void
	 */
	public function requestCoSignature(string $motionId, array $participantIds): void {
		$this->objectService->setRegister('decidiq');
		$this->objectService->setSchema('decision');

		$motionData = $this->findMotionData(objectService: $this->objectService, motionId: $motionId);
		$motion = ['id' => $motionId, 'title' => ($motionData['title'] ?? 'Motie'), 'data' => $motionData];

		$this->rememberPendingSigners(motion: $motion, pendingSignerUids: $this->inviteCoSigners(motion: $motion, participantIds: $participantIds));

	}//end requestCoSignature()

	/**
	 * Invite each participant to co-sign; returns the Nextcloud UIDs invited.
	 *
	 * @param array{id: string, title: mixed, data: array<string, mixed>} $motion         The motion
	 * @param array<int, string>                                          $participantIds The participants asked
	 *
	 * @return list<string>
	 */
	private function inviteCoSigners(array $motion, array $participantIds): array {
		$pendingSignerUids = [];
		foreach ($participantIds as $participantId) {
			$uid = $this->inviteCoSigner(motion: $motion, participantId: $participantId);
			if ($uid !== null) {
				$pendingSignerUids[] = $uid;
			}
		}

		return $pendingSignerUids;
	}//end inviteCoSigners()

	/**
	 * Invite one participant to co-sign. The participant counts as invited once
	 * their account is known, even when the notification itself fails.
	 *
	 * @param array{id: string, title: mixed, data: array<string, mixed>} $motion        The motion
	 * @param mixed                                                       $participantId The participant asked (a non-string is logged and skipped)
	 *
	 * @return string|null The participant's Nextcloud UID, or null when unknown
	 */
	private function inviteCoSigner(array $motion, $participantId): ?string {
		$uid = null;
		try {
			$uid = $this->coSignerUid(objectService: $this->objectService, participantId: $participantId);
			if ($uid !== null) {
				$this->notifyCoSigner(motion: $motion, uid: $uid);
			}
		} catch (Throwable $e) {
			$this->logger->warning(
				"Decidiq: Could not send co-sign request to participant $participantId: {$e->getMessage()}"
			);
		}

		return $uid;
	}//end inviteCoSigner()

	/**
	 * Notify a co-signer of the request.
	 *
	 * @param array{id: string, title: mixed, data: array<string, mixed>} $motion The motion
	 * @param string                                                      $uid    The co-signer's Nextcloud UID
	 *
	 * @return void
	 */
	private function notifyCoSigner(array $motion, string $uid): void {
		$this->getNotifier()->notify(
			userId: $uid,
			motionId: $motion['id'],
			message: [
				'subject'    => 'co_sign_request',
				'parameters' => ['motionTitle' => $motion['title'], 'motionId' => $motion['id']],
				'failureLog' => "Decidiq: Could not send co-sign notification to $uid: ",
			]
		);
	}//end notifyCoSigner()

	/**
	 * Persist the set of invited Nextcloud UIDs so coSignConfirm can verify
	 * authorization.
	 *
	 * @param array{id: string, title: mixed, data: array<string, mixed>} $motion            The motion
	 * @param list<string>                                                $pendingSignerUids The UIDs just invited
	 *
	 * @return void
	 */
	private function rememberPendingSigners(array $motion, array $pendingSignerUids): void {
		if ($pendingSignerUids === []) {
			return;
		}

		$existing = array_unique(array_merge(($motion['data']['pendingCoSignerUids'] ?? []), $pendingSignerUids));
		$this->objectService->setRegister('decidiq');
		$this->objectService->setSchema('decision');
		$this->objectService->saveObject(
			object: array_merge($motion['data'], ['pendingCoSignerUids' => array_values($existing)]),
			options: (new RegisterOptions())->save(schema: 'decision', uuid: $motion['id'])
		);
	}//end rememberPendingSigners()

	/**
	 * Resolve the Nextcloud UID of a participant invited to co-sign.
	 *
	 * Prefers the stored nextcloudUserId and falls back to an email lookup,
	 * which only resolves when it matches exactly one account.
	 *
	 * @param object $objectService The OpenRegister ObjectService
	 * @param string $participantId UUID of the Participant
	 *
	 * @return string|null The Nextcloud UID, or null when it cannot be resolved.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
	 */
	private function coSignerUid(object $objectService, string $participantId): ?string {
		$objectService->setRegister('decidiq');
		$objectService->setSchema('participant');
		$participant = $objectService->find($participantId);
		if ($participant === null) {
			return null;
		}

		$participantData = $participant->getObject();
		$nextcloudUserId = ($participantData['nextcloudUserId'] ?? null);
		if ($nextcloudUserId !== null) {
			return (string)$nextcloudUserId;
		}

		return $this->uidByEmail(email: ($participantData['email'] ?? null));
	}//end coSignerUid()

	/**
	 * The uid of the one Nextcloud user with the email address.
	 *
	 * @param mixed $email The participant's email, when it has one.
	 *
	 * @return string|null The uid, or null when there is no email or not exactly one user.
	 */
	private function uidByEmail(mixed $email): ?string {
		if ($email === null) {
			return null;
		}

		$users = $this->userManager->getByEmail($email);
		if (count($users) !== 1) {
			return null;
		}

		return $users[0]->getUID();
	}//end uidByEmail()

	/**
	 * Append a co-signer display name to a Motion's coSigners array.
	 *
	 * Idempotent: if the name is already present, no duplicate is added.
	 * Saves the updated Motion via ObjectService.
	 *
	 * @param string $motionId UUID of the Motion
	 * @param string $coSignerName Display name of the confirming co-signer
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
	 *
	 * @return void
	 */
	public function addCoSigner(string $motionId, string $coSignerName): void {
		$objectService = $this->objectService;
		$objectService->setRegister('decidiq');
		$objectService->setSchema('decision');

		$motionData = $this->findMotionData(objectService: $objectService, motionId: $motionId);
		$coSigners = $motionData['coSigners'] ?? [];

		if (in_array($coSignerName, $coSigners, true) === false) {
			$coSigners[] = $coSignerName;
			$objectService->saveObject(
				object: array_merge($motionData, ['coSigners' => $coSigners]),
				options: (new RegisterOptions())->save(schema: 'decision', uuid: $motionId)
			);
		}

	}//end addCoSigner()

	/**
	 * Check whether a Nextcloud user was invited to co-sign a Motion.
	 *
	 * Returns true when the user's UID appears in the motion's pendingCoSignerUids list.
	 *
	 * @param string $motionId UUID of the Motion
	 * @param string $nextcloudUid The Nextcloud user ID to verify
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
	 *
	 * @return bool True when the user was invited
	 */
	public function isPendingCoSigner(string $motionId, string $nextcloudUid): bool {
		$objectService = $this->objectService;
		$objectService->setRegister('decidiq');
		$objectService->setSchema('decision');

		$motionObject = $objectService->find($motionId);
		if ($motionObject === null) {
			return false;
		}

		$motionData = $motionObject->getObject();
		if (($motionData['decisionType'] ?? null) !== 'motion') {
			return false;
		}

		return in_array($nextcloudUid, $motionData['pendingCoSignerUids'] ?? [], true);
	}//end isPendingCoSigner()

	/**
	 * Create or update a structured "Budget impact" note on a Motion.
	 *
	 * Stores budget line reference, amount delta, and rationale as a JSON
	 * body in a note with title "Budget impact" using the OpenRegister
	 * built-in notes mechanism.
	 *
	 * @param string $motionId UUID of the Motion
	 * @param string $budgetLine Budget line reference (e.g. "Programma 4 - Jeugdzorg")
	 * @param float $amountDelta Amount change in EUR (positive = increase, negative = decrease)
	 * @param string $rationale Policy rationale for the budget change
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-1.1
	 *
	 * @return void
	 */
	public function saveBudgetImpact(string $motionId, string $budgetLine, float $amountDelta, string $rationale): void {
		$objectService = $this->objectService;
		$objectService->setRegister('decidiq');
		$objectService->setSchema('decision');

		$motionData = $this->findMotionData(objectService: $objectService, motionId: $motionId);
		$notes = $motionData['notes'] ?? [];

		$budgetPayload = json_encode(
			[
				'budgetLine' => $budgetLine,
				'amountDelta' => $amountDelta,
				'rationale' => $rationale,
			]
		);
		if ($budgetPayload === false) {
			throw new RuntimeException('JSON encoding of budget impact failed: ' . json_last_error_msg());
		}

		$budgetNote = [
			'title' => 'Budget impact',
			'body' => $budgetPayload,
		];

		// Replace existing budget impact note or append.
		$updated = false;
		foreach ($notes as &$note) {
			if (($note['title'] ?? '') === 'Budget impact') {
				$note = $budgetNote;
				$updated = true;
				break;
			}
		}

		unset($note);

		if ($updated === false) {
			$notes[] = $budgetNote;
		}

		$objectService->saveObject(
			object: array_merge($motionData, ['notes' => $notes]),
			options: (new RegisterOptions())->save(schema: 'decision', uuid: $motionId)
		);

	}//end saveBudgetImpact()

	/**
	 * Load a motion decision by id, refusing anything that is not one.
	 *
	 * ADR-005 folded the `motion` schema into `decision`, so a lookup by id no
	 * longer proves the object is a motion — the `decisionType` discriminator
	 * does. A miss raises the same RuntimeException the schema-scoped lookup
	 * used to raise, which the controllers map to 404.
	 *
	 * @param object $objectService The OpenRegister ObjectService, already scoped to the decision schema
	 * @param string $motionId UUID of the motion decision
	 *
	 * @throws RuntimeException When no motion decision carries that id
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return array<string, mixed> The serialized motion decision
	 */
	private function findMotionData(object $objectService, string $motionId): array {
		$motionObject = $objectService->find($motionId);
		$motionData = [];
		if ($motionObject !== null) {
			$motionData = $motionObject->getObject();
		}

		if ($motionObject === null
			|| ($motionData['decisionType'] ?? null) !== 'motion'
		) {
			throw new RuntimeException('Motion not found.');
		}

		return $motionData;
	}//end findMotionData()
}//end class
