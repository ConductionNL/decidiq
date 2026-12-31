<?php

/**
 * Unit tests for InAppNoticeSender: an in-app notice is sent as decidiq with
 * the given subject and object, defaults fill what is missing, and a failure
 * is logged and counted as 0 instead of thrown.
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
 * @spec openspec/specs/decidesk-notifications/spec.md#requirement-req-acn-002-preference-aware-in-app-notices-are-sent-as-decidiq
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Service\InAppNoticeSender;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class InAppNoticeSenderTest extends TestCase {

	/**
	 * A notification that records what is set on it.
	 *
	 * @return INotification
	 */
	private function notification(): INotification {
		$notification = $this->createMock(INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setUser')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->method('setObject')->willReturnSelf();
		$notification->method('setSubject')->willReturnSelf();

		return $notification;
	}//end notification()

	/**
	 * A given notice is sent as decidiq to the recipient with its subject, parameters and object.
	 *
	 * @return void
	 */
	public function testANoticeIsSentAsDecidiqWithItsOwnParts(): void {
		$notification = $this->notification();
		$notification->expects($this->once())->method('setApp')->with(AppIdentity::APP_ID);
		$notification->expects($this->once())->method('setUser')->with('alice');
		$notification->expects($this->once())->method('setObject')->with('meeting', 'm-1');
		$notification->expects($this->once())->method('setSubject')->with('meeting_started', ['title' => 'Board']);

		$manager = $this->createMock(IManager::class);
		$manager->method('createNotification')->willReturn($notification);
		$manager->expects($this->once())->method('notify')->with($notification);

		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($manager);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$sent = (new InAppNoticeSender($container, $logger))->send(
			'alice',
			['subject' => 'meeting_started', 'parameters' => ['title' => 'Board'], 'objectType' => 'meeting', 'objectId' => 'm-1']
		);

		$this->assertSame(1, $sent);
	}//end testANoticeIsSentAsDecidiqWithItsOwnParts()

	/**
	 * A notice without parts gets the default subject and the recipient as its object.
	 *
	 * @return void
	 */
	public function testMissingPartsGetDefaults(): void {
		$notification = $this->notification();
		$notification->expects($this->once())->method('setObject')->with('decidiq', 'bob');
		$notification->expects($this->once())->method('setSubject')->with('decidiq_message', []);

		$manager = $this->createStub(IManager::class);
		$manager->method('createNotification')->willReturn($notification);

		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($manager);

		$sent = (new InAppNoticeSender($container, $this->createStub(LoggerInterface::class)))->send('bob', []);

		$this->assertSame(1, $sent);
	}//end testMissingPartsGetDefaults()

	/**
	 * A failing manager is logged as a warning and counted as 0, never thrown.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedAndCountedAsZero(): void {
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no notification manager'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with(
				'Decidiq: in-app notification failed',
				['recipientId' => 'carol', 'error' => 'no notification manager']
			);

		$sent = (new InAppNoticeSender($container, $logger))->send('carol', ['subject' => 'x']);

		$this->assertSame(0, $sent);
	}//end testAFailureIsLoggedAndCountedAsZero()
}//end class
