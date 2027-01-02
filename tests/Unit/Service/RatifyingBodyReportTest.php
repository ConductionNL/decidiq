<?php

/**
 * Unit tests for RatifyingBodyReport.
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
 * @spec openspec/changes/archive/2026-11-29-urgent-decisions-register/specs/urgent-decision-procedure/spec.md#requirement-req-021-the-report-to-the-ratifying-body-is-recorded-once
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTime;
use OCA\Decidiq\Service\RatifyingBodyReport;
use OCA\Decidiq\Service\UrgencyWriteGrant;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RatifyingBodyReportTest extends TestCase {

	private function report(?UrgencyWriteGrant $grant = null): RatifyingBodyReport {
		$time = $this->createStub(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2027-01-15 13:45:00'));

		return new RatifyingBodyReport($time, ($grant ?? $this->createStub(UrgencyWriteGrant::class)));

	}//end report()

	public function testAnUrgentUnreportedDecisionIsDue(): void {
		$this->assertTrue($this->report()->isDue(decision: ['isUrgent' => true]));
		$this->assertTrue($this->report()->isDue(decision: ['isUrgent' => true, RatifyingBodyReport::FIELD => '  ']));

	}//end testAnUrgentUnreportedDecisionIsDue()

	public function testAReportedDecisionIsNotDueAgain(): void {
		$decision = ['isUrgent' => true, RatifyingBodyReport::FIELD => '2027-01-02'];

		$this->assertFalse($this->report()->isDue(decision: $decision));

	}//end testAReportedDecisionIsNotDueAgain()

	public function testADecisionThatIsNotUrgentIsNeverDue(): void {
		$this->assertFalse($this->report()->isDue(decision: ['isUrgent' => false]));
		$this->assertFalse($this->report()->isDue(decision: ['isUrgent' => 'true']));
		$this->assertFalse($this->report()->isDue(decision: []));

	}//end testADecisionThatIsNotUrgentIsNeverDue()

	public function testStampedSetsTodayAndDropsTheMetadata(): void {
		$stamped = $this->report()->stamped(decision: ['title' => 'Road closure', 'isUrgent' => true, '@self' => ['id' => 'x']]);

		$this->assertSame(
			['title' => 'Road closure', 'isUrgent' => true, RatifyingBodyReport::FIELD => '2027-01-15'],
			$stamped
		);

	}//end testStampedSetsTodayAndDropsTheMetadata()

	public function testGrantedHoldsTheGrantDuringTheSaveAndRevokesAfter(): void {
		$events = [];
		$grant  = $this->createStub(UrgencyWriteGrant::class);
		$grant->method('grant')->willReturnCallback(function (string $decisionId) use (&$events): void {
			$events[] = 'grant '.$decisionId;
		});
		$grant->method('revoke')->willReturnCallback(function (string $decisionId) use (&$events): void {
			$events[] = 'revoke '.$decisionId;
		});

		$answer = $this->report(grant: $grant)->granted(
			decisionId: 'd-1',
			save: function () use (&$events): string {
				$events[] = 'save';
				return 'saved';
			}
		);

		$this->assertSame('saved', $answer);
		$this->assertSame(['grant d-1', 'save', 'revoke d-1'], $events);

	}//end testGrantedHoldsTheGrantDuringTheSaveAndRevokesAfter()

	public function testGrantedRevokesWhenTheSaveThrows(): void {
		$revoked = [];
		$grant   = $this->createStub(UrgencyWriteGrant::class);
		$grant->method('revoke')->willReturnCallback(function (string $decisionId) use (&$revoked): void {
			$revoked[] = $decisionId;
		});

		try {
			$this->report(grant: $grant)->granted(
				decisionId: 'd-2',
				save: function (): never {
					throw new RuntimeException('save failed');
				}
			);
			$this->fail('The exception must propagate.');
		} catch (RuntimeException $exception) {
			$this->assertSame('save failed', $exception->getMessage());
		}

		$this->assertSame(['d-2'], $revoked);

	}//end testGrantedRevokesWhenTheSaveThrows()
}//end class
