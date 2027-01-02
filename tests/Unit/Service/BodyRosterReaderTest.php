<?php

/**
 * Tests for the body roster reader.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\BodyRosterReader;
use OCA\Decidiq\Service\MembershipRole;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A body's roster comes from its memberships and their persons' accounts.
 */
#[CoversClass(BodyRosterReader::class)]
#[UsesClass(MembershipRole::class)]
class BodyRosterReaderTest extends TestCase {

	/**
	 * Only active memberships of the body in one of the roles, whose person
	 * has an account, are read; legacy role names read as their new ones.
	 *
	 * @return void
	 */
	public function testMemberRolesReadsActiveMembershipsWithAnAccount(): void {
		$filters = [];
		$reader  = $this->reader(
			memberships: [
				['role' => 'chairman', 'person' => 'p-alice', 'governanceBody' => 'b-1'],
				['role' => 'secretary', 'person' => ['id' => 'p-bob'], 'relations' => ['governanceBody' => 'b-1']],
				['role' => 'member', 'person' => 'p-carol', 'governanceBody' => 'b-1'],
				['role' => 'chair', 'person' => 'p-dave', 'governanceBody' => 'b-1', 'endDate' => '2000-01-01'],
				['role' => 'chair', 'person' => 'p-none', 'governanceBody' => 'b-1'],
				['role' => 'chair', 'governanceBody' => 'b-1'],
				['role' => 'chair', 'person' => 'p-erin', 'governanceBody' => 'b-2'],
			],
			persons: ['p-alice' => 'alice', 'p-bob' => 'bob', 'p-carol' => 'carol', 'p-dave' => 'dave', 'p-erin' => 'erin', 'p-none' => ''],
			filters: $filters
		);

		self::assertSame(
			[['uid' => 'alice', 'role' => 'chair'], ['uid' => 'bob', 'role' => 'secretary']],
			$reader->memberRoles(bodyId: 'b-1', roles: ['chair', 'vice-chair', 'secretary'])
		);
		self::assertSame('b-1', $filters[0]['filters']['governanceBody']);
	}//end testMemberRolesReadsActiveMembershipsWithAnAccount()

	/**
	 * A person's bodies are listed once each, skipping a membership without a body.
	 *
	 * @return void
	 */
	public function testBodiesOfListsEachBodyOnce(): void {
		$filters = [];
		$reader  = $this->reader(
			memberships: [
				['governanceBody' => 'b-1'],
				['governanceBody' => ['id' => 'b-2']],
				['governanceBody' => 'b-1'],
				['role' => 'member'],
			],
			persons: [],
			filters: $filters
		);

		self::assertSame(['b-1', 'b-2'], $reader->bodiesOf(personId: 'p-1'));
		self::assertSame('p-1', $filters[0]['filters']['person']);
	}//end testBodiesOfListsEachBodyOnce()

	/**
	 * A body id is read from the relations map first, then the row, else null.
	 *
	 * @return void
	 */
	public function testBodyIdOf(): void {
		$reader = $this->reader(memberships: [], persons: [], filters: $unused);

		self::assertSame('b-9', $reader->bodyIdOf(row: ['relations' => ['governanceBody' => 'b-9'], 'governanceBody' => 'b-1']));
		self::assertSame('b-1', $reader->bodyIdOf(row: ['relations' => 'junk', 'GovernanceBody' => ['b-1']]));
		self::assertNull($reader->bodyIdOf(row: ['governanceBody' => '']));
	}//end testBodyIdOf()

	/**
	 * A reader over the memberships and persons, recording each findAll config.
	 *
	 * @param array<int, array<string, mixed>> $memberships Membership rows
	 * @param array<string, string>            $persons     Account by person id
	 * @param array<int, mixed>|null           $filters     Receives each findAll config
	 *
	 * @return BodyRosterReader
	 */
	private function reader(array $memberships, array $persons, ?array &$filters): BodyRosterReader {
		$filters       = [];
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config) use ($memberships, &$filters): array {
				$filters[] = $config;
				return array_map(fn (array $row): ObjectEntity => $this->entity(row: $row), $memberships);
			}
		);
		$objectService->method('find')->willReturnCallback(
			fn (string $id): ?ObjectEntity => isset($persons[$id]) === true ? $this->entity(row: ['nextcloudUserId' => $persons[$id]]) : null
		);

		return new BodyRosterReader(objectService: $objectService);
	}//end reader()

	/**
	 * An entity serialising to the row.
	 *
	 * @param array<string, mixed> $row The row
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $row): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($row);
		return $entity;
	}//end entity()
}//end class
