<?php

/**
 * Unit tests for WrittenElectorateResolver's naming and unreadable-person
 * paths: a membership without person, a person that cannot be read, and a
 * person named only by first and last name.
 *
 * @spec openspec/specs/written-decision-making/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Decidiq\Service\WrittenElectorateResolver;
use OCA\Decidiq\Service\WrittenRoundStore;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\Decidiq\Service\WrittenElectorateResolver
 * @uses   \OCA\Decidiq\Service\WrittenRoundStore
 */
class WrittenElectorateResolverCoverageTest extends TestCase {

	public function testMembersWithoutAReadablePersonAreUnreachableUnderTheBestNameAvailable(): void {
		$store = $this->createPartialMock(WrittenRoundStore::class, ['findAll', 'find']);
		$store->method('findAll')->with('membership', ['governanceBody' => 'board'])->willReturn([
			['id' => 'm-none', 'role' => 'member'],
			['id' => 'm-broken', 'person' => 'p-broken', 'label' => 'Zetel 4'],
			['id' => 'm-split', 'person' => 'p-split'],
			['id' => 'm-last', 'person' => ['id' => 'p-last']],
			['id' => 'm-ok', 'person' => 'p-ok', 'votingWeight' => -2],
		]);
		$store->method('find')->willReturnCallback(static function (string $id, string $schema): ?array {
			TestCase::assertSame('person', $schema);
			return match ($id) {
				'p-broken' => throw new RuntimeException('unreadable'),
				'p-split'  => ['firstName' => 'Anna', 'lastName' => 'de Vries', 'name' => '  '],
				'p-last'   => ['firstName' => '', 'lastName' => 'Jansen'],
				'p-ok'     => ['nextcloudUserId' => ' bert ', 'firstName' => 'Bert'],
				default    => null,
			};
		});

		$result = (new WrittenElectorateResolver($store))->resolve('board', new DateTimeImmutable('2026-12-08'));

		$this->assertSame(['m-none', 'Zetel 4', 'Anna de Vries', 'Jansen'], $result['unreachable']);
		$this->assertSame(
			[['membership' => 'm-ok', 'person' => 'p-ok', 'userId' => 'bert', 'votingWeight' => 0.0, 'name' => 'Bert']],
			$result['electorate']
		);
	}//end testMembersWithoutAReadablePersonAreUnreachableUnderTheBestNameAvailable()
}//end class
