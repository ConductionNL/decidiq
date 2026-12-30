<?php

/**
 * Decidiq Publication Digest Service
 *
 * Sends each publication subscriber the events that match his bodies and
 * kinds since his last message: immediately after a 15 minute wait, daily at
 * 07:00, or weekly on Monday at 07:00 (change
 * publication-subscriptions-and-daily-digest). A member hears of it through
 * his own delivery choice and only of objects he may read at sending time; a
 * resident gets one message in his portal inbox, of published items only.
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
 * @spec openspec/specs/public-publication/spec.md#requirement-req-psd-003-subscribers-receive-matching-events-immediately-daily-or-weekly
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OCA\Decidiq\Kernel\Contracts\PublicationDigestServiceInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IConfig;
use OCP\IUserManager;
use OCP\IUserSession;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Groups publication events into one message per subscriber and sends it.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The digest reads OpenRegister, the user session and the delivery channel.
 *
 * @spec openspec/specs/public-publication/spec.md#requirement-req-psd-003-subscribers-receive-matching-events-immediately-daily-or-weekly
 *
 * @psalm-api Reached through PublicationDigestServiceInterface, so psalm sees no caller of its public methods.
 */
class PublicationDigestService implements PublicationDigestServiceInterface {

	/**
	 * The event type the member's delivery goes out under.
	 *
	 * @var string
	 */
	public const EVENT_TYPE = 'publicationDigest';

	/**
	 * Events older than this are removed.
	 *
	 * @var int
	 */
	public const RETENTION_DAYS = 90;

	/**
	 * Construct the digest service.
	 *
	 * @param ObjectServiceInterface        $objectService OpenRegister object service
	 * @param NotificationPreferenceService $preferences   Each member's delivery choice
	 * @param IUserManager                  $userManager   Looks up the member for the read check
	 * @param IUserSession                  $userSession   Runs the read check as the member
	 * @param IConfig                       $config        The instance time zone
	 * @param PublicationDigestComposer     $composer      Writes the title and message
	 * @param PublicationDigestSchedule     $schedule      When a subscription is due and what it hears of
	 * @param LoggerInterface               $logger        PSR-3 logger
	 *
	 * @spec openspec/specs/public-publication/spec.md#requirement-req-psd-003-subscribers-receive-matching-events-immediately-daily-or-weekly
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly NotificationPreferenceService $preferences,
		private readonly IUserManager $userManager,
		private readonly IUserSession $userSession,
		private readonly IConfig $config,
		private readonly PublicationDigestComposer $composer,
		private readonly PublicationDigestSchedule $schedule,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Send every digest that is due, stamp the subscriptions and remove old events.
	 *
	 * @param int $now Unix time of the run
	 *
	 * @return int Messages sent
	 *
	 * @spec openspec/specs/public-publication/spec.md#requirement-req-psd-003-subscribers-receive-matching-events-immediately-daily-or-weekly
	 */
	#[Override]
	public function run(int $now): int {
		$events = $this->purgeAndList(now: $now);
		$sent   = 0;

		foreach ($this->activeSubscriptions() as $subscription) {
			try {
				$sent += $this->sendOne(subscription: $subscription, events: $events, now: $now);
			} catch (Throwable $e) {
				$this->logger->warning(
					'Decidiq: publication digest failed for a subscription',
					['subscription' => ($subscription['id'] ?? ''), 'error' => $e->getMessage()]
				);
			}
		}

		return $sent;
	}//end run()

	/**
	 * Send one subscription its digest, if it is due and has news.
	 *
	 * @param array<string,mixed>            $subscription The subscription
	 * @param array<int,array<string,mixed>> $events       All retained events
	 * @param int                            $now          Unix time of the run
	 *
	 * @return int 1 when a message went out
	 */
	private function sendOne(array $subscription, array $events, int $now): int {
		$until = $this->schedule->coversUntil(
			subscription: $subscription,
			now: (new DateTimeImmutable('@' . $now))->setTimezone($this->timeZone())
		);
		if ($until === null) {
			return 0;
		}

		$matched = $this->schedule->matching(subscription: $subscription, events: $events, until: $until);
		if ($matched === []) {
			return 0;
		}

		$sent = $this->deliver(subscription: $subscription, matched: $matched, now: $now);
		$this->stamp(subscription: $subscription, moment: $until);

		return $sent;
	}//end sendOne()

