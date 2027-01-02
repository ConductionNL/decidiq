<?php

/**
 * Decidiq Voting Round Participation
 *
 * How many of the members a round was opened to have voted, and the manual
 * reminder to the ones who have not. Counts only: no ballot value and no voter
 * is ever returned.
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
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use Closure;
use DateTimeImmutable;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IConfig;
use OCP\L10N\IFactory;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Participation counts of an open round and the chair's reminder to non-voters.
 *
 * @spec openspec/specs/real-time-ballot-distribution/spec.md
 */
class VotingRoundParticipation {

	/**
	 * Constructor for VotingRoundParticipation.
	 *
	 * @param VotingRoundResults     $results   Reads the round and counts its ballots
	 * @param VotingReminderAudience $audience  Resolves the members and the ones who have not voted
	 * @param ObjectServiceInterface $objectService OpenRegister's object service
	 * @param ContainerInterface     $container DI container (lazy-loads OpenRegister's notification service)
	 * @param LoggerInterface        $logger    The logger
	 * @param IFactory               $l10nFactory Translates the reminder into each member's language
	 * @param IConfig                $config    Reads each member's language
	 *
	 * @spec openspec/specs/real-time-ballot-distribution/spec.md
	 */
	public function __construct(
		private readonly VotingRoundResults $results,
		private readonly VotingReminderAudience $audience,
		private readonly ObjectServiceInterface $objectService,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly IFactory $l10nFactory,
		private readonly IConfig $config,
	) {
	}//end __construct()

	/**
	 * The number of invited members and of ballots cast in a round.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return array{invited: int, voted: int}|null The counts, or null when the round does not exist
	 *
	 * @spec openspec/specs/real-time-ballot-distribution/spec.md
	 */
	public function distribution(string $votingRoundId): ?array {
		$round = $this->results->findRound(votingRoundId: $votingRoundId);
		$live  = $this->results->liveCounts(votingRoundId: $votingRoundId);
		if ($round === null || $live === null) {
			return null;
		}

		$invited = count($this->audience->memberUserIds(round: $round));

		return [
			'invited' => $invited,
			'voted'   => $live['cast'],
		];
	}//end distribution()

	/**
	 * Whether a user is one of the members invited to a round.
	 *
	 * @param string $votingRoundId The voting round UUID
	 * @param string $uid           The Nextcloud user id
	 *
	 * @return bool|null True when invited, false when not, null when the round does not exist
	 *
	 * @spec openspec/specs/real-time-ballot-distribution/spec.md
	 */
	public function isInvited(string $votingRoundId, string $uid): ?bool {
		$round = $this->results->findRound(votingRoundId: $votingRoundId);
		if ($round === null) {
			return null;
		}

		return in_array($uid, $this->audience->memberUserIds(round: $round), true);
	}//end isInvited()

	/**
	 * Remind the members who have not voted yet.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return int|null How many members were reminded, or null when the round does not exist
	 *
	 * @spec openspec/specs/real-time-ballot-distribution/spec.md
	 */
	public function remind(string $votingRoundId): ?int {
		$round = $this->results->findRound(votingRoundId: $votingRoundId);
		if ($round === null) {
			return null;
		}

		if ($this->isClosed(round: $round) === true) {
			return 0;
		}

		$pending = $this->audience->pendingUserIds(objectService: $this->objectService, round: $round, roundId: $votingRoundId);
		$sent    = array_sum(array_map($this->reminderSender(votingRoundId: $votingRoundId), $pending));

		$this->logger->info('Decidiq: manual voting reminder sent', ['roundId' => $votingRoundId, 'sent' => $sent, 'pending' => count($pending)]);

		return $sent;
	}//end remind()

	/**
	 * A sender that reminds one member of the round: 1 when the notification went out, 0 (logged) when it failed.
	 *
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return Closure(string): int
	 *
	 * @spec openspec/specs/real-time-ballot-distribution/spec.md
	 */
	private function reminderSender(string $votingRoundId): Closure {
		$notifications = $this->container->get('OpenRegisterNotificationService');

		return function (string $uid) use ($notifications, $votingRoundId): int {
			try {
				$notifications->sendNotification(...$this->notice(votingRoundId: $votingRoundId, uid: $uid), userId: $uid);
				return 1;
			} catch (Throwable $e) {
				$this->logFailure(context: ['roundId' => $votingRoundId, 'uid' => $uid], error: $e);
				return 0;
			}
		};
	}//end reminderSender()

	/**
	 * The notification a reminded member gets, in that member's language.
	 *
	 * @param string $votingRoundId The voting round UUID
	 * @param string $uid           The member
	 *
	 * @return array<string, string> Title, message and deep link
	 *
	 * @spec openspec/specs/real-time-ballot-distribution/spec.md
	 */
	private function notice(string $votingRoundId, string $uid): array {
		$language = $this->config->getUserValue($uid, 'core', 'lang', '');
		$l10n     = $this->l10nFactory->get(AppIdentity::APP_ID, $this->languageOrNull(language: $language));

		return [
			'title'    => $l10n->t('Your vote is still open'),
			'message'  => $l10n->t('A voting round is open and your vote has not been cast yet.'),
			'deepLink' => '/voting-rounds/' . $votingRoundId,
		];
	}//end notice()

	/**
	 * A member's language setting, or null when they have none so the request language applies.
	 *
	 * @param string $language The stored language code, '' when unset
	 *
	 * @return string|null
	 */
	private function languageOrNull(string $language): ?string {
		if ($language === '') {
			return null;
		}

		return $language;
	}//end languageOrNull()

	/**
	 * Log a reminder that could not be sent.
	 *
	 * @param array<string, string> $context The round and the member
	 * @param Throwable             $error   Why it failed
	 *
	 * @return void
	 *
	 * @spec openspec/specs/real-time-ballot-distribution/spec.md
	 */
	private function logFailure(array $context, Throwable $error): void {
		$this->logger->warning('Decidiq: manual voting reminder failed', $context + ['exception' => $error->getMessage()]);
	}//end logFailure()

	/**
	 * Whether the round's closing time has passed; an unreadable value counts as closed.
	 *
	 * @param array<string, mixed> $round The round payload
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/real-time-ballot-distribution/spec.md
	 */
	private function isClosed(array $round): bool {
		$closedAt = (string)($round['closedAt'] ?? '');
		if ($closedAt === '') {
			return false;
		}

		try {
			return (new DateTimeImmutable($closedAt))->getTimestamp() <= time();
		} catch (Throwable) {
			return true;
		}
	}//end isClosed()
}//end class
