<?php

/**
 * Decidiq Proxy Delegation Service
 *
 * Grant and revoke a proxy (volmacht) on a VotingRound.
 *
 * Extracted from VotingService: delegation is about WHO may vote, not about how
 * a ballot is counted, and it is the only voting concern that writes structured
 * notes onto the round and notifies a delegate. Keeping it here leaves
 * VotingService with the ballot lifecycle alone.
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
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTime;
use InvalidArgumentException;
use OCA\Decidiq\Kernel\Contracts\ProxyDelegationServiceInterface;
use OCA\Decidiq\Support\RegisterOptions;
use OCA\Decidiq\Support\TranslatesParameterisedText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IUserManager;
use OCP\Notification\IManager;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Proxy (volmacht) delegation on a VotingRound.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2.1
 *
 * @psalm-api Reached through ProxyDelegationServiceInterface, so psalm sees no caller of its public methods.
 */
class ProxyDelegationService implements ProxyDelegationServiceInterface {
	use TranslatesParameterisedText;

	/**
	 * Participant roles that may never receive a proxy.
	 *
	 * @var string[]
	 */
	private const NON_VOTING_ROLES = ['observer', 'guest'];

	/**
	 * App config key holding how many proxies one holder may hold.
	 *
	 * @var string
	 */
	public const MAX_PROXIES_CONFIG_KEY = 'max_proxies_per_holder';

	/**
	 * NL governance default: a member may hold at most 2 proxies.
	 *
	 * @var int
	 */
	public const MAX_PROXIES_DEFAULT = 2;

	/**
	 * Constructor for ProxyDelegationService.
	 *
	 * @param ContainerInterface $container The DI container (OpenRegister is resolved lazily)
	 * @param LoggerInterface $logger Logger for fail-soft notification failures
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 * @param IAppConfig $appConfig App config holding the per-holder proxy cap
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2.1
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly ?IL10N $l10n=null,
	) {

	}//end __construct()

	/**
	 * Grant proxy: delegate voting right from one participant to another for a VotingRound.
	 *
	 * Validates that the receiver has a voting role (not observer/guest) and
	 * holds fewer proxies in the round's meeting than the configured cap
	 * (`decidiq`/`max_proxies_per_holder`, default 2); a round without a
	 * meeting counts its own proxies only. Sends notification to the delegate.
	 *
	 * @param string $votingRoundId The voting round UUID
	 * @param string $fromParticipantId The delegating participant UUID
	 * @param string $toParticipantId The receiving participant UUID
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the receiver cannot receive proxies or the cap is reached
	 * @throws RuntimeException When the voting round does not exist
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2.1
	 * @spec openspec/specs/voting-system/spec.md#requirement-proxy-voting
	 */
	#[Override]
	public function grantProxy(string $votingRoundId, string $fromParticipantId, string $toParticipantId): void {
		if ($fromParticipantId === $toParticipantId) {
			throw new InvalidArgumentException($this->translate(text: 'A participant cannot grant a proxy to themselves.'));
		}

		$objectService = $this->objectService();

		$toParticipant = $this->eligibleDelegate(objectService: $objectService, toParticipantId: $toParticipantId);

		$delegation = ['from' => $fromParticipantId, 'to' => $toParticipantId];
		$this->recordProxy(objectService: $objectService, votingRoundId: $votingRoundId, delegation: $delegation);

		if ($toParticipant !== null) {
			$notice = ['votingRoundId' => $votingRoundId, 'from' => $fromParticipantId, 'subject' => 'proxy_granted'];
			$this->notifyDelegate(toParticipant: $toParticipant, notice: $notice);
		}

	}//end grantProxy()

