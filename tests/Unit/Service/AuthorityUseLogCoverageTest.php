<?php

/**
 * Unit tests for AuthorityUseLog windows over stored entities.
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

use DateTimeImmutable;
use OCA\Decidiq\Service\AuthorityUseLog;
use OCA\Decidiq\Service\DelegatedAuthorityCheck;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AuthorityUseLog.
 */
#[CoversClass(\OCA\Decidiq\Service\AuthorityUseLog::class)]
class AuthorityUseLogCoverageTest extends TestCase {

	/**
	 * Stored entities are read as rows; a use whose moment cannot be read falls outside every window.
	 *
	 * @return void
	 */
	public function testUsesUnderReadsEntitiesAndDropsUnreadableMoments(): void {
		$rows = [
			['id' => 'u1', 'allocation' => 'a1', 'usedAt' => '2026-06-15T10:00:00+00:00'],
			['id' => 'u2', 'allocation' => 'a1', 'usedAt' => 'not a moment'],
			['id' => 'u3', 'allocation' => 'a1', 'usedAt' => '2027-01-02T10:00:00+00:00'],
		];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())
			->method('findAll')
			->with(['filters' => ['register' => 'decidiq', 'schema' => 'authority-use', 'allocation' => 'a1']], false, false)
			->willReturn(
				array_map(
					function (array $row): ObjectEntity {
						$entity = $this->createMock(ObjectEntity::class);
						$entity->method('jsonSerialize')->willReturn($row);
						return $entity;
					},
					$rows
				)
			);
		$log = new AuthorityUseLog(check: $this->createMock(DelegatedAuthorityCheck::class), objectService: $objects);

		$this->assertSame(
			[$rows[0]],
			$log->usesUnder('a1', new DateTimeImmutable('2026-01-01T00:00:00+00:00'), new DateTimeImmutable('2026-12-31T23:59:59+00:00'))
		);
	}//end testUsesUnderReadsEntitiesAndDropsUnreadableMoments()

}//end class
