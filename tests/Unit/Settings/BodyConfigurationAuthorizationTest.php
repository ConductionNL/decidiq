<?php

/**
 * Who may read and change a body's governance configuration, as the merged register ships it.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The configuration decides how agenda items and written rounds work for everyone, so a plain member
 * may read it but never create, change or delete it. OpenRegister's evaluator is not loaded in this
 * suite; the live 403 for a member and 200 for the chair is the Newman request of the same story.
 */
#[CoversNothing]
class BodyConfigurationAuthorizationTest extends TestCase {

	/**
	 * The three write actions.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function writeActions(): array {
		return ['create' => ['create'], 'update' => ['update'], 'delete' => ['delete']];

	}//end writeActions()

	/**
	 * Every write admits the administrators, the secretariat and the chair or secretary of the body, and no other member.
	 *
	 * @param string $action The write action.
	 *
	 * @return void
	 */
	#[DataProvider('writeActions')]
	public function testOnlyTheChairTheSecretaryAndStaffMayWrite(string $action): void {
		$rules = MergedRegisterSchema::forSlug(slug: 'body-governance-configuration')['authorization'][$action];

		self::assertSame(expected: ['decidiq-administrators', 'decidesk-administrators', 'decidiq-secretariat'], actual: array_slice($rules, 0, 3));
		self::assertCount(expectedCount: 4, haystack: $rules);
		$memberRule = $rules[3];
		self::assertSame(expected: 'authenticated', actual: $memberRule['group']);
		$participant = $memberRule['match']['governanceBody']['$memberOf'];
		self::assertSame(expected: 'participant', actual: $participant['schema']);
		self::assertSame(expected: ['$in' => ['chair', 'secretary']], actual: $participant['where']['role']);

	}//end testOnlyTheChairTheSecretaryAndStaffMayWrite()

	/**
	 * Every member of the body still reads the configuration, with no role condition.
	 *
	 * @return void
	 */
	public function testAMemberOfTheBodyStillReadsIt(): void {
		$rules = MergedRegisterSchema::forSlug(slug: 'body-governance-configuration')['authorization']['read'];
		$participant = $rules[3]['match']['governanceBody']['$memberOf'];

		self::assertSame(expected: ['decidiq-administrators', 'decidesk-administrators', 'decidiq-secretariat'], actual: array_slice($rules, 0, 3));
		self::assertArrayNotHasKey(key: 'where', array: $participant);

	}//end testAMemberOfTheBodyStillReadsIt()

}//end class
