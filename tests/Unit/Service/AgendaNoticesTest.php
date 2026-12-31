<?php

/**
 * Tests for AgendaNotices: a failed delivery is logged and the next
 * recipient is still told.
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

use OCA\Decidiq\Service\AgendaNotices;
use OCA\Decidiq\Service\NotificationPreferenceService;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Delivery of agenda notices.
 */
#[CoversClass(\OCA\Decidiq\Service\AgendaNotices::class)]
class AgendaNoticesTest extends TestCase {

	/**
	 * A failing recipient is logged with the reason; the others still get the notice.
	 *
	 * @return void
	 */
	public function testAFailedDeliveryIsLoggedAndTheNextRecipientIsTold(): void {
		$told = [];
		$preferences = $this->createMock(NotificationPreferenceService::class);
		$preferences->expects($this->exactly(3))->method('dispatch')->willReturnCallback(
			function (string $personId, string $eventType, string $title, string $message, string $deepLink='', ?array $inApp=null, array $attachments=[]) use (&$told): int {
				if ($personId === 'bob') {
					throw new \RuntimeException('mail down');
				}

				$told[] = [$personId, $eventType, $title, $deepLink, $inApp['subject']];
				return 1;
			}
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params=[]): string => vsprintf($text, $params));
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Failed to send agenda notification to user {userId}: {error}',
			['userId' => 'bob', 'error' => 'mail down']
		);

		(new AgendaNotices(preferences: $preferences, l10nFactory: $factory, logger: $logger))->send(
			notice: ['meetingId' => 'm-1', 'meeting' => ['title' => 'Raad'], 'subject' => 'agenda_published'],
			recipients: static fn (): array => ['ann', 'bob', 'cas']
		);

		$this->assertSame(
			[
				['ann', 'agendaChanged', 'The agenda of Raad was published', '/meetings/m-1', 'agenda_published'],
				['cas', 'agendaChanged', 'The agenda of Raad was published', '/meetings/m-1', 'agenda_published'],
			],
			$told
		);
	}//end testAFailedDeliveryIsLoggedAndTheNextRecipientIsTold()
}//end class
