<?php

/**
 * Tests for GovernanceBodyNames.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\GovernanceBodyNames;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The name of a governance body for the texts that mention it.
 *
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
 */
#[CoversClass(GovernanceBodyNames::class)]
class GovernanceBodyNamesTest extends TestCase {

	/**
	 * The reader over an object service that knows two bodies and fails on 'broken'.
	 *
	 * @return GovernanceBodyNames
	 */
	private function names(): GovernanceBodyNames {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects($this->any())->method('setRegister')->with('decidiq')->willReturnSelf();
		$objectService->expects($this->any())->method('setSchema')->with('governance-body')->willReturnSelf();
		$objectService->method('find')->willReturnCallback(
			function (int|string $id): ?ObjectEntity {
				if ($id === 'broken') {
					throw new RuntimeException('database gone');
				}

				$bodies = ['body-2' => ['name' => '  Commissie Wonen '], 'body-3' => ['bodyType' => 'committee']];
				return isset($bodies[$id]) ? $this->entity($bodies[$id]) : null;
			}
		);

		return new GovernanceBodyNames(objectService: $objectService);

	}//end names()

	/**
	 * Wrap a payload in an ObjectEntity double.
	 *
	 * @param array<string, mixed> $object The payload.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $object): ObjectEntity {
		$entity = $this->getMockBuilder(ObjectEntity::class)
			->disableOriginalConstructor()
			->onlyMethods(['getObject'])
			->getMock();
		$entity->method('getObject')->willReturn($object);
		return $entity;

	}//end entity()

	/**
	 * A readable body gives its trimmed name.
	 *
	 * @return void
	 */
	public function testNamesABody(): void {
		self::assertSame('Commissie Wonen', $this->names()->nameOf(bodyId: 'body-2'));

	}//end testNamesABody()

	/**
	 * No id, an unknown body, a body without a name and a failing read all give ''.
	 *
	 * @return void
	 */
	public function testGivesNothingWhenThereIsNoName(): void {
		$names = $this->names();

		self::assertSame('', $names->nameOf(bodyId: ''));
		self::assertSame('', $names->nameOf(bodyId: 'body-9'));
		self::assertSame('', $names->nameOf(bodyId: 'body-3'));
		self::assertSame('', $names->nameOf(bodyId: 'broken'));

	}//end testGivesNothingWhenThereIsNoName()
}//end class
