<?php

/**
 * Unit tests for PublicationDigestService's edges: a failing subscription,
 * members without an account or readable events, residents without
 * published news, an unknown time zone and entity rows.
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
 * @spec openspec/specs/public-publication/spec.md#requirement-req-psd-003-subscribers-receive-matching-events-immediately-daily-or-weekly
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Decidiq\Service\NotificationPreferenceService;
use OCA\Decidiq\Service\PublicationDigestComposer;
use OCA\Decidiq\Service\PublicationDigestSchedule;
use OCA\Decidiq\Service\PublicationDigestService;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The schedule and composer are stubbed so each edge is reached directly.
 *
 * @covers \OCA\Decidiq\Service\PublicationDigestService
 */
final class PublicationDigestServiceCoverageTest extends TestCase {

	private ObjectServiceInterface&MockObject $objects;

	private NotificationPreferenceService&MockObject $preferences;

	private IUserManager&MockObject $users;

	private IUserSession&MockObject $session;

	private IConfig&MockObject $config;

	private PublicationDigestComposer&MockObject $composer;

	private PublicationDigestSchedule&MockObject $schedule;

	private LoggerInterface&MockObject $logger;

	/**
	 * Objects saved, by schema.
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $saved = [];

	/**
	 * Mocks for every collaborator.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects     = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->preferences = $this->createMock(originalClassName: NotificationPreferenceService::class);
		$this->users       = $this->createMock(originalClassName: IUserManager::class);
		$this->session     = $this->createMock(originalClassName: IUserSession::class);
		$this->config      = $this->createMock(originalClassName: IConfig::class);
		$this->composer    = $this->createMock(originalClassName: PublicationDigestComposer::class);
		$this->schedule    = $this->createMock(originalClassName: PublicationDigestSchedule::class);
		$this->logger      = $this->createMock(originalClassName: LoggerInterface::class);

		$this->config->method('getSystemValueString')->willReturn('Europe/Amsterdam');
		$this->composer->method('compose')->willReturn(['Title', 'Message']);
		$this->objects->method('saveObject')->willReturnCallback(
			function (array $object, $options): ObjectEntityInterface {
				$this->saved[] = [(string)$options->target->schema, $object];
				return $this->createMock(originalClassName: ObjectEntityInterface::class);
			}
		);
	}//end setUp()

	/**
	 * The service over the mocks.
	 *
	 * @param list<mixed> $subscriptions Subscription rows
	 * @param list<mixed> $events        Event rows
	 *
	 * @return PublicationDigestService
	 */
	private function service(array $subscriptions, array $events): PublicationDigestService {
		$this->objects->method('findAll')->willReturnCallback(
			static fn (array $config): array => match ($config['filters']['schema']) {
				'publication-subscription' => $subscriptions,
				default => $events,
			}
		);

		return new PublicationDigestService(
			objectService: $this->objects,
			preferences: $this->preferences,
			userManager: $this->users,
			userSession: $this->session,
			config: $this->config,
			composer: $this->composer,
			schedule: $this->schedule,
			logger: $this->logger,
		);
	}//end service()

	/**
	 * The schema of each saved object.
	 *
	 * @return list<string>
	 */
	private function savedSchemas(): array {
		return array_column($this->saved, 0);
	}//end savedSchemas()

	/**
	 * A subscription that fails is logged and the next one still runs.
	 *
	 * @return void
	 */
	public function testAFailingSubscriptionIsLoggedAndTheRunGoesOn(): void {
		$this->schedule->method('coversUntil')->willReturnCallback(
			static function (array $subscription): ?int {
				if ($subscription['id'] === 'broken') {
					throw new \RuntimeException('bad row');
				}

				return 100;
			}
		);
		$this->schedule->method('matching')->willReturn([['objectId' => 'x', 'isPublished' => true]]);
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: publication digest failed for a subscription',
			['subscription' => 'broken', 'error' => 'bad row']
		);

		$sent = $this->service(
			subscriptions: [['id' => 'broken'], ['id' => 'ok', 'subscriberRef' => 'resident-1']],
			events: []
		)->run(now: 1_700_000_000);

