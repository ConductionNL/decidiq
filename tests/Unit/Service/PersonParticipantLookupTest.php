<?php

/**
 * Tests for PersonParticipantLookup.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\PersonParticipantLookup;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Matching people and participants on account, then email.
 */
#[CoversClass(\OCA\Decidiq\Service\PersonParticipantLookup::class)]
class PersonParticipantLookupTest extends TestCase {

	/**
	 * A lookup over rows per schema and field value.
	 *
	 * @param array<string, array<string, list<array<string, mixed>>>> $rows Rows by schema, then "field=value".
	 *
	 * @return PersonParticipantLookup
	 */
	private function lookup(array $rows): PersonParticipantLookup {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use ($rows): array {
				$filters = $config['filters'];
				$schema  = $filters['schema'];
				unset($filters['register'], $filters['schema']);
				$key = array_key_first($filters) . '=' . reset($filters);
				return array_map(
					function (array $row): ObjectEntityInterface {
						$entity = $this->createMock(ObjectEntityInterface::class);
						$entity->method('jsonSerialize')->willReturn($row);
						return $entity;
					},
					($rows[$schema][$key] ?? [])
				);
			}
		);

		return new PersonParticipantLookup(objectService: $objects);
	}//end lookup()

	/**
	 * A person without an id is skipped and the email is tried; nothing found is null.
	 *
	 * @return void
	 */
	public function testPersonIdFallsBackToEmailAndToNull(): void {
		$lookup = $this->lookup(
			[
				'person' => [
					'nextcloudUserId=ann' => [['name' => 'No id']],
					'email=ann@example.org' => [['@self' => ['id' => 'person-ann']]],
				],
			]
		);

		$this->assertSame('person-ann', $lookup->personIdOf(participant: ['nextcloudUserId' => 'ann', 'email' => 'ann@example.org']));
		$this->assertNull($lookup->personIdOf(participant: ['nextcloudUserId' => 'bob', 'email' => ' ']));
		$this->assertNull($lookup->personIdOf(participant: []));
	}//end testPersonIdFallsBackToEmailAndToNull()

	/**
	 * Participant ids skip rows without a usable id, and fall back to the email.
	 *
	 * @return void
	 */
	public function testParticipantIdsSkipRowsWithoutAnId(): void {
		$lookup = $this->lookup(
			[
				'participant' => [
					'nextcloudUserId=ann' => [['id' => ''], ['uuid' => 7]],
					'email=ann@example.org' => [['uuid' => 'p-1'], ['id' => 'p-2'], []],
				],
			]
		);

		$this->assertSame(['p-1', 'p-2'], $lookup->participantIdsOf(person: ['nextcloudUserId' => 'ann', 'email' => 'ann@example.org']));
		$this->assertSame([], $lookup->participantIdsOf(person: ['email' => 'nobody@example.org']));
	}//end testParticipantIdsSkipRowsWithoutAnId()
}//end class