	/**
	 * Check the cap and store the proxy on the voting round.
	 *
	 * Without the round the held proxies cannot be counted, so the grant is refused.
	 *
	 * @param object                $objectService OpenRegister's object service.
	 * @param string                $votingRoundId The voting round UUID
	 * @param array<string, string> $delegation    The `from` and `to` participant UUIDs
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the cap is reached
	 * @throws RuntimeException When the voting round does not exist
	 */
	private function recordProxy(object $objectService, string $votingRoundId, array $delegation): void {
		$round = $this->findRound(objectService: $objectService, votingRoundId: $votingRoundId);
		$this->assertBelowProxyCap(
			notes: $this->notesInMeeting(round: $round, votingRoundId: $votingRoundId),
			delegation: $delegation
		);
		$this->saveProxyNote(
			objectService: $objectService,
			round: $round,
			record: $this->proxyRecord(votingRoundId: $votingRoundId, delegation: $delegation)
		);
	}//end recordProxy()

	/**
	 * The proxy record stored in the round's note.
	 *
	 * @param string                $votingRoundId The voting round UUID
	 * @param array<string, string> $delegation    The `from` and `to` participant UUIDs
	 *
	 * @return array<string, string>
	 */
	private function proxyRecord(string $votingRoundId, array $delegation): array {
		return [
			'fromParticipantId' => $delegation['from'],
			'toParticipantId' => $delegation['to'],
			'votingRoundId' => $votingRoundId,
			'grantedAt' => date(DATE_ATOM),
		];
	}//end proxyRecord()

	/**
	 * The serialized voting round, refused when it does not exist.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the voting round does not exist
	 */
	private function findRound(object $objectService, string $votingRoundId): array {
		$roundEntity = $objectService->find(id: $votingRoundId, options: (new RegisterOptions())->find(schema: 'voting-round'));
		if ($roundEntity === null) {
			throw new RuntimeException('Voting round not found.');
		}

		return $roundEntity->jsonSerialize();
	}//end findRound()

	/**
	 * Store the proxy as a structured note on the VotingRound.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $round         The serialized voting round
	 * @param array<string, mixed> $record        The proxy record
	 *
	 * @return void
	 */
	private function saveProxyNote(object $objectService, array $round, array $record): void {
		$round['notes']   = ($round['notes'] ?? []);
		$round['notes'][] = [
			'title' => 'Proxy',
			'body' => json_encode($record),
		];
		$objectService->saveObject(
			object: $round,
			options: (new RegisterOptions())->save(schema: 'voting-round')
		);
	}//end saveProxyNote()

	/**
	 * The receiving participant, or null when it does not exist. Refused when its
	 * role cannot vote.
	 *
	 * @param object $objectService   OpenRegister's object service.
	 * @param string $toParticipantId The participant receiving the proxy.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws InvalidArgumentException When the participant's role cannot vote.
	 *
	 * @spec openspec/specs/voting-system/spec.md#requirement-proxy-voting
	 */
	private function eligibleDelegate(object $objectService, string $toParticipantId): ?array {
		$toParticipantEntity = $objectService->find(id: $toParticipantId, options: (new RegisterOptions())->find(schema: 'participant'));
		if ($toParticipantEntity === null) {
			return null;
		}

		$toParticipant = $toParticipantEntity->jsonSerialize();
		$role = strtolower($toParticipant['role'] ?? '');
		if (in_array($role, self::NON_VOTING_ROLES, true) === true) {
			throw new InvalidArgumentException(
				$this->translate(text: "A participant with the role '%s' cannot receive a proxy.", parameters: [$role])
			);
		}

		return $toParticipant;
	}//end eligibleDelegate()

	/**
	 * Refuse the grant when the holder already holds the maximum number of proxies.
	 *
	 * Counts the distinct grantors whose proxy note names the holder; the
	 * grantor of this request is left out, so a repeated grant does not count
	 * twice.
	 *
	 * @param array<int,mixed>                  $notes      The notes of every round the cap spans
	 * @param array{from: string, to: string} $delegation The delegating and the receiving participant UUID
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the holder has reached the cap
	 *
	 * @spec openspec/specs/voting-system/spec.md#requirement-proxy-voting
	 */
	private function assertBelowProxyCap(array $notes, array $delegation): void {
		$held       = self::heldProxies(notes: $notes, delegation: $delegation);
		$maxProxies = $this->maxProxiesPerHolder();
		if ($held >= $maxProxies) {
			throw new InvalidArgumentException(
				$this->translate(
					text: 'Maximum number of proxies reached: this participant already holds %1$s of the %2$s allowed proxies.',
					parameters: [(string)$held, (string)$maxProxies]
				)
			);
		}

	}//end assertBelowProxyCap()

