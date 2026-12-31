<?php

/**
 * Unit tests for GovernanceBodyQueryService over a store that ignores filters.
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

use OCA\Decidiq\Service\GovernanceBodyQueryService;
use OCA\Decidiq\Service\RegisterObjectStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for GovernanceBodyQueryService.
 */
#[CoversClass(\OCA\Decidiq\Service\GovernanceBodyQueryService::class)]
class GovernanceBodyQueryServiceCoverageTest extends TestCase {

	/**
	 * A body without an id cannot be answered.
	 *
	 * @return void
	 */
	public function testABodyWithoutAnIdIsNotFound(): void {
		$store = $this->createMock(RegisterObjectStore::class);
		$store->method('find')->with('governance-body', 'b1')->willReturn(['sourceApp' => 'dossiq', 'name' => 'Committee']);
		$store->expects($this->never())->method('findAll');

		$this->assertNull((new GovernanceBodyQueryService(store: $store))->lookup('dossiq', '', 'b1'));
	}//end testABodyWithoutAnIdIsNotFound()

	/**
	 * Memberships of other bodies that a dropped filter lets through stay off the roster;
	 * references stored as objects are followed.
	 *
	 * @return void
	 */
	public function testTheRosterRechecksTheBodyAndFollowsObjectReferences(): void {
		$store = $this->createMock(RegisterObjectStore::class);
		$store->method('find')->willReturnCallback(
			static fn (string $schema, string $uuid): ?array => match ($schema . '/' . $uuid) {
				'governance-body/b1' => ['@self' => ['id' => 'b1'], 'sourceApp' => 'dossiq', 'name' => 'Committee'],
				'person/p1' => ['nextcloudUserId' => 'anna', 'name' => 'Anna'],
				default => null,
			}
		);
		$store->method('findAll')->with('membership', ['governanceBody' => 'b1'])->willReturn(
			[
				['governanceBody' => ['@self' => ['id' => 'b1']], 'person' => ['id' => 'p1'], 'role' => 'chair', 'label' => 'Voorzitter'],
				['governanceBody' => 'b2', 'person' => 'p2', 'role' => 'member'],
			]
		);

		$body = (new GovernanceBodyQueryService(store: $store))->lookup('dossiq', '', 'b1');

		$this->assertSame('b1', $body['id']);
		$this->assertSame('Committee', $body['name']);
		$this->assertSame(
			[['uid' => 'anna', 'name' => 'Anna', 'role' => 'chair', 'external' => false, 'label' => 'Voorzitter']],
			$body['members']
		);
	}//end testTheRosterRechecksTheBodyAndFollowsObjectReferences()

}//end class
