<?php

/**
 * Unit tests for MotionNotifier: best-effort motion notifications.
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

use OCA\Decidiq\Service\MotionNotifier;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for MotionNotifier.
 */
#[CoversClass(\OCA\Decidiq\Service\MotionNotifier::class)]
class MotionNotifierTest extends TestCase {

	/**
	 * The notification is addressed to the user, about the motion, with the subject.
	 *
	 * @return void
	 */
	public function testNotifySendsTheMotionNotification(): void {
		$notification = $this->createMock(INotification::class);
		$notification->expects($this->once())->method('setApp')->with('decidiq')->willReturnSelf();
		$notification->expects($this->once())->method('setUser')->with('alice')->willReturnSelf();
		$notification->expects($this->once())->method('setDateTime')->with($this->isInstanceOf(\DateTime::class))->willReturnSelf();
		$notification->expects($this->once())->method('setObject')->with('motion', 'motion-1')->willReturnSelf();
		$notification->expects($this->once())->method('setSubject')->with('motion_cosign_requested', ['title' => 'M'])->willReturnSelf();

		$manager = $this->createMock(IManager::class);
		$manager->method('createNotification')->willReturn($notification);
		$manager->expects($this->once())->method('notify')->with($notification);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(IManager::class)->willReturn($manager);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		(new MotionNotifier(container: $container, logger: $logger))
			->notify('alice', 'motion-1', ['subject' => 'motion_cosign_requested', 'parameters' => ['title' => 'M'], 'failureLog' => 'failed: ']);
	}//end testNotifySendsTheMotionNotification()

	/**
	 * A failure is logged with the caller's prefix and never escapes.
	 *
	 * @return void
	 */
	public function testNotifyFailureIsLogged(): void {
		$error     = new RuntimeException('no manager');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException($error);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with('Co-sign notification failed: no manager', ['exception' => $error]);

		(new MotionNotifier(container: $container, logger: $logger))
			->notify('alice', 'motion-1', ['subject' => 's', 'parameters' => [], 'failureLog' => 'Co-sign notification failed: ']);
	}//end testNotifyFailureIsLogged()

}//end class