	/**
	 * How many distinct grantors other than this request's hold a proxy note naming the holder.
	 *
	 * @param array<int,mixed>                  $notes      The notes of every round the cap spans
	 * @param array{from: string, to: string} $delegation The delegating and the receiving participant UUID
	 *
	 * @return int
	 */
	private static function heldProxies(array $notes, array $delegation): int {
		$grantors = [];
		foreach ($notes as $note) {
			$grantor = self::proxyGrantorTo(note: (array)$note, holder: $delegation['to']);
			if ($grantor !== false && $grantor !== $delegation['from']) {
				$grantors[$grantor] = true;
			}
		}

		return count($grantors);

	}//end heldProxies()

	/**
	 * The grantor of a proxy note naming this holder, or false for any other note.
	 *
	 * @param array<mixed> $note   A round note (anything that is not an array arrives as one without a title)
	 * @param string       $holder The receiving participant UUID
	 *
	 * @return string|false
	 */
	private static function proxyGrantorTo(array $note, string $holder): string|false {
		if (($note['title'] ?? '') !== 'Proxy') {
			return false;
		}

		$body = json_decode((string)($note['body'] ?? '{}'), true);
		if (is_array($body) === false || ($body['toParticipantId'] ?? '') !== $holder) {
			return false;
		}

		return (string)($body['fromParticipantId'] ?? '');

	}//end proxyGrantorTo()

	/**
	 * The notes of the round and of every other round of its meeting.
	 *
	 * A round without a meeting contributes its own notes only. The other
	 * rounds are read without RBAC or organisation scoping, so a round the
	 * granting user cannot see still counts towards the cap.
	 *
	 * @param array<string,mixed> $round The voting round the proxy is granted on
	 * @param string $votingRoundId The voting round UUID
	 *
	 * @return array<int,mixed> The notes the cap counts
	 *
	 * @spec openspec/specs/voting-system/spec.md#requirement-proxy-voting
	 */
	private function notesInMeeting(array $round, string $votingRoundId): array {
		$notes = ($round['notes'] ?? []);
		$meetingId = ($round['meeting'] ?? '');
		if (is_string($meetingId) === false || $meetingId === '') {
			return $notes;
		}

		$rounds = $this->objectService->findAll(
			config: ['filters' => ['register' => 'decidiq', 'schema' => 'voting-round', 'meeting' => $meetingId], 'limit' => 1000],
			_rbac: false,
			_multitenancy: false
		);
		foreach ($rounds as $entity) {
			$notes = array_merge($notes, $this->siblingNotes(other: $entity->jsonSerialize(), meetingId: $meetingId, votingRoundId: $votingRoundId));
		}

		return $notes;

	}//end notesInMeeting()

	/**
	 * The notes of another voting round of the same meeting; none for the round itself or a round of another meeting.
	 *
	 * @param array<string,mixed> $other The other round.
	 * @param string $meetingId The meeting id.
	 * @param string $votingRoundId The round being counted for.
	 *
	 * @return array<int,mixed>
	 */
	private function siblingNotes(array $other, string $meetingId, string $votingRoundId): array {
		if (($other['id'] ?? '') === $votingRoundId || ($other['meeting'] ?? '') !== $meetingId) {
			return [];
		}

		return ($other['notes'] ?? []);
	}//end siblingNotes()

