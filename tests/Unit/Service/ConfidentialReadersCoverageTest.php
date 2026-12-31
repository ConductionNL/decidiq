<?php

/**
 * Tests for ConfidentialReaders: removing readers, administrators, the
 * refusals not covered elsewhere, and save failures.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\ConfidentialReaderRefusedException;
use OCA\Decidiq\Kernel\Contracts\ParticipantResolverInterface;
use OCA\Decidiq\Service\ConfidentialReaders;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Portaliq\Event\PortalAccountClaimRequestedEvent;
use OCA\Portaliq\Event\PortalAccountProvisionRequestedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for ConfidentialReaders.
 */
#[CoversClass(\OCA\Decidiq\Service\ConfidentialReaders::class)]
#[UsesClass(\OCA\Decidiq\Exception\ConfidentialReaderRefusedException::class)]
class ConfidentialReadersCoverageTest extends TestCase {

	/**
	 * A BSN that passes the elfproef.
	 */
	private const BSN = '111222333';

	/**
	 * Saved objects as [schema, object, uuid].
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>, 2: ?string}>
	 */
	private array $saved = [];

	/**
	 * The number of findAll() calls.
	 *
	 * @var int
	 */
	private int $finds = 0;

	/**
	 * Logged errors.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $errors = [];

	/**
	 * The service as an administrator, over the given rows.
	 *
	 * @param array<string, array<int, mixed>> $rows      Rows per schema
	 * @param string|null                      $uid       The signed-in user, null for nobody
	 * @param bool                             $saveFails Whether saving throws
	 *
	 * @return ConfidentialReaders
	 */
	private function readers(array $rows, ?string $uid='admin', bool $saveFails=false): ConfidentialReaders {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturnCallback(static fn (string $u): bool => $u === 'admin');
		$groupManager->expects($this->never())->method('isInGroup');

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config=[]) use ($rows): array {
				$this->finds++;
				return ['results' => ($rows[$config['filters']['schema']] ?? [])];
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, $options=null) use ($saveFails): ObjectEntityInterface {
				if ($saveFails === true) {
					throw new \RuntimeException('disk full');
				}

				$this->saved[] = [$options->target->schema, $object, $options->uuid];
				return $this->createMock(ObjectEntityInterface::class);
			}
		);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (Event $event): void {
				if ($event instanceof PortalAccountProvisionRequestedEvent) {
					$event->answer('portal-7', 'pending');
				}

				if ($event instanceof PortalAccountClaimRequestedEvent) {
					$event->answer('ok');
				}
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			function (string $message, array $context=[]): void {
				$this->errors[] = [$message, $context];
			}
		);

		return new ConfidentialReaders(
			objectService: $objects,
			userSession: $session,
			groupManager: $groupManager,
			participants: $this->createMock(ParticipantResolverInterface::class),
			dispatcher: $dispatcher,
			logger: $logger
		);
	}//end readers()

	/**
	 * The refusal of a call.
	 *
	 * @param callable $call The call.
	 *
	 * @return array{status: int, message: string}
	 */
	private static function refusal(callable $call): array {
		try {
			$call();
		} catch (ConfidentialReaderRefusedException $e) {
			return ['status' => $e->getStatus(), 'message' => $e->getMessage()];
		}

		self::fail('The call was not refused.');
	}//end refusal()

	/**
	 * A serialisable row, as OpenRegister returns an entity.
	 *
	 * @param array<string, mixed> $data The row
	 *
	 * @return \JsonSerializable
	 */
	private static function entity(array $data): \JsonSerializable {
		return new class($data) implements \JsonSerializable {
			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $data The row
			 */
			public function __construct(private readonly array $data) {
			}

			/**
			 * The row.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}
		};
	}//end entity()

	/**
	 * An administrator removes a reader; malformed entries are dropped and the item is saved.
	 *
	 * @return void
	 */
	public function testRemoveDropsTheReader(): void {
		$item    = ['@self' => ['id' => 'item-1'], 'public' => false, 'authorisedPersons' => ['a', 'b', '', 7]];
		$readers = $this->readers(rows: ['agenda-item' => ['junk', self::entity($item)]]);

		self::assertSame(['authorisedPersons' => ['b']], $readers->remove(itemId: 'item-1', personId: 'a'));
		self::assertCount(1, $this->saved);
		self::assertSame('agenda-item', $this->saved[0][0]);
		self::assertSame(['b'], $this->saved[0][1]['authorisedPersons']);
		self::assertSame('item-1', $this->saved[0][2]);
	}//end testRemoveDropsTheReader()

	/**
	 * Removing someone who is not a reader saves nothing.
	 *
	 * @return void
	 */
	public function testRemoveOfANonReaderSavesNothing(): void {
		$readers = $this->readers(rows: ['agenda-item' => [['slug' => 'item-1', 'authorisedPersons' => ['b']]]]);

		self::assertSame(['authorisedPersons' => ['b']], $readers->remove(itemId: 'item-1', personId: 'a'));
		self::assertSame([], $this->saved);
	}//end testRemoveOfANonReaderSavesNothing()

	/**
	 * Without a signed-in user the change is 401.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsRefused(): void {
		$readers = $this->readers(rows: [], uid: null);

		self::assertSame(['status' => 401, 'message' => 'Log in to change the readers.'], self::refusal(fn () => $readers->remove(itemId: 'item-1', personId: 'a')));
	}//end testNobodySignedInIsRefused()

	/**
	 * An empty item id finds nothing, without a lookup.
	 *
	 * @return void
	 */
	public function testAnEmptyItemIdIsNotFound(): void {
		$readers = $this->readers(rows: ['agenda-item' => [['id' => '']]]);

		self::assertSame(['status' => 404, 'message' => 'This agenda item was not found.'], self::refusal(fn () => $readers->remove(itemId: '', personId: 'a')));
		self::assertSame(0, $this->finds);
	}//end testAnEmptyItemIdIsNotFound()

	/**
	 * An unknown person is 404 and an unknown identity type is 422.
	 *
	 * @return void
	 */
	public function testAddRefusals(): void {
		$readers = $this->readers(rows: ['agenda-item' => [['uuid' => 'item-1', 'public' => false]], 'person' => [['id' => 'p-1']]]);

		self::assertSame(
			['status' => 404, 'message' => 'This person was not found.'],
			self::refusal(fn () => $readers->add(itemId: 'item-1', personId: 'p-9', identityType: 'bsn', number: self::BSN))
		);
		self::assertSame(
			['status' => 422, 'message' => 'Give a BSN or a KvK number.'],
			self::refusal(fn () => $readers->add(itemId: 'item-1', personId: 'p-1', identityType: 'passport', number: 'X1'))
		);
		self::assertSame([], $this->saved);
	}//end testAddRefusals()

	/**
	 * An existing reader is not added twice.
	 *
	 * @return void
	 */
	public function testAddKeepsAnExistingReaderOnce(): void {
		$readers = $this->readers(rows: ['agenda-item' => [['id' => 'item-1', 'public' => false, 'authorisedPersons' => ['p-1']]], 'person' => [['id' => 'p-1']]]);

		$result = $readers->add(itemId: 'item-1', personId: 'p-1', identityType: 'kvk', number: '1234 5678');
		self::assertSame(['authorisedPersons' => ['p-1'], 'person' => 'p-1'], $result);
		self::assertSame('portal-7', $this->saved[0][1]['portalAccountRef']);
	}//end testAddKeepsAnExistingReaderOnce()

	/**
	 * A failing save is logged and refused with 500.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsRefused(): void {
		$readers = $this->readers(rows: ['agenda-item' => [['id' => 'item-1', 'authorisedPersons' => ['a']]]], saveFails: true);

		self::assertSame(['status' => 500, 'message' => 'The readers could not be saved.'], self::refusal(fn () => $readers->remove(itemId: 'item-1', personId: 'a')));
		self::assertSame([['Decidiq: a confidential reader change could not be saved', ['schema' => 'agenda-item', 'exception' => 'disk full']]], $this->errors);
	}//end testAFailingSaveIsRefused()
}//end class
