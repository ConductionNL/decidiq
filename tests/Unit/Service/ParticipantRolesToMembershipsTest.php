<?php

/**
 * Tests for moving participant roles to memberships.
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

use OCA\Decidiq\Service\MembershipRole;
use OCA\Decidiq\Service\ParticipantRolesToMemberships;
use OCA\Decidiq\Service\RegisterObjectStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A participant's body-level role ends up on the person's membership of
 * that body, once, without duplicates.
 */
#[CoversClass(ParticipantRolesToMemberships::class)]
#[UsesClass(MembershipRole::class)]
class ParticipantRolesToMembershipsTest extends TestCase {

	/**
	 * Objects by schema, changed in place by save and patch.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * The writes, as "schema action payload".
	 *
	 * @var list<string>
	 */
	private array $writes = [];

	/**
	 * A missing membership is created, a weaker one is strengthened, an equal
	 * or stronger one is left, and a second run changes nothing.
	 *
	 * @return void
	 */
	public function testRolesMoveToMembershipsOnce(): void {
		$this->rows = [
			'person' => [
				['id' => 'p-alice', 'nextcloudUserId' => 'alice', 'email' => 'alice@example.org'],
				['@self' => ['id' => 'p-bob'], 'email' => 'Bob@Example.org'],
				['id' => 'p-carol', 'nextcloudUserId' => 'carol'],
			],
			'participant' => [
				// Alice by account, chair of b-1 where she is a plain member: strengthened.
				['id' => 'x-1', 'nextcloudUserId' => 'alice', 'governanceBody' => 'b-1', 'role' => 'chairman'],
				// Bob by email, secretary of b-1 with no membership: created.
				['id' => 'x-2', 'email' => 'bob@example.org', 'governanceBody' => ['id' => 'b-1'], 'role' => 'secretary'],
				// Bob twice in b-2: the strongest role (chair over member) is kept.
				['id' => 'x-3', 'email' => 'bob@example.org', 'governanceBody' => 'b-2', 'role' => 'member'],
				['id' => 'x-4', 'email' => 'bob@example.org', 'governanceBody' => 'b-2', 'role' => 'chair'],
				// Carol is already chair of b-1: a weaker participant role changes nothing.
				['id' => 'x-5', 'nextcloudUserId' => 'carol', 'governanceBody' => 'b-1', 'role' => 'secretary'],
				// No person: reported, nothing written.
				['id' => 'x-6', 'email' => 'nobody@example.org', 'governanceBody' => 'b-1', 'role' => 'member'],
				// A guest, a participant without body and an unknown role are not moved.
				['id' => 'x-7', 'nextcloudUserId' => 'alice', 'governanceBody' => 'b-3', 'role' => 'guest'],
				['id' => 'x-8', 'nextcloudUserId' => 'alice', 'role' => 'chair'],
				['id' => 'x-9', 'nextcloudUserId' => 'alice', 'governanceBody' => 'b-4', 'role' => 'mascot'],
			],
			'membership' => [
				['id' => 'm-1', 'person' => 'p-alice', 'governanceBody' => 'b-1', 'role' => 'member'],
				['id' => 'm-2', 'person' => ['id' => 'p-carol'], 'governanceBody' => 'b-1', 'role' => 'chair'],
			],
		];
		$migration = new ParticipantRolesToMemberships(store: $this->store());

		self::assertSame(['updated' => 1, 'created' => 2, 'unmatched' => 1, 'ambiguous' => 0, 'bodyless' => 0], $migration->run());
		self::assertSame(
			[
				'membership patch m-1 {"role":"chair"}',
				'membership save {"person":"p-bob","governanceBody":"b-1","role":"secretary"}',
				'membership save {"person":"p-bob","governanceBody":"b-2","role":"chair"}',
			],
			$this->writes
		);

		$this->writes = [];
		self::assertSame(['updated' => 0, 'created' => 0, 'unmatched' => 1, 'ambiguous' => 0, 'bodyless' => 0], $migration->run());
		self::assertSame([], $this->writes);
	}//end testRolesMoveToMembershipsOnce()

	/**
	 * A membership with no role gets the participant's role.
	 *
	 * @return void
	 */
	public function testAMembershipWithoutARoleGetsOne(): void {
		$this->rows = [
			'person' => [['id' => 'p-1', 'nextcloudUserId' => 'dave']],
			'participant' => [['id' => 'x-1', 'nextcloudUserId' => 'dave', 'governanceBody' => 'b-1', 'role' => 'observer']],
			'membership' => [['id' => 'm-1', 'person' => 'p-1', 'governanceBody' => 'b-1']],
		];

		self::assertSame(['updated' => 1, 'created' => 0, 'unmatched' => 0, 'ambiguous' => 0, 'bodyless' => 0], (new ParticipantRolesToMemberships(store: $this->store()))->run());
		self::assertSame(['membership patch m-1 {"role":"observer"}'], $this->writes);
	}//end testAMembershipWithoutARoleGetsOne()

