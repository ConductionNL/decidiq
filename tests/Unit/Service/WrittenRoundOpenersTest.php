<?php

/**
 * Unit tests for WrittenRoundOpeners.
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
 * @spec openspec/changes/members-open-written-rounds/specs/generic-body-configuration/spec.md
 */

// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\WrittenRoundOpeners;
use OCA\Decidiq\Service\WrittenRoundStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Who may open a written round on a body.
 */
#[CoversClass(WrittenRoundOpeners::class)]
class WrittenRoundOpenersTest extends TestCase {

	/**
	 * The openers read from a store that holds these configurations of body `b-1`.
	 *
	 * @param array<int, array<string, mixed>> $configurations The configurations.
	 *
	 * @return WrittenRoundOpeners
	 */
	private function openers(array $configurations): WrittenRoundOpeners {
		$store = $this->createMock(type: WrittenRoundStore::class);
		$store->method(constraint: 'findAll')
			->with(self::equalTo(value: 'body-governance-configuration'), self::equalTo(value: ['governanceBody' => 'b-1']))
			->willReturn(value: $configurations);

		return new WrittenRoundOpeners(store: $store);
	}//end openers()

	/**
	 * A body that lets its members open a round says `members`.
	 *
	 * @return void
	 */
	public function testMembersWhenTheConfigurationSaysSo(): void {
		$this->assertSame(
			expected: WrittenRoundOpeners::MEMBERS,
			actual: $this->openers(configurations: [['governanceBody' => 'b-1', 'writtenRoundOpeners' => 'members']])->forBody(bodyId: 'b-1')
		);
	}//end testMembersWhenTheConfigurationSaysSo()

	/**
	 * No configuration, no setting or an unknown value keeps the presiding roles.
	 *
	 * @return void
	 */
	public function testPresidingByDefault(): void {
		$this->assertSame(
			expected: WrittenRoundOpeners::PRESIDING,
			actual: $this->openers(configurations: [])->forBody(bodyId: 'b-1'));
		$this->assertSame(
			expected: WrittenRoundOpeners::PRESIDING,
			actual: $this->openers(configurations: [['governanceBody' => 'b-1']])->forBody(bodyId: 'b-1'));
		$this->assertSame(
			expected: WrittenRoundOpeners::PRESIDING,
			actual: $this->openers(configurations: [['writtenRoundOpeners' => 'everyone']])->forBody(bodyId: 'b-1')
		);
		$this->assertSame(
			expected: WrittenRoundOpeners::PRESIDING,
			actual: $this->openers(configurations: [['writtenRoundOpeners' => 'presiding']])->forBody(bodyId: 'b-1')
		);
	}//end testPresidingByDefault()

	/**
	 * A configuration that cannot be read keeps the presiding roles (fails closed).
	 *
	 * @return void
	 */
	public function testPresidingWhenTheConfigurationCannotBeRead(): void {
		$store = $this->createMock(type: WrittenRoundStore::class);
		$store->method(constraint: 'findAll')->willThrowException(exception: new RuntimeException(message: 'down'));

		$this->assertSame(
			expected: WrittenRoundOpeners::PRESIDING,
			actual: (new WrittenRoundOpeners(store: $store))->forBody(bodyId: 'b-1'));
	}//end testPresidingWhenTheConfigurationCannotBeRead()
}//end class
