<?php

/**
 * Decidiq Mail Vote Reply Processor
 *
 * Turns the `_mail` metadata entries on a VotingRound into cast votes,
 * re-prompts, or abandonments.
 *
 * Extracted from MailReplyHandler: the background job decides WHEN to look for
 * replies, this decides WHAT a reply means. Each entry is evaluated in
 * isolation and returns either its mutated form or null when it is untouched,
 * so the loop that persists the round never has to reason about a reference
 * into the array it is iterating.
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
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-3.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTime;
use OCA\Decidiq\Kernel\Contracts\MailVoteReplyProcessorInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\Notification\IManager;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Processes email vote replies held in VotingRound `_mail` metadata.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-3.2
 *
 * @psalm-api Reached through MailVoteReplyProcessorInterface, so psalm sees no caller of its public methods.
 */
class MailVoteReplyProcessor implements MailVoteReplyProcessorInterface {

	/**
	 * Recognised vote keywords mapped to canonical values.
	 *
	 * @var array<string, string>
	 */
	private const VOTE_KEYWORDS = [
		'voor' => 'for',
		'for' => 'for',
		'tegen' => 'against',
		'against' => 'against',
		'onthouding' => 'abstain',
		'abstain' => 'abstain',
		'abstention' => 'abstain',
	];

	/**
	 * Maximum unrecognised reply attempts before email voting is abandoned.
	 *
	 * @var int
	 */
	private const MAX_RETRIES = 3;

