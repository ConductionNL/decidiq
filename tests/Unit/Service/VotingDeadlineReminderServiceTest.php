<?php

/**
 * Unit tests for VotingDeadlineReminderService.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AmendmentOrderService;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\VotingDeadlineReminderService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests window calculation, round selection, already-voted skip,
 * and marker stamping.
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 */
class VotingDeadlineReminderServiceTest extends TestCase {

	/**
	 * Fixed "now" used across tests: 2026-06-12T12:00:00Z.
	 *
	 * @var int
	 */
	private const NOW = 1781265600;

	/**
	 * Notifications recorded by the fake notification service.
	 *
	 * @var \ArrayObject<int, array<string, string>>
	 */
	private \ArrayObject $sent;

	/**
	 * Objects saved through the fake ObjectService.
	 *
	 * @var \ArrayObject<int, array<string, mixed>>
	 */
	private \ArrayObject $saved;

	/**
	 * Build the service over fixture collections.
	 *
	 * @param array<int, array<string, mixed>> $rounds voting-round rows
	 * @param array<int, array<string, mixed>> $votes vote rows
	 * @param array<int, array<string, mixed>> $participants participant rows
	 * @param array<string, array<string, mixed>> $objects uuid → object (motions, participants by id)
	 *
	 * @return VotingDeadlineReminderService
	 */
	private function makeService(array $rounds = [], array $votes = [], array $participants = [], array $objects = []): VotingDeadlineReminderService {
		$this->sent = new \ArrayObject();
		$this->saved = new \ArrayObject();

		$sent = $this->sent;
		$saved = $this->saved;

		$objectService = new class($rounds, $votes, $participants, $objects, $saved) {

			/**
			 * @param array<int, array<string, mixed>> $rounds voting-round rows
			 * @param array<int, array<string, mixed>> $votes vote rows
			 * @param array<int, array<string, mixed>> $participants participant rows
			 * @param array<string, array<string, mixed>> $objects uuid → object map
			 * @param \ArrayObject $saved save recorder
			 */
			public function __construct(
				private array $rounds,
				private array $votes,
				private array $participants,
				private array $objects,
				private \ArrayObject $saved,
			) {
			}

			/**
			 * Schema-routed findAll fixture.
			 *
			 * Routes on `filters.schema` only, like OpenRegister: a schema
			 * passed as a top-level config key matches nothing (#1379).
			 *
			 * @param array<string, mixed> $config Query config
			 *
			 * @return array<int, object>
			 */
			public function findAll(array $config = []): array {
				$rows = match ($config['filters']['schema'] ?? '') {
					'voting-round' => $this->rounds,
					'vote' => $this->votes,
					'participant' => $this->participants,
					default => [],
				};

				return array_map(
					static fn (array $row): object => new class($row) implements \JsonSerializable {
						/**
						 * @param array<string, mixed> $row Object payload
						 */
						public function __construct(
							private array $row,
						) {
						}

						/**
						 * @return array<string, mixed>
						 */
						public function jsonSerialize(): array {
							return $this->row;
						}//end jsonSerialize()
					},
					$rows
				);

			}//end findAll()

			/**
			 * Uuid-keyed find fixture.
			 *
			 * @param int|string $id Object id
			 * @param array|null $_extend Unused
			 * @param bool $files Unused
			 * @param string|int|null $register Unused
			 * @param string|int|null $schema Unused
			 *
			 * @return object|null
			 */
			public function find(int|string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?object {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				$payload = ($this->objects[(string)$id] ?? null);
				if ($payload === null) {
					return null;
				}

				return new class($payload) implements \JsonSerializable {
					/**
					 * @param array<string, mixed> $payload Object payload
					 */
					public function __construct(
						private array $payload,
					) {
					}

					/**
					 * @return array<string, mixed>
					 */
					public function jsonSerialize(): array {
						return $this->payload;
					}//end jsonSerialize()
				};

			}//end find()

			/**
			 * Record a save.
			 *
			 * @param array<string, mixed> $object Payload
			 * @param array|null $extend Unused
			 * @param string|int|null $register Unused
			 * @param string|int|null $schema Unused
			 * @param string|null $uuid Unused
			 *
			 * @return object
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): object {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$this->saved->append($object);
				return new \stdClass();
			}//end saveObject()
		};

		$notificationService = new class($sent) {

			/**
			 * @param \ArrayObject $sent Notification recorder
			 */
			public function __construct(
				private \ArrayObject $sent,
			) {
			}

			/**
			 * Record a notification.
			 *
			 * @param string $userId Recipient UID
			 * @param string $title Title
			 * @param string $message Message
			 * @param string $deepLink Deep link
			 *
			 * @return void
			 */
			public function sendNotification(string $userId, string $title, string $message, string $deepLink): void {
				$this->sent->append(['userId' => $userId, 'title' => $title, 'deepLink' => $deepLink]);

			}//end sendNotification()
		};

		// Round → meeting: a round whose motion relation is mot-1 belongs to meet-1.
		$amendmentOrder = $this->createMock(type: AmendmentOrderService::class);
		$amendmentOrder->method('resolveMeetingIdForRound')->willReturnCallback(
			static function (array $round): ?string {
				foreach (($round['relations'] ?? []) as $rel) {
					if (($rel['schema'] ?? '') === 'motion' && ($rel['id'] ?? '') === 'mot-1') {
						return 'meet-1';
					}
				}

				return null;
			}
		);

		$participantResolver = $this->createMock(type: ParticipantResolver::class);
		$participantResolver->method('resolveMeetingParticipants')->willReturnCallback(
			static fn (string $meetingId): array => (['meet-1' => $participants][$meetingId] ?? [])
		);

		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objectService, $notificationService, $amendmentOrder, $participantResolver) {
				return match ($id) {
					'OpenRegisterNotificationService' => $notificationService,
					AmendmentOrderService::class => $amendmentOrder,
					ParticipantResolver::class => $participantResolver,
					default => $objectService,
				};
			}
		);

