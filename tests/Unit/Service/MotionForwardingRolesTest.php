<?php

/**
 * Tests for MotionForwardingRoles.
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

use InvalidArgumentException;
use OCA\Decidiq\Service\MotionForwardingRoles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Reading and writing the "Doorzending" setting.
 *
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
 */
#[CoversClass(MotionForwardingRoles::class)]
class MotionForwardingRolesTest extends TestCase {

	/**
	 * Stored values and the roles they grant.
	 *
	 * @return array<string, array{0: string, 1: array<string>}>
	 */
	public static function storedValues(): array {
		return [
			'unset keeps chair and secretary' => ['', ['chair', 'secretary']],
			'blank keeps chair and secretary' => ['  ', ['chair', 'secretary']],
			'chair and secretary'             => ['["chair","secretary"]', ['chair', 'secretary']],
			'all three'                       => ['["member","chair","secretary"]', ['chair', 'secretary', 'member']],
			'duplicates once'                 => ['["member","member"]', ['member']],
			'empty list grants nobody'        => ['[]', []],
			'unknown role grants nobody'      => ['["chair","admin"]', []],
			'object grants nobody'            => ['{"chair":true}', []],
			'not json grants nobody'          => ['chair', []],
			'number grants nobody'            => ['[1]', []],
		];

	}//end storedValues()

	/**
	 * Parse every stored shape, failing closed on anything not a list of known roles.
	 *
	 * @param string        $raw      The stored value.
	 * @param array<string> $expected The roles granted.
	 *
	 * @return void
	 */
	#[DataProvider('storedValues')]
	public function testParse(string $raw, array $expected): void {
		self::assertSame($expected, MotionForwardingRoles::parse(raw: $raw));

	}//end testParse()

	/**
	 * Scenario: Admin restricts motion forwarding to chair and secretary.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#scenario-admin-restricts-motion-forwarding-to-chair-and-secretary
	 *
	 * @return void
	 */
	public function testEncodeChairAndSecretary(): void {
		self::assertSame('["chair","secretary"]', MotionForwardingRoles::encode(roles: ['secretary', 'chair']));

	}//end testEncodeChairAndSecretary()

	/**
	 * Scenario: Admin permits all members to forward motions.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#scenario-admin-permits-all-members-to-forward-motions
	 *
	 * @return void
	 */
	public function testEncodeAllThree(): void {
		$stored = MotionForwardingRoles::encode(roles: ['chair', 'secretary', 'member']);

		self::assertSame('["chair","secretary","member"]', $stored);
		self::assertSame(['chair', 'secretary', 'member'], MotionForwardingRoles::parse(raw: $stored));

	}//end testEncodeAllThree()

	/**
	 * An unknown role is refused rather than stored.
	 *
	 * @return void
	 */
	public function testEncodeRefusesUnknownRole(): void {
		$this->expectException(InvalidArgumentException::class);

		MotionForwardingRoles::encode(roles: ['chair', 'observer']);

	}//end testEncodeRefusesUnknownRole()
}//end class
