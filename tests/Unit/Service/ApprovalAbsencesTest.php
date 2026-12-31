<?php

/**
 * Unit tests for ApprovalAbsences: who stands in for an approver who is away.
 *
 * @spec openspec/specs/decision-route/spec.md#requirement-req-ras-001-a-substitute-approves-while-someone-is-away
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Decidiq\Service\ApprovalAbsences;
use OCA\Decidiq\Service\NotificationPreferenceService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Decidiq\Service\ApprovalAbsences::class)]
class ApprovalAbsencesTest extends TestCase {

	/**
	 * Preferences answering $delegate for every person.
	 *
	 * @param string|null|RuntimeException $delegate The answer.
	 *
	 * @return NotificationPreferenceService The preferences.
	 */
	private function preferences(string|null|RuntimeException $delegate): NotificationPreferenceService {
		$preferences = $this->createMock(NotificationPreferenceService::class);
		$call        = $preferences->method('getActiveDelegate');
		if ($delegate instanceof RuntimeException) {
			$call->willThrowException($delegate);
		} else {
			$call->willReturn($delegate);
		}

		return $preferences;
	}//end preferences()

	public function testTheDelegateOfAnAbsentPersonStandsIn(): void {
		$now         = new DateTimeImmutable('2026-12-08T09:00:00Z');
		$preferences = $this->createMock(NotificationPreferenceService::class);
		$preferences->expects($this->once())->method('getActiveDelegate')->with('anna', $now)->willReturn(' bert ');

		$this->assertSame('bert', (new ApprovalAbsences($preferences))->absenceDelegateOf(' anna ', $now));
	}//end testTheDelegateOfAnAbsentPersonStandsIn()

	public function testNobodyStandsInWithoutPreferencesOrPerson(): void {
		$now = new DateTimeImmutable();
		$this->assertNull((new ApprovalAbsences())->absenceDelegateOf('anna', $now));

		$preferences = $this->createMock(NotificationPreferenceService::class);
		$preferences->expects($this->never())->method('getActiveDelegate');
		$this->assertNull((new ApprovalAbsences($preferences))->absenceDelegateOf('  ', $now));
	}//end testNobodyStandsInWithoutPreferencesOrPerson()

	public function testNoDelegateOrTheSamePersonIsNoStandIn(): void {
		$now = new DateTimeImmutable();
		$this->assertNull((new ApprovalAbsences($this->preferences(null)))->absenceDelegateOf('anna', $now));
		$this->assertNull((new ApprovalAbsences($this->preferences(' ')))->absenceDelegateOf('anna', $now));
		$this->assertNull((new ApprovalAbsences($this->preferences('anna')))->absenceDelegateOf('anna', $now));
	}//end testNoDelegateOrTheSamePersonIsNoStandIn()

	public function testAnUnreadableAbsenceIsLoggedAndReadsAsPresent(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Decidiq: could not read the absence of an approver',
			['actor' => 'anna', 'reason' => 'store down']
		);

		$absences = new ApprovalAbsences($this->preferences(new RuntimeException('store down')), $logger);

		$this->assertNull($absences->absenceDelegateOf('anna', new DateTimeImmutable()));
		$this->assertNull((new ApprovalAbsences($this->preferences(new RuntimeException('x'))))->absenceDelegateOf('anna', new DateTimeImmutable()));
	}//end testAnUnreadableAbsenceIsLoggedAndReadsAsPresent()
}//end class