	/**
	 * Constructor.
	 *
	 * @param VotingService $votingService The voting service that casts the vote
	 * @param MailVoteSigner $signer Verifies the HMAC on each _mail entry
	 * @param ContainerInterface $container The DI container (lazy-loads OpenRegister services)
	 * @param LoggerInterface $logger The logger
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-3.2
	 */
	public function __construct(
		private readonly VotingService $votingService,
		private readonly MailVoteSigner $signer,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Process the mail reply metadata on a single VotingRound.
	 *
	 * Persists the round only when at least one entry actually changed.
	 *
	 * @param object $objectService The OpenRegister ObjectService
	 * @param array<string,mixed> $round The VotingRound object
	 * @param string $roundId The VotingRound UUID
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-3.2
	 */
	#[Override]
	public function processRound(object $objectService, array $round, string $roundId): void {
		$entries = ($round['_mail'] ?? []);
		if (empty($entries) === true) {
			return;
		}

		$dirty = false;
		foreach ($entries as $index => $entry) {
			$updated = $this->processEntry(
				objectService: $objectService,
				entry: $entry,
				round: $round,
				roundId: $roundId
			);

			if ($updated === null) {
				continue;
			}

			$entries[$index] = $updated;
			$dirty = true;
		}

		if ($dirty === false) {
			return;
		}

		// Persist mutations: write the updated _mail metadata back to OpenRegister.
		$round['_mail'] = $entries;
		$objectService->saveObject(
			object: $round,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'voting-round'))
		);

	}//end processRound()

	/**
	 * Parse the first non-empty line of an email reply for a vote keyword.
	 *
	 * Returns the canonical vote value (for/against/abstain) or null if unrecognised.
	 *
	 * @param string $body The email reply body
	 *
	 * @return string|null The canonical vote value or null
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-3.2
	 */
	#[Override]
	public function parseVoteKeyword(string $body): ?string {
		$lines = explode("\n", $body);
		foreach ($lines as $line) {
			$line = trim($line);
			if ($line === '') {
				continue;
			}

			$normalised = strtolower($line);
			if (isset(self::VOTE_KEYWORDS[$normalised]) === true) {
				return self::VOTE_KEYWORDS[$normalised];
			}

			// First non-empty line is not recognised.
			return null;
		}

		return null;
	}//end parseVoteKeyword()

	/**
	 * Evaluate a single _mail entry.
	 *
	 * @param object $objectService The OpenRegister ObjectService
	 * @param array<string,mixed> $entry The _mail entry
	 * @param array<string,mixed> $round The VotingRound object
	 * @param string $roundId The VotingRound UUID
	 *
	 * @return array<string,mixed>|null The mutated entry, or null when it is unchanged
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-3.2
	 */
	private function processEntry(object $objectService, array $entry, array $round, string $roundId): ?array {
		$participantId = $this->authenticParticipantId(entry: $entry, roundId: $roundId);
		if ($participantId === '') {
			return null;
		}

		$participant = $this->findParticipant(
			objectService: $objectService,
			participantId: $participantId,
			roundId: $roundId
		);

		if ($participant === null) {
			return null;
		}

		if ((bool)($round['isSecret'] ?? false) === true) {
			return $this->rejectSecretBallot(entry: $entry, participantId: $participantId, roundId: $roundId);
		}

		return $this->answer(entry: $entry, participant: $participant, participantId: $participantId, roundId: $roundId);

	}//end processEntry()

	/**
	 * The participant of a pending mail entry whose reply is authentic, or '' otherwise.
	 *
	 * @param array<string,mixed> $entry   The _mail entry
	 * @param string              $roundId The VotingRound UUID
	 *
	 * @return string
	 */
	private function authenticParticipantId(array $entry, string $roundId): string {
		$participantId = $this->pendingParticipantId(entry: $entry);
		if ($participantId === '' || $this->isAuthentic(entry: $entry, roundId: $roundId, participantId: $participantId) === false) {
			return '';
		}

		return $participantId;
	}//end authenticParticipantId()

	/**
	 * Answer a mail reply of a participant: cast the vote it names, or tell them it was not understood.
	 *
	 * @param array<string,mixed> $entry       The _mail entry
	 * @param array<string,mixed> $participant   The participant object
	 * @param string              $participantId The participant UUID
	 * @param string              $roundId       The VotingRound UUID
	 *
	 * @return array<string,mixed>|null The mutated entry, or null when it is unchanged
	 */
	private function answer(array $entry, array $participant, string $participantId, string $roundId): ?array {
		$notifyUid = $this->resolveNotifyUid(participant: $participant, participantId: $participantId);
		$keyword = $this->parseVoteKeyword(body: (string)($entry['replyBody'] ?? ''));

		if ($keyword === null) {
			return $this->handleUnrecognised(entry: $entry, notifyUid: $notifyUid, roundId: $roundId);
		}

		return $this->castVote(
			entry: $entry,
			vote: ['keyword' => $keyword, 'participantId' => $participantId, 'roundId' => $roundId, 'notifyUid' => $notifyUid]
		);

	}//end answer()

	/**
	 * The participant of a mail entry that still awaits processing, or ''
	 * when it was processed already or names no participant.
	 *
	 * @param array<string,mixed> $entry The _mail entry
	 *
	 * @return string
	 */
	private function pendingParticipantId(array $entry): string {
		$participantId = ($entry['participantId'] ?? null);
		if ((bool)($entry['processed'] ?? false) === true || $participantId === null) {
			return '';
		}

		return $participantId;
	}//end pendingParticipantId()

	/**
	 * Reject any _mail entry that lacks a valid HMAC signature.
	 *
	 * An entry without a signature was not written by the trusted ingestion path —
	 * it may have been injected directly into OpenRegister by a user with write
	 * access to the VotingRound object (OWASP A08:2021 / issue #299).
	 *
	 * @param array<string,mixed> $entry The _mail entry
	 * @param string $roundId The VotingRound UUID
	 * @param string $participantId The participant UUID (for the audit log)
	 *
	 * @return bool True when the entry carries a valid signature
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-3.2
	 */
	private function isAuthentic(array $entry, string $roundId, string $participantId): bool {
		if ($this->signer->verify(entry: $entry, roundId: $roundId) === true) {
			return true;
		}

		$this->logger->warning(
			'Decidiq: MailReplyHandler — _mail entry rejected: missing or invalid HMAC signature',
			[
				'participantId' => $participantId,
				'votingRoundId' => $roundId,
			]
		);

		return false;
	}//end isAuthentic()

	/**
	 * Validate that a participantId from _mail metadata refers to a real Participant.
	 *
	 * Prevents manipulated metadata from casting votes on behalf of arbitrary or
	 * non-existent participants (OWASP A07:2021).
	 *
	 * @param object $objectService The OpenRegister ObjectService
	 * @param string $participantId The participant UUID
	 * @param string $roundId The VotingRound UUID (for the audit log)
	 *
	 * @return array<string,mixed>|null The participant record, or null when unknown
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-3.2
	 */
	private function findParticipant(object $objectService, string $participantId, string $roundId): ?array {
		$entity = $objectService->find(id: $participantId, options: new ObjectFindOptions(register: 'decidiq', schema: 'participant'));
		if ($entity !== null) {
			return $entity->jsonSerialize();
		}

		$this->logger->warning(
			'Decidiq: MailReplyHandler — unknown participantId in _mail metadata, skipping',
			[
				'participantId' => $participantId,
				'votingRoundId' => $roundId,
			]
		);

		return null;
	}//end findParticipant()

	/**
	 * Refuse an email vote on a secret round.
	 *
	 * Email does not provide ballot secrecy: a reply is visible in transit logs
	 * and to the mail server operator, so counting it as a secret ballot would
	 * undermine the anonymity guarantee (issue #299, item 4 of suggested fix).
	 *
	 * @param array<string,mixed> $entry The _mail entry
	 * @param string $participantId The participant UUID
	 * @param string $roundId The VotingRound UUID
	 *
	 * @return array<string,mixed> The entry marked as rejected
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-3.2
	 */
	private function rejectSecretBallot(array $entry, string $participantId, string $roundId): array {
		$this->logger->warning(
			'Decidiq: MailReplyHandler — email vote rejected: round is a secret ballot',
			[
				'participantId' => $participantId,
				'votingRoundId' => $roundId,
			]
		);

		$entry['processed'] = true;
		$entry['abandoned'] = true;
		$entry['rejectReason'] = 'secret-ballot';

		return $entry;
	}//end rejectSecretBallot()

	/**
	 * Cast the vote a recognised reply asked for.
	 *
	 * @param array<string,mixed> $entry The _mail entry
	 * @param array<string,mixed> $vote  The `keyword` (vote value), `participantId`, `roundId` and `notifyUid` (or null)
	 *
	 * @return array<string,mixed>|null The entry marked processed, or null when the cast failed
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-3.2
	 */
	private function castVote(array $entry, array $vote): ?array {
		['keyword' => $keyword, 'participantId' => $participantId, 'roundId' => $roundId, 'notifyUid' => $notifyUid] = $vote;
		try {
			$this->votingService->castVote(
				cast: new VoteCast(votingRoundId: $roundId, participantId: $participantId, value: $keyword)
			);
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: email vote cast failed', ['error' => $e->getMessage()]);
			return null;
		}

		$this->notify(
			notifyUid: $notifyUid,
			notice: [
				'subject'        => 'email_vote_confirmed',
				'parameters'     => ['value' => $keyword, 'votingRoundId' => $roundId],
				'failureMessage' => 'Decidiq: vote confirmation notification failed',
			]
		);

		$entry['processed'] = true;
		$this->logger->info('Decidiq: email vote processed', ['participant' => $participantId]);

		return $entry;
	}//end castVote()

	/**
	 * Re-prompt on an unrecognised reply, or abandon after MAX_RETRIES attempts.
	 *
	 * @param array<string,mixed> $entry The _mail entry
	 * @param string|null $notifyUid The Nextcloud UID to prompt, when resolvable
	 * @param string $roundId The VotingRound UUID
	 *
	 * @return array<string,mixed> The entry with its retry state advanced
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-3.2
	 */
	private function handleUnrecognised(array $entry, ?string $notifyUid, string $roundId): array {
		$retries = ((int)($entry['retries'] ?? 0) + 1);

		if ($retries >= self::MAX_RETRIES) {
			$entry['processed'] = true;
			$entry['abandoned'] = true;

			$this->notify(
				notifyUid: $notifyUid,
				notice: [
					'subject'        => 'email_vote_abandoned',
					'parameters'     => ['votingRoundId' => $roundId],
					'failureMessage' => 'Decidiq: abandoned vote notification failed',
				]
			);

			return $entry;
		}

		$entry['retries'] = $retries;

		$this->notify(
			notifyUid: $notifyUid,
			notice: [
				'subject'        => 'email_vote_reprompt',
				'parameters'     => ['votingRoundId' => $roundId, 'attempt' => $retries],
				'failureMessage' => 'Decidiq: reprompt notification failed',
			]
		);

		return $entry;
	}//end handleUnrecognised()

	/**
	 * Resolve the Nextcloud UID to notify for a participant.
	 *
	 * The participant UUID is not a valid Nextcloud userId. Prefers the stored
	 * nextcloudUserId and falls back to an unambiguous email lookup.
	 *
	 * @param array<string,mixed> $participant The participant record
	 * @param string $participantId The participant UUID (for the audit log)
	 *
	 * @return string|null The Nextcloud UID, or null when unresolvable
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-3.2
	 */
	private function resolveNotifyUid(array $participant, string $participantId): ?string {
		$notifyUid = ($participant['nextcloudUserId'] ?? null);
		if ($notifyUid !== null) {
			return (string)$notifyUid;
		}

		$email = ($participant['email'] ?? null);
		if ($email === null) {
			return null;
		}

		return $this->uidByEmail(email: (string)$email, participantId: $participantId);
	}//end resolveNotifyUid()

	/**
	 * The Nextcloud UID of the one user with this email address; null when none or several match, or the lookup fails.
	 *
	 * @param string $email         The participant's email address.
	 * @param string $participantId The participant, for the log line.
	 *
	 * @return string|null
	 */
	private function uidByEmail(string $email, string $participantId): ?string {
		try {
			$userManager = $this->container->get(\OCP\IUserManager::class);
			$users = $userManager->getByEmail($email);
			if (count($users) === 1) {
				return $users[0]->getUID();
			}
		} catch (Throwable) {
			$this->logger->warning(
				'Decidiq: could not resolve Nextcloud UID for participant',
				['participantId' => $participantId]
			);
		}

		return null;
	}//end uidByEmail()

	/**
	 * Send one voting-round notification, swallowing delivery failures.
	 *
	 * @param string|null          $notifyUid The Nextcloud UID, or null to skip
	 * @param array<string,mixed>  $notice    The `subject` key, its `parameters` (with `votingRoundId`) and the `failureMessage`
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-3.2
	 */
	private function notify(?string $notifyUid, array $notice): void {
		if ($notifyUid === null) {
			return;
		}

		['subject' => $subject, 'parameters' => $parameters, 'failureMessage' => $failureMessage] = $notice;
		$roundId = $parameters['votingRoundId'];

		try {
			// OpenRegister's NotificationService has no generic createNotification();
			// the decidiq Notifier renders these subjects, so go through the
			// Nextcloud notification manager directly.
			$manager      = $this->container->get(IManager::class);
			$notification = $manager->createNotification();
			$notification->setApp('decidiq')
				->setUser($notifyUid)
				->setDateTime(new DateTime())
				->setObject('voting-round', $roundId)
				->setSubject($subject, $parameters);
			$manager->notify($notification);
		} catch (Throwable $e) {
			$this->logger->warning($failureMessage, ['error' => $e->getMessage()]);
		}

	}//end notify()
}//end class