	/**
	 * With an ended and a current term of one body, the current term gets the
	 * role; when every term has ended, a new membership is created, because a
	 * participant role is a current role.
	 *
	 * @return void
	 */
	public function testTheCurrentTermGetsTheRole(): void {
		$this->rows = [
			'person' => [['id' => 'p-1', 'nextcloudUserId' => 'erin'], ['id' => 'p-2', 'nextcloudUserId' => 'finn']],
			'participant' => [
				['id' => 'x-1', 'nextcloudUserId' => 'erin', 'governanceBody' => 'b-1', 'role' => 'chair'],
				['id' => 'x-2', 'nextcloudUserId' => 'finn', 'governanceBody' => 'b-1', 'role' => 'chair'],
			],
			'membership' => [
				['id' => 'm-old', 'person' => 'p-1', 'governanceBody' => 'b-1', 'role' => 'chair', 'startDate' => '2018-01-01', 'endDate' => '2022-01-01'],
				['id' => 'm-now', 'person' => 'p-1', 'governanceBody' => 'b-1', 'role' => 'member', 'startDate' => '2022-01-02'],
				['id' => 'f-older', 'person' => 'p-2', 'governanceBody' => 'b-1', 'role' => 'member', 'startDate' => '2010-01-01', 'endDate' => '2014-01-01'],
				['id' => 'f-newer', 'person' => 'p-2', 'governanceBody' => 'b-1', 'role' => 'member', 'startDate' => '2015-01-01', 'endDate' => '2019-01-01'],
			],
		];

		self::assertSame(['updated' => 1, 'created' => 1, 'unmatched' => 0, 'ambiguous' => 0, 'bodyless' => 0], (new ParticipantRolesToMemberships(store: $this->store()))->run());
		self::assertSame(
			['membership patch m-now {"role":"chair"}', 'membership save {"person":"p-2","governanceBody":"b-1","role":"chair"}'],
			$this->writes
		);
	}//end testTheCurrentTermGetsTheRole()

	/**
	 * A participant that matches two persons is reported and moves nothing,
	 * and memberships without a body are counted.
	 *
	 * @return void
	 */
	public function testAmbiguousMatchesAndBodylessMembershipsAreReported(): void {
		$this->rows = [
			'person' => [
				['id' => 'p-1', 'email' => 'same@example.org'],
				['id' => 'p-2', 'email' => 'Same@Example.org'],
			],
			'participant' => [['id' => 'x-1', 'email' => 'same@example.org', 'governanceBody' => 'b-1', 'role' => 'chair']],
			'membership' => [
				['id' => 'm-1', 'person' => 'p-1', 'role' => 'member'],
				['id' => 'm-2', 'person' => 'p-2', 'governanceBody' => 'b-1', 'role' => 'member'],
			],
		];

		self::assertSame(['updated' => 0, 'created' => 0, 'unmatched' => 0, 'ambiguous' => 1, 'bodyless' => 1], (new ParticipantRolesToMemberships(store: $this->store()))->run());
		self::assertSame([], $this->writes);
	}//end testAmbiguousMatchesAndBodylessMembershipsAreReported()

	/**
	 * Every page is read: more persons than one page still all match.
	 *
	 * @return void
	 */
	public function testEveryPageOfPersonsIsRead(): void {
		$persons = [];
		for ($index = 0; $index < 1201; $index++) {
			$persons[] = ['id' => 'p-' . $index, 'nextcloudUserId' => 'user' . $index];
		}

		$this->rows = [
			'person' => $persons,
			'participant' => [['id' => 'x-1', 'nextcloudUserId' => 'user1200', 'governanceBody' => 'b-1', 'role' => 'chair']],
			'membership' => [],
		];

		self::assertSame(['updated' => 0, 'created' => 1, 'unmatched' => 0, 'ambiguous' => 0, 'bodyless' => 0], (new ParticipantRolesToMemberships(store: $this->store()))->run());
		self::assertSame(['membership save {"person":"p-1200","governanceBody":"b-1","role":"chair"}'], $this->writes);
	}//end testEveryPageOfPersonsIsRead()

	/**
	 * A store over $this->rows that filters on plain equal fields and records writes.
	 *
	 * @return RegisterObjectStore
	 */
	private function store(): RegisterObjectStore {
		$store = $this->createMock(RegisterObjectStore::class);
		$store->method('findAll')->willReturnCallback(
			function (string $schema, array $filters): array {
				$limit  = (int)$filters['_limit'];
				$offset = (int)$filters['_offset'];
				unset($filters['_limit'], $filters['_offset']);
				$rows = array_values(
					array_filter(
						($this->rows[$schema] ?? []),
						static function (array $row) use ($filters): bool {
							foreach ($filters as $field => $value) {
								$stored = ($row[$field] ?? null);
								if (is_array($stored) === true) {
									$stored = ($stored['id'] ?? null);
								}

								if ($stored !== $value) {
									return false;
								}
							}

							return true;
						}
					)
				);
				return array_slice($rows, $offset, $limit);
			}
		);
		$store->method('save')->willReturnCallback(
			function (string $schema, array $object): array {
				$this->writes[] = $schema . ' save ' . json_encode($object);
				$object['id'] = 'new-' . count($this->rows[$schema]);
				$this->rows[$schema][] = $object;
				return $object;
			}
		);
		$store->method('patch')->willReturnCallback(
			function (string $schema, array $data, string $uuid): array {
				$this->writes[] = $schema . ' patch ' . $uuid . ' ' . json_encode($data);
				foreach ($this->rows[$schema] as $index => $row) {
					if (($row['id'] ?? null) === $uuid) {
						$this->rows[$schema][$index] = ($data + $row);
						return $this->rows[$schema][$index];
					}
				}

				return [];
			}
		);

		return $store;
	}//end store()
}//end class