	/**
	 * Send the matched events to the member or resident who owns the subscription.
	 *
	 * @param array<string, mixed>             $subscription The subscription row
	 * @param array<int, array<string, mixed>> $matched      The events due in this digest
	 * @param int                              $now          Current unix time
	 *
	 * @return int Number of mails sent
	 */
	private function deliver(array $subscription, array $matched, int $now): int {
		$uid      = (string)($subscription['subscriberUserId'] ?? '');
		$resident = (string)($subscription['subscriberRef'] ?? '');
		if ($uid !== '' && $this->ownedBySubscriber(subscription: $subscription, uid: $uid) === true) {
			return $this->sendToMember(uid: $uid, events: $this->readableBy(uid: $uid, events: $matched));
		}

		if ($uid === '' && $resident !== '') {
			$published = array_values(array_filter($matched, static fn(array $event): bool => ($event['isPublished'] ?? false) === true));
			return $this->sendToResident(subjectRef: $resident, events: $published, now: $now);
		}

		return 0;
	}//end deliver()

	/**
	 * A member's subscription only sends to the account that made it.
	 *
	 * Create is open to every member on the object API, so a subscription
	 * naming someone else must send nothing. Rows without an owner (the
	 * example sets) count as the subscriber's own.
	 *
	 * @param array<string,mixed> $subscription The subscription
	 * @param string              $uid          subscriberUserId
	 *
	 * @return bool
	 */
	private function ownedBySubscriber(array $subscription, string $uid): bool {
		$owner = (string)($subscription['@self']['owner'] ?? ($subscription['_owner'] ?? ''));

		return $owner === '' || $owner === $uid;
	}//end ownedBySubscriber()

	/**
	 * The events whose object the member may read now, checked as that member.
	 *
	 * @param string                         $uid    The member
	 * @param array<int,array<string,mixed>> $events Matching events
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/public-publication/spec.md#requirement-req-psd-003-subscribers-receive-matching-events-immediately-daily-or-weekly
	 */
	private function readableBy(string $uid, array $events): array {
		$user = $this->userManager->get($uid);
		if ($user === null || $events === []) {
			return [];
		}

		$previous = $this->userSession->getUser();
		$this->userSession->setUser($user);
		try {
			$readable = [];
			foreach ($events as $event) {
				if ($this->isReadable(event: $event) === true) {
					$readable[] = $event;
				}
			}
		} finally {
			$this->userSession->setUser($previous);
		}

		return $readable;
	}//end readableBy()

	/**
	 * Whether the signed-in user can read the object an event is about; an error reads as no.
	 *
	 * @param array<string,mixed> $event The event.
	 *
	 * @return bool True when the object can be read.
	 */
	private function isReadable(array $event): bool {
		try {
			$found = $this->objectService->find(
				id: (string)$event['objectId'],
				options: new ObjectFindOptions(register: 'decidiq', schema: (string)$event['objectType']),
				_rbac: true
			);
		} catch (Throwable) {
			return false;
		}

		return $found !== null;
	}//end isReadable()

	/**
	 * One message to a member through his delivery choice.
	 *
	 * @param string                         $uid    The member
	 * @param array<int,array<string,mixed>> $events The events he may read
	 *
	 * @return int 1 when a message went out
	 */
	private function sendToMember(string $uid, array $events): int {
		if ($events === []) {
			return 0;
		}

		[$title, $message] = $this->composer->compose(events: $events, withLinks: true);
		$this->preferences->dispatch(personId: $uid, eventType: self::EVENT_TYPE, title: $title, message: $message);

		return 1;
	}//end sendToMember()

