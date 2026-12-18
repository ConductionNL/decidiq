<?php

/**
 * Unit tests for AnnotationStore: every read and write goes to the decidiq
 * annotation schema in system context.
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
 * @spec openspec/changes/archive/2026-11-29-document-annotations/specs/document-annotations/spec.md#requirement-req-ann-002-visibility-is-private-by-default-and-enforced-server-side
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2.

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AnnotationStore;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * The store answers plain arrays with the object's uuid as id, and never
 * applies RBAC or multitenancy: the service decides who sees what.
 *
 * @covers \OCA\Decidiq\Service\AnnotationStore
 */
class AnnotationStoreTest extends TestCase {

	/**
	 * An entity with a uuid and body.
	 *
	 * @param string               $uuid The uuid
	 * @param array<string, mixed> $body The object body
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(string $uuid, array $body): ObjectEntityInterface {
		$entity = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$entity->method('getUuid')->willReturn($uuid);
		$entity->method('getObject')->willReturn($body);
		return $entity;
	}//end entity()

	/**
	 * An empty id is never looked up.
	 *
	 * @return void
	 */
	public function testFindOfABlankIdIsNullWithoutALookup(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('find');

		self::assertNull(actual: (new AnnotationStore(objectService: $objects))->find(id: '  '));
	}//end testFindOfABlankIdIsNullWithoutALookup()

	/**
	 * A found annotation is read past RBAC on the annotation schema.
	 *
	 * @return void
	 */
	public function testFindReadsTheAnnotationInSystemContext(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->once())->method('find')->with(
			'a-1',
			$this->callback(static fn (ObjectFindOptions $o): bool => $o->register === 'decidiq' && $o->schema === 'annotation'),
			false,
			false
		)->willReturn($this->entity(uuid: 'a-1', body: ['page' => 2, 'id' => 'ignored']));

		self::assertSame(
			expected: ['id' => 'a-1', 'page' => 2],
			actual: (new AnnotationStore(objectService: $objects))->find(id: 'a-1')
		);
	}//end testFindReadsTheAnnotationInSystemContext()

	/**
	 * A missing object, thrown or answered null, is null.
	 *
	 * @return void
	 */
	public function testFindOfAMissingAnnotationIsNull(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			static function (int|string $id): ?ObjectEntityInterface {
				if ($id === 'gone') {
					throw new DoesNotExistException('gone');
				}

				return null;
			}
		);
		$store = new AnnotationStore(objectService: $objects);

		self::assertNull(actual: $store->find(id: 'gone'));
		self::assertNull(actual: $store->find(id: 'none'));
	}//end testFindOfAMissingAnnotationIsNull()

	/**
	 * Rows filter on register and schema plus the caller's filters, and skip
	 * anything that is not an object entity.
	 *
	 * @return void
	 */
	public function testRowsReadEveryMatchingObject(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->once())->method('findAll')->with(
			['filters' => ['register' => 'decidiq', 'schema' => 'annotation', 'fileId' => 7], 'limit' => 5000],
			false,
			false
		)->willReturn(['results' => [$this->entity(uuid: 'a-1', body: ['page' => 1]), ['not' => 'an object'], new \stdClass()]]);

		self::assertSame(
			expected: [['id' => 'a-1', 'page' => 1]],
			actual: (new AnnotationStore(objectService: $objects))->rows(filters: ['fileId' => 7])
		);
	}//end testRowsReadEveryMatchingObject()

	/**
	 * A bare list without a results key is read as the rows.
	 *
	 * @return void
	 */
	public function testRowsAcceptABareList(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn([$this->entity(uuid: 'a-2', body: ['page' => 3])]);

		self::assertSame(
			expected: [['id' => 'a-2', 'page' => 3]],
			actual: (new AnnotationStore(objectService: $objects))->rows(filters: [])
		);
	}//end testRowsAcceptABareList()

	/**
	 * Save writes to the annotation schema under the given uuid in system context.
	 *
	 * @return void
	 */
	public function testSaveWritesInSystemContext(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->once())->method('saveObject')->with(
			['page' => 4],
			$this->callback(static fn (ObjectSaveOptions $o): bool => $o->uuid === 'a-3' && $o->target->register === 'decidiq' && $o->target->schema === 'annotation'),
			false,
			false
		)->willReturn($this->entity(uuid: 'a-3', body: ['page' => 4]));

		self::assertSame(
			expected: ['id' => 'a-3', 'page' => 4],
			actual: (new AnnotationStore(objectService: $objects))->save(annotation: ['page' => 4], uuid: 'a-3')
		);
	}//end testSaveWritesInSystemContext()

	/**
	 * RemoveAll deletes each id in system context and counts them.
	 *
	 * @return void
	 */
	public function testRemoveAllDeletesEveryId(): void {
		$deleted = [];
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->exactly(2))->method('deleteObject')->willReturnCallback(
			static function (ObjectDeletion $deletion, bool $rbac, bool $multi) use (&$deleted): bool {
				self::assertFalse(condition: $rbac);
				self::assertFalse(condition: $multi);
				self::assertSame(expected: 'annotation', actual: $deletion->target->schema);
				$deleted[] = $deletion->uuid;
				return true;
			}
		);

		self::assertSame(expected: 2, actual: (new AnnotationStore(objectService: $objects))->removeAll(ids: ['a', 'b']));
		self::assertSame(expected: ['a', 'b'], actual: $deleted);
	}//end testRemoveAllDeletesEveryId()
}//end class
