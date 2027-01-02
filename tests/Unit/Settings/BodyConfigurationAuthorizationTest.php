<?php

/**
 * Body Configuration Authorization Test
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
use PHPUnit\Framework\TestCase;

/**
 * The merged register keeps a body's governance configuration away from ordinary signed-in users:
 * only the staff and the body's chair and secretary change it, and only the staff and the body's members read it.
 *
 * @spec openspec/changes/body-configuration-authorization/specs/generic-body-configuration/spec.md#requirement-only-the-chair-the-secretary-or-an-administrator-changes-a-bodys-configuration
 */
class BodyConfigurationAuthorizationTest extends TestCase {

	private const STAFF = ['decidiq-administrators', 'decidesk-administrators', 'decidiq-secretariat'];

	/**
	 * The configuration's authorization block, as OpenRegister imports it.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	private static function authorization(): array {
		return (array)(MergedRegisterSchema::forSlug(slug: 'body-governance-configuration')['authorization'] ?? []);
	}//end authorization()

	/**
	 * Create, update and delete admit the staff and the chair and secretary of the named body, and nobody else.
	 *
	 * @return void
	 */
	public function testOnlyTheStaffAndTheBodysChairAndSecretaryChangeIt(): void {
		$authorization = self::authorization();

		foreach (['create', 'update', 'delete'] as $action) {
			$rules = ($authorization[$action] ?? []);
			self::assertSame(expected: self::STAFF, actual: array_slice($rules, 0, 3), message: $action);
			self::assertCount(expectedCount: 5, haystack: $rules, message: $action);
			self::assertNotContains(needle: 'authenticated', haystack: $rules, message: $action);

			$participant = $rules[3]['match']['governanceBody']['$memberOf'];
			self::assertSame(expected: 'authenticated', actual: $rules[3]['group']);
			self::assertSame(expected: 'participant', actual: $participant['schema']);
			self::assertSame(expected: 'nextcloudUserId', actual: $participant['match']);
			self::assertSame(expected: ['role' => ['$in' => ['chair', 'secretary']]], actual: $participant['where']);

			$membership = $rules[4]['match']['governanceBody']['$memberOf'];
			self::assertSame(expected: 'membership', actual: $membership['schema']);
			self::assertSame(expected: ['from' => 'startDate', 'until' => 'endDate'], actual: $membership['current']);
			self::assertSame(expected: ['role' => ['$in' => ['chair', 'secretary']]], actual: $membership['where']);
		}
	}//end testOnlyTheStaffAndTheBodysChairAndSecretaryChangeIt()

	/**
	 * Changing the configuration uses the same body-role match as creating an agenda item.
	 *
	 * @return void
	 */
	public function testTheRoleMatchIsTheAgendaItemCreateRule(): void {
		$agendaItemCreate = MergedRegisterSchema::forSlug(slug: 'agenda-item')['authorization']['create'];

		self::assertSame(expected: $agendaItemCreate, actual: self::authorization()['update']);
	}//end testTheRoleMatchIsTheAgendaItemCreateRule()

	/**
	 * Read and list admit the staff and any member of the body, whatever their role, and no other signed-in user.
	 *
	 * @return void
	 */
	public function testTheBodysMembersStillReadIt(): void {
		$authorization = self::authorization();

		foreach (['read', 'list'] as $action) {
			$rules = ($authorization[$action] ?? []);
			self::assertSame(expected: self::STAFF, actual: array_slice($rules, 0, 3), message: $action);
			self::assertCount(expectedCount: 5, haystack: $rules, message: $action);
			self::assertNotContains(needle: 'authenticated', haystack: $rules, message: $action);
			self::assertNotContains(needle: 'public', haystack: $rules, message: $action);

			self::assertSame(expected: 'participant', actual: $rules[3]['match']['governanceBody']['$memberOf']['schema']);
			self::assertArrayNotHasKey(key: 'where', array: $rules[3]['match']['governanceBody']['$memberOf']);
			self::assertSame(expected: 'membership', actual: $rules[4]['match']['governanceBody']['$memberOf']['schema']);
			self::assertArrayNotHasKey(key: 'where', array: $rules[4]['match']['governanceBody']['$memberOf']);
		}
	}//end testTheBodysMembersStillReadIt()

	/**
	 * The schema version moves past every earlier fragment, so OpenRegister re-imports the rule.
	 *
	 * @return void
	 */
	public function testTheVersionMovesSoTheRuleIsImported(): void {
		$version = (string)MergedRegisterSchema::forSlug(slug: 'body-governance-configuration')['version'];

		self::assertTrue(version_compare($version, '0.6.0', '>='), 'version ' . $version);
	}//end testTheVersionMovesSoTheRuleIsImported()
}//end class