	/**
	 * Resolve the configured per-holder proxy cap.
	 *
	 * Values below 1 and lookup failures fall back to the default of 2, so a
	 * misconfigured cap never disables the limit.
	 *
	 * @return int The maximum number of proxies one holder may hold
	 *
	 * @spec openspec/specs/voting-system/spec.md#requirement-proxy-voting
	 */
	private function maxProxiesPerHolder(): int {
		try {
			$value = $this->appConfig->getValueInt('decidiq', self::MAX_PROXIES_CONFIG_KEY, self::MAX_PROXIES_DEFAULT);
			if ($value >= 1) {
				return $value;
			}
		} catch (Throwable $e) {
			$this->logger->warning(
				'Decidiq: max_proxies_per_holder config lookup failed, using default',
				['exception' => $e->getMessage()]
			);
		}

		return self::MAX_PROXIES_DEFAULT;

	}//end maxProxiesPerHolder()

	/**
	 * Revoke proxy: remove proxy delegation before the round opens.
	 *
	 * @param string $votingRoundId The voting round UUID
	 * @param string $fromParticipantId The participant revoking their proxy
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the round is already open
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2.1
	 */
	#[Override]
	public function revokeProxy(string $votingRoundId, string $fromParticipantId): void {
		$objectService = $this->objectService();
		$round = $this->unopenedRound(objectService: $objectService, votingRoundId: $votingRoundId);
		$holders = self::holdersOfProxyFrom(notes: ($round['notes'] ?? []), fromParticipantId: $fromParticipantId);
		$round['notes'] = self::withoutProxyFrom(notes: ($round['notes'] ?? []), fromParticipantId: $fromParticipantId);

		$objectService->saveObject(
			object: $round,
			options: (new RegisterOptions())->save(schema: 'voting-round')
		);

		// REQ-PRX-003: the member who held the proxy is told it was revoked.
		$this->tellHolders(holderIds: $holders, notice: ['votingRoundId' => $votingRoundId, 'from' => $fromParticipantId, 'subject' => 'proxy_revoked']);

	}//end revokeProxy()

	/**
	 * Send a proxy notice to each participant that still exists (fail-soft).
	 *
	 * @param list<string>                                           $holderIds The participants to tell
	 * @param array{votingRoundId: string, from: string, subject: string} $notice    The round, the grantor and the notice subject
	 *
	 * @return void
	 *
	 * @spec openspec/specs/proxy-voting/spec.md#requirement-req-prx-003-proxy-delegation-is-revocable-before-the-votinground-opens
	 */
	private function tellHolders(array $holderIds, array $notice): void {
		$objectService = $this->objectService();
		foreach ($holderIds as $holderId) {
			// The round is already saved: a failed lookup is logged, never raised.
			try {
				$holder = $objectService->find(id: $holderId, options: (new RegisterOptions())->find(schema: 'participant'));
			} catch (Throwable $e) {
				$this->logger->warning('Decidiq: proxy holder lookup failed', ['holder' => $holderId, 'error' => $e->getMessage()]);
				continue;
			}

			if ($holder !== null) {
				$this->notifyDelegate(toParticipant: $holder->jsonSerialize(), notice: $notice);
			}
		}
	}//end tellHolders()

	/**
	 * The participants who hold a proxy the participant gave in these notes.
	 *
	 * @param array<int, array<string, mixed>> $notes             The round's notes
	 * @param string                           $fromParticipantId The participant who gave the proxy
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/proxy-voting/spec.md#requirement-req-prx-003-proxy-delegation-is-revocable-before-the-votinground-opens
	 */
	private static function holdersOfProxyFrom(array $notes, string $fromParticipantId): array {
		$holders = [];
		foreach ($notes as $note) {
			if (self::isProxyFrom(note: $note, fromParticipantId: $fromParticipantId) === true) {
				$holders[] = (string)(json_decode($note['body'] ?? '{}', true)['toParticipantId'] ?? '');
			}
		}

		return array_values(array_unique(array_filter($holders, static fn (string $id): bool => $id !== '')));
	}//end holdersOfProxyFrom()

