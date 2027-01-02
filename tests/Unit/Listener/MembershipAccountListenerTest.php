<?php

/**
 * Unit tests for MembershipAccountListener.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Listener;

use OCA\Decidiq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Decidiq\Listener\MembershipAccountListener;
use OCA\Decidiq\Service\MembershipAccounts;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A membership carries its person's account, whatever the request sent (REQ-GBD-014).
 */
#[CoversClass(MembershipAccountListener::class)]
class MembershipAccountListenerTest extends TestCase {

	/**
	 * The account copier.
	 *
	 * @var MembershipAccounts&MockObject
	 */
	private MembershipAccounts&MockObject $accounts;

	/**
	 * The listener under test.
	 *
	 * @var MembershipAccountListener
	 */
	private MembershipAccountListener $listener;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the listener; an entity's schema is the `schema` key of its payload.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->accounts = $this->createMock(MembershipAccounts::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$schemas        = $this->createMock(ListenerSchemaResolverInterface::class);
		$schemas->method('matchesSchema')->willReturnCallback(
			static fn (?object $entity, string $expectedSlug, array $row=[]): bool => ($row['schema'] ?? '') === $expectedSlug
		);
		$this->listener = new MembershipAccountListener(accounts: $this->accounts, schemaResolver: $schemas, logger: $this->logger);
	}//end setUp()

	/**
	 * A new membership gets its person's account, replacing what the request sent.
	 *
	 * @return void
	 */
	public function testANewMembershipGetsItsPersonsAccount(): void {
		$this->accounts->method('correctionFor')->willReturn(['account' => 'remco']);

		$event = new ObjectCreatingEvent($this->entity(uuid: 'ms-1', payload: ['schema' => 'membership', 'person' => 'p-remco', 'nextcloudUserId' => 'mallory']));
		$this->listener->handle($event);

		self::assertSame(['nextcloudUserId' => 'remco'], $event->getModifiedData());
	}//end testANewMembershipGetsItsPersonsAccount()

	/**
	 * An update that already carries the account is left alone, and so is another schema.
	 *
	 * @return void
	 */
	public function testACorrectMembershipOrOtherSchemaIsLeftAlone(): void {
		$this->accounts->expects(self::once())->method('correctionFor')->willReturn(null);

		$row     = ['schema' => 'membership', 'person' => 'p-remco', 'nextcloudUserId' => 'remco'];
		$updated = new ObjectUpdatingEvent($this->entity(uuid: 'ms-1', payload: $row), $this->entity(uuid: 'ms-1', payload: $row));
		$this->listener->handle($updated);
		$other = new ObjectCreatingEvent($this->entity(uuid: 'x-1', payload: ['schema' => 'meeting']));
		$this->listener->handle($other);

		self::assertSame([], $updated->getModifiedData());
		self::assertSame([], $other->getModifiedData());
	}//end testACorrectMembershipOrOtherSchemaIsLeftAlone()

	/**
	 * A saved person is passed on to their memberships; a membership save is not.
	 *
	 * @return void
	 */
	public function testASavedPersonPassesTheirAccountOn(): void {
		$calls = [];
		$this->accounts->method('syncPerson')->willReturnCallback(
			function (string $personId, array $person) use (&$calls): void {
				$calls[] = [$personId, ($person['nextcloudUserId'] ?? null)];
			}
		);

		$this->listener->handle(new ObjectUpdatedEvent($this->entity(uuid: 'p-remco', payload: ['schema' => 'person', 'nextcloudUserId' => ' remco '])));
		$this->listener->handle(new ObjectCreatedEvent($this->entity(uuid: 'p-new', payload: ['schema' => 'person'])));
		$this->listener->handle(new ObjectCreatedEvent($this->entity(uuid: 'ms-1', payload: ['schema' => 'membership'])));

		self::assertSame([['p-remco', ' remco '], ['p-new', null]], $calls);
	}//end testASavedPersonPassesTheirAccountOn()

	/**
	 * A failed copy is logged, not thrown, so the save goes on.
	 *
	 * @return void
	 */
	public function testAFailedCopyIsLogged(): void {
		$this->accounts->method('syncPerson')->willThrowException(new RuntimeException('register down'));
		$this->logger->expects(self::once())->method('warning');

		$this->listener->handle(new ObjectUpdatedEvent($this->entity(uuid: 'p-remco', payload: ['schema' => 'person'])));
	}//end testAFailedCopyIsLogged()

	/**
	 * When the person cannot be read, a membership is saved without an account, not with the one the request sent.
	 *
	 * @return void
	 */
	public function testAFailedLookupClearsTheSentAccount(): void {
		$this->accounts->method('correctionFor')->willThrowException(new RuntimeException('register down'));
		$this->logger->expects(self::once())->method('warning');

		$event = new ObjectCreatingEvent($this->entity(uuid: 'ms-1', payload: ['schema' => 'membership', 'person' => 'p-remco', 'nextcloudUserId' => 'mallory']));
		$this->listener->handle($event);

		self::assertSame(['nextcloudUserId' => null], $event->getModifiedData());
	}//end testAFailedLookupClearsTheSentAccount()

	/**
	 * An object entity with the uuid and payload.
	 *
	 * @param string               $uuid    The uuid
	 * @param array<string, mixed> $payload The payload
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $uuid, array $payload): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($payload);
		return $entity;
	}//end entity()
}//end class
