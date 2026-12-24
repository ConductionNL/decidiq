<?php

/**
 * Unit tests for RoleGroupMapping's tolerance of malformed configuration.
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
 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-prr-001-administrators-see-and-map-rights-per-record-type
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\RoleGroupMapping;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Malformed input to RoleGroupMapping is skipped, never fatal.
 *
 *
 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-prr-001-administrators-see-and-map-rights-per-record-type
 */
#[CoversClass(\OCA\Decidiq\Service\RoleGroupMapping::class)]
class RoleGroupMappingCoverageTest extends TestCase {

	/**
	 * A role mapped to a non-list maps no groups.
	 *
	 * @return void
	 */
	public function testNormaliseDropsANonListRole(): void {
		$this->assertSame(
			['administrators' => [], 'secretariat' => ['griffie'], 'publication-flow' => []],
			(new RoleGroupMapping())->normalise(['administrators' => 'admins', 'secretariat' => ['griffie', ' griffie ']])
		);
	}//end testNormaliseDropsANonListRole()

	/**
	 * Rewriting skips non-list sections and non-list actions, and copies plain rules.
	 *
	 * @return void
	 */
	public function testRewriteSkipsMalformedSectionsAndActions(): void {
		$config = [
			'components' => [
				'registers' => 'not-a-list',
				'schemas'   => [
					'minutes' => [
						'authorization' => [
							'read'   => 'public',
							'update' => ['decidiq-secretariat', ['group' => 'decidiq-secretariat', 'match' => ['owner' => '$userId']]],
						],
					],
				],
			],
		];

		$out = (new RoleGroupMapping())->rewrite($config, ['secretariat' => ['griffie']]);

		$this->assertSame('not-a-list', $out['components']['registers']);
		$this->assertSame('public', $out['components']['schemas']['minutes']['authorization']['read']);
		$this->assertSame(
			[
				'decidiq-secretariat',
				'griffie',
				['group' => 'decidiq-secretariat', 'match' => ['owner' => '$userId']],
				['group' => 'griffie', 'match' => ['owner' => '$userId']],
			],
			$out['components']['schemas']['minutes']['authorization']['update']
		);
	}//end testRewriteSkipsMalformedSectionsAndActions()

	/**
	 * Without a schema list there is no overview.
	 *
	 * @return void
	 */
	public function testOverviewWithoutSchemas(): void {
		$this->assertSame([], (new RoleGroupMapping())->overview(['components' => ['schemas' => 'x']]));
	}//end testOverviewWithoutSchemas()

	/**
	 * Without a usable register baseline, schemas without rules show none; junk is skipped.
	 *
	 * @return void
	 */
	public function testOverviewWithoutBaselineAndWithJunk(): void {
		$mapping = new RoleGroupMapping();
		$empty   = ['read' => [], 'create' => [], 'update' => [], 'delete' => []];

		foreach ([[], ['first' => 'x'], ['first' => ['authorization' => 'x']]] as $registers) {
			$rows = $mapping->overview(
				[
					'components' => [
						'registers' => $registers,
						'schemas'   => [
							'junk' => 'not-a-schema',
							'note' => ['slug' => 'note', 'title' => 'Note'],
						],
					],
				]
			);

			$this->assertSame([['slug' => 'note', 'title' => 'Note', 'inherited' => true, 'rules' => $empty]], $rows);
		}
	}//end testOverviewWithoutBaselineAndWithJunk()

	/**
	 * Non-list actions and rules without a group describe nothing.
	 *
	 * @return void
	 */
	public function testOverviewSkipsRulesWithoutAGroup(): void {
		$rows = (new RoleGroupMapping())->overview(
			[
				'components' => [
					'schemas' => [
						'vote' => [
							'authorization' => [
								'read'   => 'public',
								'create' => [42, ['match' => []], ['group' => 7], 'decidiq-secretariat', ['group' => 'raad', 'match' => ['x' => 1]]],
							],
						],
					],
				],
			]
		);

		$this->assertSame('vote', $rows[0]['slug']);
		$this->assertFalse($rows[0]['inherited']);
		$this->assertSame([], $rows[0]['rules']['read']);
		$this->assertSame(
			[['group' => 'decidiq-secretariat', 'conditional' => false], ['group' => 'raad', 'conditional' => true]],
			$rows[0]['rules']['create']
		);
	}//end testOverviewSkipsRulesWithoutAGroup()

}//end class
