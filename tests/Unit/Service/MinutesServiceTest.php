<?php

/**
 * MinutesService::notifyApproversOnSubmit when there is nobody to tell:
 * unknown minutes, minutes without a meeting, and a failing lookup.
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

use OCA\Decidiq\Service\MinutesContextResolver;
use OCA\Decidiq\Service\MinutesService;
use OCA\Decidiq\Service\NotificationPreferenceService;
use OCA\Decidiq\Service\ParticipantResolver;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Decidiq\Service\MinutesService::class)]
class MinutesServiceTest extends TestCase {

	/** @var MinutesContextResolver&MockObject */
	private MinutesContextResolver&MockObject $context;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface&MockObject $logger;

	/** @var NotificationPreferenceService&MockObject */
	private NotificationPreferenceService&MockObject $preferences;

	/**
	 * Fresh mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->context     = $this->createMock(MinutesContextResolver::class);
		$this->logger      = $this->createMock(LoggerInterface::class);
		$this->preferences = $this->createMock(NotificationPreferenceService::class);
		$this->preferences->expects($this->never())->method('dispatch');
	}//end setUp()

	/**
	 * The service.
	 *
	 * @return MinutesService
	 */
	private function service(): MinutesService {
		return new MinutesService(
			logger: $this->logger,
			context: $this->context,
			participantResolver: $this->createMock(ParticipantResolver::class),
			preferences: $this->preferences,
			l10n: $this->createMock(IL10N::class),
		);
	}//end service()

	/**
	 * Unknown minutes notify nobody and are logged as a warning.
	 *
	 * @return void
	 */
	public function testUnknownMinutesNotifyNobody(): void {
		$this->context->method('findMinutes')->with('min-404')->willReturn(null);
		$this->logger->expects($this->once())->method('warning')->with('Minutes not found: min-404');

		$this->assertSame(0, $this->service()->notifyApproversOnSubmit('min-404'));
	}//end testUnknownMinutesNotifyNobody()

	/**
	 * Minutes without a meeting have no approver to tell.
	 *
	 * @return void
	 */
	public function testMinutesWithoutMeetingNotifyNobody(): void {
		$this->context->method('findMinutes')->willReturn(['title' => 'Notulen']);
		$this->context->method('linkedMeetingId')->willReturn(null);
		$this->logger->expects($this->once())->method('info')->with('No meeting linked to Minutes min-1');
		$this->logger->expects($this->never())->method('error');

		$this->assertSame(0, $this->service()->notifyApproversOnSubmit('min-1'));
	}//end testMinutesWithoutMeetingNotifyNobody()

	/**
	 * A failing lookup is logged and notifies nobody.
	 *
	 * @return void
	 */
	public function testAFailingLookupIsLogged(): void {
		$this->context->method('findMinutes')->willThrowException(new RuntimeException('register offline'));
		$this->logger->expects($this->once())->method('error')->with('MinutesService::notifyApproversOnSubmit failed: register offline');

		$this->assertSame(0, $this->service()->notifyApproversOnSubmit('min-1'));
	}//end testAFailingLookupIsLogged()
}//end class