		self::assertSame(expected: 1, actual: $sent);
		self::assertSame(expected: ['notification', 'publication-subscription'], actual: $this->savedSchemas());
	}//end testAFailingSubscriptionIsLoggedAndTheRunGoesOn()

	/**
	 * A member without an account gets nothing, but is stamped.
	 *
	 * @return void
	 */
	public function testAMemberWithoutAnAccountGetsNothing(): void {
		$this->schedule->method('coversUntil')->willReturn(100);
		$this->schedule->method('matching')->willReturn([['objectId' => 'x', 'objectType' => 'meeting']]);
		$this->users->method('get')->with('ghost')->willReturn(null);
		$this->session->expects($this->never())->method('setUser');
		$this->preferences->expects($this->never())->method('dispatch');

		$sent = $this->service(subscriptions: [['id' => 's', 'subscriberUserId' => 'ghost']], events: [])->run(now: 1_700_000_000);

		self::assertSame(expected: 0, actual: $sent);
		self::assertSame(expected: ['publication-subscription'], actual: $this->savedSchemas());
	}//end testAMemberWithoutAnAccountGetsNothing()

	/**
	 * An event whose read fails is left out; with none readable nothing is
	 * sent and the session is restored.
	 *
	 * @return void
	 */
	public function testAnEventWhoseReadFailsIsLeftOut(): void {
		$jan = $this->createMock(originalClassName: IUser::class);
		$this->users->method('get')->willReturn($jan);
		$this->schedule->method('coversUntil')->willReturn(100);
		$this->schedule->method('matching')->willReturn([['objectId' => 'x', 'objectType' => 'meeting']]);
		$this->objects->expects($this->once())->method('find')->willThrowException(new \RuntimeException('denied'));

		$set = [];
		$this->session->method('getUser')->willReturn(null);
		$this->session->method('setUser')->willReturnCallback(
			static function (?IUser $user) use (&$set): void {
				$set[] = $user;
			}
		);
		$this->preferences->expects($this->never())->method('dispatch');

		$sent = $this->service(subscriptions: [['id' => 's', 'subscriberUserId' => 'jan']], events: [])->run(now: 1_700_000_000);

		self::assertSame(expected: 0, actual: $sent);
		self::assertSame(expected: [$jan, null], actual: $set);
	}//end testAnEventWhoseReadFailsIsLeftOut()

	/**
	 * A resident whose matches are all unpublished gets no notification.
	 *
	 * @return void
	 */
	public function testAResidentWithoutPublishedNewsGetsNothing(): void {
		$this->schedule->method('coversUntil')->willReturn(100);
		$this->schedule->method('matching')->willReturn([['objectId' => 'x', 'isPublished' => false]]);
		$this->composer->expects($this->never())->method('compose');

		$sent = $this->service(subscriptions: [['id' => 's', 'subscriberRef' => 'resident-1']], events: [])->run(now: 1_700_000_000);

		self::assertSame(expected: 0, actual: $sent);
		self::assertSame(expected: ['publication-subscription'], actual: $this->savedSchemas());
	}//end testAResidentWithoutPublishedNewsGetsNothing()

	/**
	 * An unknown instance time zone falls back to UTC.
	 *
	 * @return void
	 */
	public function testAnUnknownTimeZoneFallsBackToUtc(): void {
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getSystemValueString')->willReturn('Nowhere/Atlantis');
		$this->config = $config;

		$zones = [];
		$this->schedule->method('coversUntil')->willReturnCallback(
			static function (array $subscription, DateTimeImmutable $now) use (&$zones): int {
				$zones[] = $now->getTimezone()->getName();
				return 0;
			}
		);
		$this->schedule->method('matching')->willReturn([['objectId' => 'x']]);

		$this->service(subscriptions: [['id' => 's']], events: [])->run(now: 1_700_000_000);

		self::assertSame(expected: ['UTC'], actual: $zones);
		self::assertSame(expected: '1970-01-01T00:00:00+00:00', actual: $this->saved[0][1]['lastSentAt']);
	}//end testAnUnknownTimeZoneFallsBackToUtc()

	/**
	 * Entity rows are read with their uuid and owner; rows that are neither
	 * an entity nor an array are empty.
	 *
	 * @return void
	 */
	public function testEntityRowsAreReadWithUuidAndOwner(): void {
		$entity = $this->entityRow(data: ['subscriberRef' => 'resident-1'], uuid: 'sub-uuid');
		$own    = $this->entityRow(data: ['subscriberRef' => 'resident-2', 'id' => 'own-id'], uuid: 'other-uuid');

		$seen = [];
		$this->schedule->method('coversUntil')->willReturnCallback(
			static function (array $subscription) use (&$seen): ?int {
				$seen[] = $subscription;
				return null;
			}
		);
		$this->schedule->method('time')->willReturn(null);

		$this->service(subscriptions: [$entity, $own, 'junk'], events: ['junk'])->run(now: 1_700_000_000);

		self::assertSame(
			expected: [
				['subscriberRef' => 'resident-1', 'id' => 'sub-uuid', '_owner' => 'admin'],
				['subscriberRef' => 'resident-2', 'id' => 'own-id', '_owner' => 'admin'],
				[],
			],
			actual: $seen
		);
	}//end testEntityRowsAreReadWithUuidAndOwner()

	/**
	 * An entity with a given object, uuid and an admin owner.
	 *
	 * @param array<string, mixed> $data The entity's object.
	 * @param string               $uuid The entity's uuid.
	 *
	 * @return object
	 */
	private function entityRow(array $data, string $uuid): object {
		return new class($data, $uuid) {
			/**
			 * @param array<string, mixed> $data The object.
			 * @param string               $uuid The uuid.
			 */
			public function __construct(private readonly array $data, private readonly string $uuid) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return $this->data;
			}

			/**
			 * @return string
			 */
			public function getUuid(): string {
				return $this->uuid;
			}

			/**
			 * @return string
			 */
			public function getOwner(): string {
				return 'admin';
			}
		};
	}//end entityRow()
}//end class
