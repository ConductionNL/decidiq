<?php

/**
 * Unit tests for NotificationPreferenceService's fail-soft channels and the
 * shapes a save can answer in.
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
 * @spec openspec/specs/user-settings/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\NotificationPreferenceService;
use OCA\Decidiq\Service\OpenRegisterNotificationPreferenceSync;
use OCP\IUserManager;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Decidiq\Service\DelegationWindow;
use OCA\Decidiq\Service\InAppNoticeSender;
use OCA\Decidiq\Support\RegisterOptions;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A failing channel is logged and counts as no delivery; it never throws.
 *
 * @covers \OCA\Decidiq\Service\NotificationPreferenceService
 */
#[UsesClass(DelegationWindow::class)]
#[UsesClass(InAppNoticeSender::class)]
#[UsesClass(RegisterOptions::class)]
class NotificationPreferenceServiceCoverageTest extends TestCase {

	private LoggerInterface&MockObject $logger;

	private INotificationManager&MockObject $notifications;

	private IMailer&MockObject $mailer;

	private IUserManager&MockObject $users;

	private OpenRegisterNotificationPreferenceSync&MockObject $sync;

	/**
	 * Mocks for the logger and the container services.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger        = $this->createMock(originalClassName: LoggerInterface::class);
		$this->notifications = $this->createMock(originalClassName: INotificationManager::class);
		$this->mailer        = $this->createMock(originalClassName: IMailer::class);
		$this->users         = $this->createMock(originalClassName: IUserManager::class);
		$this->sync          = $this->createMock(originalClassName: OpenRegisterNotificationPreferenceSync::class);
	}//end setUp()

	/**
	 * The service with one stored preference row and a save answer.
	 *
	 * @param array<string, mixed> $row   The stored preference
	 * @param mixed                $saved What saveObject answers
	 *
	 * @return NotificationPreferenceService
	 */
	private function service(array $row, mixed $saved=null): NotificationPreferenceService {
		$objects = new class ($row, $saved) {
			/**
			 * @param array<string, mixed> $row   The stored preference
			 * @param mixed                $saved What saveObject answers
			 */
			public function __construct(private array $row, private mixed $saved) {
			}

			/**
			 * @param string $register The register
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}

			/**
			 * @param string $schema The schema
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				return $this;
			}

			/**
			 * @param array<string, mixed> $config The query
			 *
			 * @return list<array<string, mixed>>
			 */
			public function findAll(array $config=[]): array {
				return [$this->row];
			}

			/**
			 * @param mixed ...$args The save arguments
			 *
			 * @return mixed
			 */
			public function saveObject(mixed ...$args): mixed {
				return $this->saved;
			}
		};

		$services = [
			'OCA\OpenRegister\Service\ObjectService' => $objects,
			INotificationManager::class               => $this->notifications,
			'OCP\Mail\IMailer'                        => $this->mailer,
			IUserManager::class                       => $this->users,
		];

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);

		return new NotificationPreferenceService(container: $container, logger: $this->logger, openRegisterSync: $this->sync);
	}//end service()

	/**
	 * A failing in-app notification is logged and not counted.
	 *
	 * @return void
	 */
	public function testAFailingInAppNoticeIsLoggedAndNotCounted(): void {
		$notification = $this->createMock(originalClassName: INotification::class);
		foreach (['setApp', 'setUser', 'setDateTime', 'setObject', 'setSubject'] as $setter) {
			$notification->method($setter)->willReturnSelf();
		}

		$this->notifications->method('createNotification')->willReturn($notification);
		$this->notifications->expects($this->once())->method('notify')->willThrowException(new \InvalidArgumentException('bad notice'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: in-app notification failed',
			['recipientId' => 'jan', 'error' => 'bad notice']
		);

		self::assertSame(
			expected: 0,
			actual: $this->service(row: ['deliveryMethod' => 'in-app'])->dispatch(personId: 'jan', eventType: 'meetingCreated', title: 'T', message: 'M')
		);
	}//end testAFailingInAppNoticeIsLoggedAndNotCounted()

	/**
	 * Without a governance or account address no e-mail is sent.
	 *
	 * @return void
	 */
	public function testNoAddressSendsNoEmail(): void {
		$this->users->method('get')->with('jan')->willReturn(null);
		$this->mailer->expects($this->never())->method('createMessage');
		$this->logger->expects($this->once())->method('debug')->with(
			'Decidiq: no governance email for recipient',
			['recipientId' => 'jan']
		);

		self::assertSame(
			expected: 0,
			actual: $this->service(row: ['deliveryMethod' => 'email'])->dispatch(personId: 'jan', eventType: 'meetingCreated', title: 'T', message: 'M')
		);
	}//end testNoAddressSendsNoEmail()

	/**
	 * A failing mailer is logged and not counted.
	 *
	 * @return void
	 */
	public function testAFailingMailerIsLoggedAndNotCounted(): void {
		$message = $this->createMock(originalClassName: IMessage::class);
		$message->method('setTo')->willReturnSelf();
		$message->method('setSubject')->willReturnSelf();
		$message->method('setPlainBody')->willReturnSelf();
		$this->mailer->method('createMessage')->willReturn($message);
		$this->mailer->expects($this->once())->method('send')->with($message)->willThrowException(new \RuntimeException('smtp down'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: notification email failed',
			['recipientId' => 'jan', 'error' => 'smtp down']
		);

		self::assertSame(
			expected: 0,
			actual: $this->service(row: ['deliveryMethod' => 'email', 'governanceEmail' => 'jan@raad.example'])
				->dispatch(personId: 'jan', eventType: 'meetingCreated', title: 'T', message: 'M')
		);
	}//end testAFailingMailerIsLoggedAndNotCounted()

	/**
	 * A save answering an entity returns its object.
	 *
	 * @return void
	 */
	public function testASavedEntityAnswersItsObject(): void {
		$entity = new class {
			/**
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return ['person' => 'jan', 'deliveryMethod' => 'both'];
			}
		};
		$this->sync->expects($this->once())->method('sync')->with('jan', $this->callback(static fn (array $merged): bool => $merged['deliveryMethod'] === 'both'));

		self::assertSame(
			expected: ['person' => 'jan', 'deliveryMethod' => 'both'],
			actual: $this->service(row: [], saved: $entity)->updatePreference(personId: 'jan', preferences: ['deliveryMethod' => 'both'])
		);
	}//end testASavedEntityAnswersItsObject()

	/**
	 * A save answering a plain object returns it cast to an array.
	 *
	 * @return void
	 */
	public function testASavedPlainObjectIsCastToAnArray(): void {
		$saved         = new \stdClass();
		$saved->person = 'jan';

		self::assertSame(
			expected: ['person' => 'jan'],
			actual: $this->service(row: [], saved: $saved)->updatePreference(personId: 'jan', preferences: [])
		);
	}//end testASavedPlainObjectIsCastToAnArray()
}//end class