	/**
	 * A voting round that has not opened yet.
	 *
	 * @param object $objectService OpenRegister's ObjectService
	 * @param string $votingRoundId UUID of the voting round
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the round does not exist or is already open
	 */
	private function unopenedRound(object $objectService, string $votingRoundId): array {
		$roundEntity = $objectService->find(id: $votingRoundId, options: (new RegisterOptions())->find(schema: 'voting-round'));
		if ($roundEntity === null) {
			throw new RuntimeException('Voting round not found.');
		}

		$round = $roundEntity->jsonSerialize();
		if (($round['openedAt'] ?? null) !== null) {
			throw new RuntimeException($this->translate(text: 'The voting round is already open, so the proxy can no longer be revoked.'));
		}

		return $round;
	}//end unopenedRound()

	/**
	 * The round's notes without the proxy the participant gave.
	 *
	 * @param array<int, array<string, mixed>> $notes             The round's notes
	 * @param string                           $fromParticipantId The participant who gave the proxy
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function withoutProxyFrom(array $notes, string $fromParticipantId): array {
		return array_values(
			array_filter(
				$notes,
				static fn (array $note): bool => self::isProxyFrom(note: $note, fromParticipantId: $fromParticipantId) === false
			)
		);
	}//end withoutProxyFrom()

	/**
	 * Whether a note is the proxy the participant gave.
	 *
	 * @param array<string, mixed> $note              A round note
	 * @param string               $fromParticipantId The participant
	 *
	 * @return bool
	 */
	private static function isProxyFrom(array $note, string $fromParticipantId): bool {
		if (($note['title'] ?? '') !== 'Proxy') {
			return false;
		}

		$body = json_decode($note['body'] ?? '{}', true);
		return ($body['fromParticipantId'] ?? '') === $fromParticipantId;
	}//end isProxyFrom()

	/**
	 * Tell a participant a proxy was granted to them or revoked (fail-soft).
	 *
	 * Resolves the Nextcloud UID from the participant object, falling back to an
	 * email lookup when nextcloudUserId is not stored on the participant.
	 *
	 * @param array<string,mixed> $toParticipant The receiving participant object
	 * @param array{votingRoundId: string, from: string, subject: string} $notice The round, the grantor and proxy_granted or proxy_revoked
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2.1
	 * @spec openspec/specs/proxy-voting/spec.md#requirement-req-prx-003-proxy-delegation-is-revocable-before-the-votinground-opens
	 */
	private function notifyDelegate(array $toParticipant, array $notice): void {
		try {
			$nextcloudUserId = $this->delegateUserId(toParticipant: $toParticipant);
			if ($nextcloudUserId === null) {
				return;
			}

			$notificationManager = $this->container->get(IManager::class);
			$notification = $notificationManager->createNotification();
			$notification->setApp('decidiq')
				->setUser($nextcloudUserId)
				->setDateTime(new DateTime())
				->setObject('voting-round', $notice['votingRoundId'])
				->setSubject($notice['subject'], ['from' => $notice['from'], 'votingRoundId' => $notice['votingRoundId']]);
			$notificationManager->notify($notification);
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: proxy notification failed', ['error' => $e->getMessage()]);
		}//end try

	}//end notifyDelegate()

	/**
	 * The Nextcloud user id of the receiving participant, by stored id or by unique e-mail.
	 *
	 * @param array<string,mixed> $toParticipant The receiving participant object
	 *
	 * @return string|null The user id, or null when none can be found
	 */
	private function delegateUserId(array $toParticipant): ?string {
		$nextcloudUserId = ($toParticipant['nextcloudUserId'] ?? null);
		$email = ($toParticipant['email'] ?? null);
		if ($nextcloudUserId !== null || $email === null) {
			return $nextcloudUserId;
		}

		$users = $this->container->get(IUserManager::class)->getByEmail($email);
		if (count($users) === 1) {
			return $users[0]->getUID();
		}

		return null;
	}//end delegateUserId()

	/**
	 * Resolve OpenRegister ObjectService.
	 *
	 * @return object The OpenRegister ObjectService
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting/tasks.md#task-2.1
	 */
	private function objectService(): object {
		return $this->objectService;
	}//end objectService()
}//end class
