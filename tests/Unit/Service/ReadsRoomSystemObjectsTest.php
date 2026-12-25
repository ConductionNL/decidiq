<?php

/**
 * Unit tests for the ReadsRoomSystemObjects trait: system reads of the
 * room-system link objects, by id and as a limited list.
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
 * @spec openspec/changes/archive/2026-11-24-live-room-conference-system-link/specs/room-system-link/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ReadsRoomSystemObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ReadsRoomSystemObjectsTest extends TestCase {

	/**
	 * An object is read as the system from the app's register and carries its uuid as id.
	 *
	 * @return void
	 */
	public function testFindReadsAsTheSystemAndAddsTheId(): void {
		$objects = $this->objects(find: $this->entity(uuid: 'u-1', object: ['name' => 'Raadzaal', 'id' => 'ignored']));
		$host    = $this->host(objects: $objects);

		$this->assertSame(['id' => 'u-1', 'name' => 'Raadzaal'], $host->one(id: 'u-1', schema: 'room-system'));
		[$id, $options, $rbac, $multitenancy] = $objects->finds[0];
		$this->assertSame('u-1', $id);
		$this->assertSame('decidiq', $options->register);
		$this->assertSame('room-system', $options->schema);
		$this->assertFalse($rbac);
		$this->assertFalse($multitenancy);
	}//end testFindReadsAsTheSystemAndAddsTheId()

	/**
	 * An empty id is never looked up; a missing object and a throwing read are null.
	 *
	 * @return void
	 */
	public function testEmptyMissingAndFailingReadsAreNull(): void {
		$objects = $this->objects(find: null);
		$host    = $this->host(objects: $objects);
		$this->assertNull($host->one(id: '', schema: 'room-system'));
		$this->assertSame([], $objects->finds, 'An empty id is not looked up');
		$this->assertNull($host->one(id: 'gone', schema: 'room-system'));

		$this->assertNull($this->host(objects: $this->objects(find: new RuntimeException('down')))->one(id: 'x', schema: 'room-system'));
	}//end testEmptyMissingAndFailingReadsAreNull()

	/**
	 * A limited list is read as the system in the app's register and becomes rows with ids.
	 *
	 * @return void
	 */
	public function testRowsLimitedReadsAsTheSystem(): void {
		$objects = $this->objects(find: null, all: ['results' => [$this->entity(uuid: 'm-1', object: ['body' => 'hi']), 'not-an-entity']]);
		$host    = $this->host(objects: $objects);

		$this->assertSame([['id' => 'm-1', 'body' => 'hi']], $host->rows(filters: ['schema' => 'room-message', 'register' => 'other'], limit: 20));
		[$config, $rbac, $multitenancy] = $objects->findAlls[0];
		$this->assertSame(['filters' => ['register' => 'decidiq', 'schema' => 'room-message'], 'limit' => 20], $config);
		$this->assertFalse($rbac);
		$this->assertFalse($multitenancy);
	}//end testRowsLimitedReadsAsTheSystem()

	/**
	 * An entity double with a uuid and an object.
	 *
	 * @param string               $uuid   The uuid
	 * @param array<string, mixed> $object The object
	 *
	 * @return object
	 */
	private function entity(string $uuid, array $object): object {
		return new class($uuid, $object) {
			/**
			 * @param array<string, mixed> $object The object
			 */
			public function __construct(private readonly string $uuid, private readonly array $object) {
			}

			public function getUuid(): string {
				return $this->uuid;
			}

			/**
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return $this->object;
			}
		};
	}//end entity()

	/**
	 * A fake object service recording its calls.
	 *
	 * @param object|RuntimeException|null $find What find() gives
	 * @param array<string, mixed>         $all  What findAll() gives
	 *
	 * @return object
	 */
	private function objects(object|null $find, array $all=[]): object {
		return new class($find, $all) {
			/**
			 * @var list<array{0: string, 1: ObjectFindOptions, 2: bool, 3: bool}>
			 */
			public array $finds = [];

			/**
			 * @var list<array{0: array<string, mixed>, 1: bool, 2: bool}>
			 */
			public array $findAlls = [];

			/**
			 * @param array<string, mixed> $all What findAll() gives
			 */
			public function __construct(private readonly ?object $find, private readonly array $all) {
			}

			public function find(string $id, ObjectFindOptions $options, bool $_rbac, bool $_multitenancy): ?object {
				$this->finds[] = [$id, $options, $_rbac, $_multitenancy];
				if ($this->find instanceof RuntimeException) {
					throw $this->find;
				}

				return $this->find;
			}

			/**
			 * @param array<string, mixed> $config The query
			 *
			 * @return array<string, mixed>
			 */
			public function findAll(array $config, bool $_rbac, bool $_multitenancy): array {
				$this->findAlls[] = [$config, $_rbac, $_multitenancy];
				return $this->all;
			}
		};
	}//end objects()

	/**
	 * A class using the trait.
	 *
	 * @param object $objects The fake object service
	 *
	 * @return object
	 */
	private function host(object $objects): object {
		return new class($objects) {
			use ReadsRoomSystemObjects;

			private const REGISTER = 'decidiq';

			public function __construct(private readonly object $objects) {
			}

			/**
			 * @return array<string, mixed>|null
			 */
			public function one(string $id, string $schema): ?array {
				return $this->find(id: $id, schema: $schema);
			}

			/**
			 * @param array<string, mixed> $filters The filters
			 *
			 * @return list<array<string, mixed>>
			 */
			public function rows(array $filters, int $limit): array {
				return $this->rowsLimited(filters: $filters, limit: $limit);
			}
		};
	}//end host()
}//end class
