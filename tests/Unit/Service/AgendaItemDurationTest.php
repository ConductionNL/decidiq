<?php

/**
 * Agenda Item Duration Test
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AgendaItemDuration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A member's duration is kept as whole minutes only when it is a positive, finite number of at most a day.
 *
 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
 */
#[CoversClass(AgendaItemDuration::class)]
final class AgendaItemDurationTest extends TestCase {
	/**
	 * Values that are kept, with the minutes they become.
	 *
	 * @return array<string, array{mixed, int}>
	 */
	public static function keptValues(): array {
		return [
			'numeric string'   => ['15', 15],
			'fraction rounded' => [7.5, 8],
			'one day'          => [1440, 1440],
		];
	}//end keptValues()

	/**
	 * Values that leave the duration out.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function refusedValues(): array {
		return [
			'zero'             => [0],
			'negative'         => [-5],
			'text'             => ['soon'],
			'null'             => [null],
			'infinite'         => ['1e999'],
			'huge exponent'    => ['1e30'],
			'more than a day'  => [1441],
		];
	}//end refusedValues()

	/**
	 * A positive duration of at most a day is kept in whole minutes, rounded up.
	 *
	 * @param mixed $value   The request's value.
	 * @param int   $minutes The expected minutes.
	 *
	 * @return void
	 */
	#[DataProvider('keptValues')]
	public function testAPositiveDurationIsKept(mixed $value, int $minutes): void {
		self::assertSame(expected: $minutes, actual: (new AgendaItemDuration(value: $value))->minutes());
	}//end testAPositiveDurationIsKept()

	/**
	 * A value that is no positive, finite number of at most a day is left out.
	 *
	 * @param mixed $value The request's value.
	 *
	 * @return void
	 */
	#[DataProvider('refusedValues')]
	public function testAnyOtherValueIsLeftOut(mixed $value): void {
		self::assertNull(actual: (new AgendaItemDuration(value: $value))->minutes());
	}//end testAnyOtherValueIsLeftOut()
}//end class
