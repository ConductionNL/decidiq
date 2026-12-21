<?php

/**
 * Unit tests for ApiDateRange.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Controller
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

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\ApiDateRange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The `[gte]` / `[lte]` date range filter of the public REST list resources.
 *
 * @spec openspec/specs/p4-integration/spec.md#requirement-req-api-002
 */
class ApiDateRangeTest extends TestCase {

	/**
	 * Raw query values and the range they parse to.
	 *
	 * @return array<string, array{0: mixed, 1: array<string, string>|null}>
	 */
	public static function rangeCases(): array {
		return [
			'not a range'           => ['2026-06-01', null],
			'empty range'           => [[], null],
			'unknown operator'      => [['gt' => '2026-06-01'], null],
			'not a calendar day'    => [['gte' => '2026-02-30'], null],
			'not a date'            => [['gte' => 'yesterday'], null],
			'a bound that is a list' => [['gte' => ['2026-06-01']], null],
			'whole upper day'       => [['gte' => '2026-06-01', 'lte' => '2026-06-30'], ['gte' => '2026-06-01', 'lte' => '2026-06-30T23:59:59']],
			'date-time kept'        => [['lte' => '2026-06-30T19:30:00Z'], ['lte' => '2026-06-30T19:30:00Z']],
			'lower day not widened' => [['gte' => '2026-06-30'], ['gte' => '2026-06-30']],
		];
	}//end rangeCases()

	/**
	 * A malformed range is refused as a whole; a date-only upper bound covers that day.
	 *
	 * @param mixed                      $value    The raw query value.
	 * @param array<string, string>|null $expected The parsed range.
	 *
	 * @return void
	 */
	#[DataProvider('rangeCases')]
	public function testParse(mixed $value, ?array $expected): void {
		self::assertSame($expected, (new ApiDateRange())->parse(value: $value));
	}//end testParse()
}//end class
