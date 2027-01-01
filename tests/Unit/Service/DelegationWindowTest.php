<?php

/**
 * Unit tests for DelegationWindow: an absence delegation covers today only
 * between its start and its end date (both inclusive), and never without an end.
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

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Decidiq\Service\DelegationWindow;
use PHPUnit\Framework\TestCase;

final class DelegationWindowTest extends TestCase {

	/**
	 * Whether a delegation with the given dates covers 2026-12-15.
	 *
	 * @param array<string, mixed> $pref The stored preference.
	 *
	 * @return bool
	 */
	private function coversMidDecember(array $pref): bool {
		return (new DelegationWindow())->covers($pref, new DateTimeImmutable('2026-12-15 09:30:00'));
	}//end coversMidDecember()

	/**
	 * A delegation without an end date is never honoured, as it must expire by itself.
	 *
	 * @return void
	 */
	public function testNoEndDateIsNeverActive(): void {
		$this->assertFalse($this->coversMidDecember([]));
		$this->assertFalse($this->coversMidDecember(['delegationUntil' => '']));
		$this->assertFalse($this->coversMidDecember(['delegationFrom' => '2026-12-01']));
		$this->assertFalse($this->coversMidDecember(['delegationUntil' => null]));
	}//end testNoEndDateIsNeverActive()

	/**
	 * With an end date in the future and no start date, the delegation is active.
	 *
	 * @return void
	 */
	public function testAFutureEndWithoutAStartIsActive(): void {
		$this->assertTrue($this->coversMidDecember(['delegationUntil' => '2026-12-31']));
	}//end testAFutureEndWithoutAStartIsActive()

	/**
	 * The end date itself still counts, the day after does not.
	 *
	 * @return void
	 */
	public function testTheEndDateIsInclusive(): void {
		$this->assertTrue($this->coversMidDecember(['delegationUntil' => '2026-12-15']));
		$this->assertTrue($this->coversMidDecember(['delegationUntil' => '2026-12-15T23:59:59+00:00']));
		$this->assertFalse($this->coversMidDecember(['delegationUntil' => '2026-12-14']));
	}//end testTheEndDateIsInclusive()

	/**
	 * A start date after today holds the delegation back; today itself counts.
	 *
	 * @return void
	 */
	public function testTheStartDateIsInclusiveAndHoldsBackAFutureStart(): void {
		$this->assertFalse($this->coversMidDecember(['delegationFrom' => '2026-12-16', 'delegationUntil' => '2026-12-31']));
		$this->assertTrue($this->coversMidDecember(['delegationFrom' => '2026-12-15', 'delegationUntil' => '2026-12-31']));
		$this->assertTrue($this->coversMidDecember(['delegationFrom' => '', 'delegationUntil' => '2026-12-31']));
	}//end testTheStartDateIsInclusiveAndHoldsBackAFutureStart()

	/**
	 * Without a clock override the real today is used.
	 *
	 * @return void
	 */
	public function testWithoutAClockOverrideTodayIsUsed(): void {
		$window = new DelegationWindow();
		$today  = (new DateTimeImmutable())->format('Y-m-d');

		$this->assertTrue($window->covers(['delegationUntil' => $today], null));
		$this->assertFalse($window->covers(['delegationUntil' => '2000-01-01'], null));
	}//end testWithoutAClockOverrideTodayIsUsed()

	/**
	 * Only a non-empty string counts as a filled value.
	 *
	 * @return void
	 */
	public function testOnlyANonEmptyStringIsFilled(): void {
		$window = new DelegationWindow();

		$this->assertTrue($window->isFilledString('2026-12-31'));
		$this->assertFalse($window->isFilledString(''));
		$this->assertFalse($window->isFilledString(null));
		$this->assertFalse($window->isFilledString(20261231));
	}//end testOnlyANonEmptyStringIsFilled()
}//end class