	/**
	 * One message in a resident's portal inbox; portaliq mails it on.
	 *
	 * @param string                         $subjectRef The portal subject
	 * @param array<int,array<string,mixed>> $events     Published events only
	 * @param int                            $now        Unix time of the run
	 *
	 * @return int 1 when a message went out
	 */
	private function sendToResident(string $subjectRef, array $events, int $now): int {
		if ($events === []) {
			return 0;
		}

		[$title, $message] = $this->composer->compose(events: $events, withLinks: false);
		$this->objectService->saveObject(
			object: [
				'recipientId' => $subjectRef,
				'type'        => 'publication-digest',
				'subject'     => $title,
				'content'     => $message,
				'channel'     => 'in-app',
				'status'      => 'sent',
				'sentAt'      => (new DateTimeImmutable('@' . $now))->format(DateTimeInterface::ATOM),
			],
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'decidiq', schema: 'notification')),
			_rbac: false,
			_multitenancy: false
		);

		return 1;
	}//end sendToResident()

	/**
	 * Every active subscription, in system context.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function activeSubscriptions(): array {
		$rows = $this->objectService->findAll(
			config: ['filters' => ['register' => 'decidiq', 'schema' => 'publication-subscription'], 'limit' => 10000],
			_rbac: false,
			_multitenancy: false
		);

		return array_values(
			array_filter(
				array_map(static fn(mixed $row): array => self::plain(row: $row), $rows),
				static fn(array $row): bool => ($row['active'] ?? true) !== false
			)
		);
	}//end activeSubscriptions()

	/**
	 * Remove events past retention and return the rest.
	 *
	 * @param int $now Unix time of the run
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function purgeAndList(int $now): array {
		$rows = $this->objectService->findAll(
			config: ['filters' => ['register' => 'decidiq', 'schema' => 'publication-event'], 'limit' => 10000],
			_rbac: false,
			_multitenancy: false
		);

		$cutoff = ($now - (self::RETENTION_DAYS * 86400));
		$kept   = [];
		foreach ($rows as $row) {
			$event = self::plain(row: $row);
			$moment    = $this->schedule->time(value: ($event['occurredAt'] ?? null));
			if ($moment !== null && $moment < $cutoff && ($event['id'] ?? '') !== '') {
				$this->objectService->deleteObject(
					new ObjectDeletion(
						uuid: (string)$event['id'],
						target: new ObjectFindTarget(register: 'decidiq', schema: 'publication-event')
					),
					_rbac: false,
					_multitenancy: false
				);
				continue;
			}

			$kept[] = $event;
		}

		return $kept;
	}//end purgeAndList()

	/**
	 * Record when the subscriber last got a message.
	 *
	 * @param array<string,mixed> $subscription The subscription
	 * @param int                 $moment       Unix time the message covers up to
	 *
	 * @return void
	 */
	private function stamp(array $subscription, int $moment): void {
		$id   = (string)($subscription['id'] ?? '');
		$data = $subscription;
		unset($data['@self'], $data['id'], $data['_owner']);
		$data['lastSentAt'] = (new DateTimeImmutable('@' . $moment))->setTimezone($this->timeZone())->format(DateTimeInterface::ATOM);

		$this->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: 'decidiq', schema: 'publication-subscription'),
				uuid: $id
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end stamp()

	/**
	 * The instance time zone.
	 *
	 * @return DateTimeZone
	 */
	private function timeZone(): DateTimeZone {
		try {
			return new DateTimeZone($this->config->getSystemValueString('default_timezone', 'Europe/Amsterdam'));
		} catch (Throwable) {
			return new DateTimeZone('UTC');
		}
	}//end timeZone()

	/**
	 * An object as a plain array with its id.
	 *
	 * @param mixed $row An entity or array
	 *
	 * @return array<string,mixed>
	 */
	private static function plain(mixed $row): array {
		$data = $row;
		if (is_object($row) === true && method_exists($row, 'getObject') === true) {
			$data = self::entityData(row: $row);
		}

		if (is_array($data) === false) {
			return [];
		}

		$data['id'] = (string)($data['id'] ?? ($data['@self']['id'] ?? ''));

		return $data;
	}//end plain()

	/**
	 * The data of an entity, with its uuid as id when it has none and its owner as _owner.
	 *
	 * @param object $row An entity with getObject().
	 *
	 * @return mixed
	 */
	private static function entityData(object $row): mixed {
		$data = $row->getObject();
		if (method_exists($row, 'getUuid') === true) {
			$data['id'] = ($data['id'] ?? $row->getUuid());
		}

		if (method_exists($row, 'getOwner') === true) {
			$data['_owner'] = (string)$row->getOwner();
		}

		return $data;
	}//end entityData()

}//end class