		return new VotingDeadlineReminderService(
			container: $container,
			logger: $this->createMock(LoggerInterface::class),
		);

	}//end makeService()

	/**
	 * Window edges: inside (0, 24h], outside, past, malformed.
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return void
	 */
	public function testWindowCalculationEdges(): void {
		$service = $this->makeService();

		$in1h = gmdate('Y-m-d\TH:i:s\Z', (self::NOW + 3600));
		$in24h = gmdate('Y-m-d\TH:i:s\Z', (self::NOW + 86400));
		$in25h = gmdate('Y-m-d\TH:i:s\Z', (self::NOW + 90000));
		$past1h = gmdate('Y-m-d\TH:i:s\Z', (self::NOW - 3600));

		self::assertTrue(condition: $service->isWithinReminderWindow(deadline: $in1h, now: self::NOW));
		self::assertTrue(condition: $service->isWithinReminderWindow(deadline: $in24h, now: self::NOW));
		self::assertFalse(condition: $service->isWithinReminderWindow(deadline: $in25h, now: self::NOW));
		self::assertFalse(condition: $service->isWithinReminderWindow(deadline: $past1h, now: self::NOW));
		self::assertFalse(condition: $service->isWithinReminderWindow(deadline: '', now: self::NOW));
		self::assertFalse(condition: $service->isWithinReminderWindow(deadline: 'not-a-date', now: self::NOW));

	}//end testWindowCalculationEdges()

	/**
	 * Selection: open + in-window + not-yet-reminded rounds only.
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return void
	 */
	public function testRoundSelection(): void {
		$inWindow = gmdate('Y-m-d\TH:i:s\Z', (self::NOW + 7200));
		$rounds = [
			['id' => 'r-due', 'votingDeadline' => $inWindow],
			['id' => 'r-closed', 'votingDeadline' => $inWindow, 'closedAt' => gmdate('Y-m-d\TH:i:s\Z', self::NOW)],
			['id' => 'r-reminded', 'votingDeadline' => $inWindow, 'deadlineReminderSentAt' => gmdate('Y-m-d\TH:i:s\Z', (self::NOW - 3600))],
			['id' => 'r-far', 'votingDeadline' => gmdate('Y-m-d\TH:i:s\Z', (self::NOW + 500000))],
			['id' => 'r-no-deadline'],
			// A closing time preset at open is still ahead: open, and its deadline (#1379).
			['id' => 'r-preset-close', 'closedAt' => $inWindow],
			['id' => 'r-preset-close-far', 'closedAt' => gmdate('Y-m-d\TH:i:s\Z', (self::NOW + 500000))],
		];

		$service = $this->makeService(rounds: $rounds);
		$due = $service->findRoundsNeedingReminder(now: self::NOW);

		self::assertSame(expected: ['r-due', 'r-preset-close'], actual: array_column($due, 'id'));

	}//end testRoundSelection()

	/**
	 * remindRound notifies only participants who have not voted and
	 * stamps the marker.
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return void
	 */
	public function testRemindSkipsVotersAndStampsMarker(): void {
		$round = [
			'id' => 'r-1',
			'votingDeadline' => gmdate('Y-m-d\TH:i:s\Z', (self::NOW + 7200)),
			'relations' => [['register' => 'decidiq', 'schema' => 'motion', 'id' => 'mot-1']],
		];

		$service = $this->makeService(
			rounds: [$round],
			votes: [
				// The shape VoteBallotFactory writes for a non-secret ballot.
				[
					'id' => 'v-1',
					'isProxy' => false,
					'relations' => [
						['register' => 'decidiq', 'schema' => 'voting-round', 'id' => 'r-1'],
						['register' => 'decidiq', 'schema' => 'participant', 'id' => 'part-alice'],
					],
				],
				// Bob's ballot in ANOTHER round does not count for this one.
				[
					'id' => 'v-2',
					'isProxy' => false,
					'relations' => [
						['register' => 'decidiq', 'schema' => 'voting-round', 'id' => 'r-other'],
						['register' => 'decidiq', 'schema' => 'participant', 'id' => 'part-bob'],
					],
				],
			],
			participants: [
				['id' => 'part-alice', 'nextcloudUserId' => 'alice'],
				['id' => 'part-bob', 'nextcloudUserId' => 'bob'],
				['id' => 'part-nolink'],
			],
			objects: [
				'part-alice' => ['id' => 'part-alice', 'nextcloudUserId' => 'alice'],
				'part-bob' => ['id' => 'part-bob', 'nextcloudUserId' => 'bob'],
			]
		);

		$sentCount = $service->remindRound(round: $round, now: self::NOW);

		// Alice voted; only Bob gets the reminder (no-link participant skipped).
		self::assertSame(expected: 1, actual: $sentCount);
		$sent = $this->sent->getArrayCopy();
		self::assertSame(expected: 'bob', actual: $sent[0]['userId']);

		// Marker stamped exactly once.
		$saved = $this->saved->getArrayCopy();
		self::assertCount(expectedCount: 1, haystack: $saved);
		self::assertNotEmpty(actual: $saved[0]['deadlineReminderSentAt']);

	}//end testRemindSkipsVotersAndStampsMarker()

	/**
	 * A requested reminder reaches the members who have not voted and leaves the deadline marker alone.
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return void
	 */
	public function testRemindPendingSendsToNonVotersWithoutStampingTheMarker(): void {
		$round = ['id' => 'r-1', 'relations' => [['register' => 'decidiq', 'schema' => 'motion', 'id' => 'mot-1']]];
		$service = $this->makeService(
			rounds: [$round],
			votes: [
				[
					'id' => 'v-1',
					'isProxy' => false,
					'relations' => [
						['register' => 'decidiq', 'schema' => 'voting-round', 'id' => 'r-1'],
						['register' => 'decidiq', 'schema' => 'participant', 'id' => 'part-alice'],
					],
				],
			],
			participants: [
				['id' => 'part-alice', 'nextcloudUserId' => 'alice'],
				['id' => 'part-bob', 'nextcloudUserId' => 'bob'],
			],
			objects: [
				'part-alice' => ['id' => 'part-alice', 'nextcloudUserId' => 'alice'],
				'part-bob' => ['id' => 'part-bob', 'nextcloudUserId' => 'bob'],
			]
		);

		self::assertSame(expected: 1, actual: $service->remindPending(round: $round));
		self::assertSame(expected: 'bob', actual: $this->sent->getArrayCopy()[0]['userId']);
		self::assertSame(expected: '/voting-rounds/r-1', actual: $this->sent->getArrayCopy()[0]['deepLink']);
		self::assertCount(expectedCount: 0, haystack: $this->saved->getArrayCopy());

	}//end testRemindPendingSendsToNonVotersWithoutStampingTheMarker()

	/**
	 * A round row without an id has nobody to remind.
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return void
	 */
	public function testRemindPendingOfARoundWithoutAnIdSendsNothing(): void {
		$service = $this->makeService();

		self::assertSame(expected: 0, actual: $service->remindPending(round: []));
		self::assertCount(expectedCount: 0, haystack: $this->sent->getArrayCopy());

	}//end testRemindPendingOfARoundWithoutAnIdSendsNothing()

	/**
	 * A failure while reminding is logged and answers 0.
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return void
	 */
	public function testRemindPendingLogsAFailureAndAnswersZero(): void {
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no services'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error');
		$service = new VotingDeadlineReminderService(container: $container, logger: $logger);

		self::assertSame(expected: 0, actual: $service->remindPending(round: ['id' => 'r-1']));

	}//end testRemindPendingLogsAFailureAndAnswersZero()

	/**
	 * A proxy ballot counts for the delegator, not for the proxy holder.
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return void
	 */
	public function testProxyBallotCountsForTheDelegator(): void {
		$round = [
			'id' => 'r-1',
			'votingDeadline' => gmdate('Y-m-d\TH:i:s\Z', (self::NOW + 7200)),
			'relations' => [['register' => 'decidiq', 'schema' => 'motion', 'id' => 'mot-1']],
		];

		$service = $this->makeService(
			rounds: [$round],
			votes: [
				[
					'id' => 'v-1',
					'isProxy' => true,
					'relations' => [
						['register' => 'decidiq', 'schema' => 'voting-round', 'id' => 'r-1'],
						['register' => 'decidiq', 'schema' => 'participant', 'id' => 'part-alice'],
						['register' => 'decidiq', 'schema' => 'participant', 'id' => 'part-bob', 'type' => 'delegator'],
					],
				],
			],
			participants: [
				['id' => 'part-alice', 'nextcloudUserId' => 'alice'],
				['id' => 'part-bob', 'nextcloudUserId' => 'bob'],
			],
			objects: [
				'part-alice' => ['id' => 'part-alice', 'nextcloudUserId' => 'alice'],
				'part-bob' => ['id' => 'part-bob', 'nextcloudUserId' => 'bob'],
			]
		);

		self::assertSame(expected: 1, actual: $service->remindRound(round: $round, now: self::NOW));
		self::assertSame(expected: 'alice', actual: $this->sent->getArrayCopy()[0]['userId']);

	}//end testProxyBallotCountsForTheDelegator()

	/**
	 * run() sweeps all due rounds and reports the total sent.
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 *
	 * @return void
	 */
	public function testRunSweepsDueRounds(): void {
		// Opened with a closing time: only closedAt (the preset) and the mirrored
		// votingDeadline are set — the round still gets its reminder (#1379).
		$closesAt = gmdate('Y-m-d\TH:i:s\Z', (self::NOW + 7200));
		$round = [
			'id' => 'r-1',
			'closedAt' => $closesAt,
			'votingDeadline' => $closesAt,
			'relations' => [['register' => 'decidiq', 'schema' => 'motion', 'id' => 'mot-1']],
		];

		$service = $this->makeService(
			rounds: [$round],
			participants: [
				['id' => 'part-bob', 'nextcloudUserId' => 'bob'],
			]
		);

		self::assertSame(expected: 1, actual: $service->run(now: self::NOW));

	}//end testRunSweepsDueRounds()
}//end class
