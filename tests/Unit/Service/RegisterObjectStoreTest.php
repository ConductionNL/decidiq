<?php

/**
 * Unit tests for RegisterObjectStore: lifecycle-aware creation, blank ids,
 * and where a route's subject is read.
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
 * @spec openspec/specs/approval-routes/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\RegisterObjectStore;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Objects are created in the lifecycle's initial state and moved on; a
 * subject outside decidiq's register is read where it lives.
 */
#[CoversClass(\OCA\Decidiq\Service\RegisterObjectStore::class)]
class RegisterObjectStoreTest extends TestCase {

	private ObjectServiceInterface&MockObject $objects;

	private RegisterObjectStore $store;

	/**
	 * The store over a mock object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(type: ObjectServiceInterface::class);
		$this->store   = new RegisterObjectStore(objectService: $this->objects);
	}//end setUp()

	/**
	 * An entity serialising to the payload.
	 *
	 * @param array<string, mixed> $data The payload
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(array $data): ObjectEntityInterface {
		$entity = $this->createMock(type: ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * A blank uuid reads nothing.
	 *
	 * @return void
	 */
	public function testABlankUuidReadsNothing(): void {
		$this->objects->expects($this->never())->method('find');

		self::assertNull(actual: $this->store->find(schema: 'meeting', uuid: ' '));
		self::assertNull(actual: $this->store->findForeign(uuid: ''));
	}//end testABlankUuidReadsNothing()

	/**
	 * A subject with a register is read there, with or without its schema.
	 *
	 * @return void
	 */
	public function testASubjectWithARegisterIsReadThere(): void {
		$asked = [];
		$this->objects->method('find')->willReturnCallback(
			function (int|string $id, ObjectFindOptions $options) use (&$asked): ?ObjectEntityInterface {
				$asked[] = [$options->register, $options->schema];
				return $id === 'doc-1' ? $this->entity(data: ['id' => 'doc-1']) : null;
			}
		);

		self::assertSame(expected: ['id' => 'doc-1'], actual: $this->store->findSubject(uuid: 'doc-1', schema: 'informatieobject', register: 'dossiq'));
		self::assertNull(actual: $this->store->findForeign(uuid: 'doc-2', register: 'dossiq'));
		self::assertSame(expected: [['dossiq', 'informatieobject'], ['dossiq', null]], actual: $asked);
	}//end testASubjectWithARegisterIsReadThere()

	/**
	 * Without a register, a refusal from decidiq's register falls back to a
	 * read by uuid across every register.
	 *
	 * @return void
	 */
	public function testASubjectDecidiqDoesNotCarryIsReadEverywhere(): void {
		$asked = [];
		$this->objects->method('find')->willReturnCallback(
			function (int|string $id, ObjectFindOptions $options) use (&$asked): ?ObjectEntityInterface {
				$asked[] = [$options->register, $options->schema];
				if ($options->register === 'decidiq') {
					throw new \RuntimeException('schema not in register');
				}

				return $this->entity(data: ['id' => $id]);
			}
		);

		self::assertSame(expected: ['id' => 'doc-1'], actual: $this->store->findSubject(uuid: 'doc-1', schema: 'informatieobject'));
		self::assertSame(expected: [['decidiq', 'informatieobject'], [null, null]], actual: $asked);
	}//end testASubjectDecidiqDoesNotCarryIsReadEverywhere()

	/**
	 * A subject decidiq carries is read in its register.
	 *
	 * @return void
	 */
	public function testASubjectDecidiqCarriesIsReadInItsRegister(): void {
		$this->objects->expects($this->once())->method('find')->willReturn(null);

		self::assertNull(actual: $this->store->findSubject(uuid: 'm-1', schema: 'meeting'));
	}//end testASubjectDecidiqCarriesIsReadInItsRegister()
}//end class
