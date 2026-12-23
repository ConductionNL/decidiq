<?php

/**
 * Tests for WrittenRoundAnswerer::memberOf.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-002-each-entitled-member-answers-from-the-decision-page
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\WrittenRoundAnswerer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A member of a written round is on the electorate list and has a membership entry.
 */
#[CoversClass(WrittenRoundAnswerer::class)]
class WrittenRoundAnswererMemberOfTest extends TestCase {

	/**
	 * A round with ann entitled and holding a membership, and bob entitled without one.
	 *
	 * @return array<string, mixed>
	 */
	private static function round(): array {
		return [
			'electorateUserIds' => ['ann', 'bob', ''],
			'electorate'        => [
				'not a member',
				['userId' => 'bob', 'membership' => ''],
				['userId' => 'ann', 'membership' => 'm-1'],
				['userId' => '', 'membership' => 'm-2'],
			],
		];
	}//end round()

	/**
	 * The entitled user with a membership entry is found.
	 *
	 * @return void
	 */
	public function testAnEntitledMemberWithAMembershipIsFound(): void {
		self::assertSame(expected: ['userId' => 'ann', 'membership' => 'm-1'], actual: WrittenRoundAnswerer::memberOf(round: self::round(), userId: 'ann'));
	}//end testAnEntitledMemberWithAMembershipIsFound()

	/**
	 * No membership, not on the list, or no user id: nobody.
	 *
	 * @return void
	 */
	public function testAnyoneElseIsNotAMember(): void {
		self::assertNull(actual: WrittenRoundAnswerer::memberOf(round: self::round(), userId: 'bob'));
		self::assertNull(actual: WrittenRoundAnswerer::memberOf(round: self::round(), userId: 'carol'));
		self::assertNull(actual: WrittenRoundAnswerer::memberOf(round: self::round(), userId: ''));
	}//end testAnyoneElseIsNotAMember()
}
