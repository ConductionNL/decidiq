<?php

/**
 * Unit tests for the ReadsRestrictionObjects trait: one restriction-side
 * object read from the decidiq register, as the caller or as the system.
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
 * @spec openspec/specs/embargo-geheimhouding/spec.md#requirement-req-emb-004-opheffing-workflow-routing-into-the-normal-publication-machinery
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ReadsRestrictionObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\TestCase;

final class ReadsRestrictionObjectsTest extends TestCase {

	/**
	 * A caller read finds in the decidiq register with RBAC and multitenancy on, and returns the payload.
	 *
	 * @return void
	 */
	public function testCallerReadAppliesRbacAndReturnsPayload(): void {
		$service = $this->objectService(entity: new class {
			/**
			 * @return array<string, string>
			 */
			public function getObject(): array {
				return ['id' => 'r-1', 'title' => 'Embargo'];
			}
		});
		$host = $this->host(objectService: $service);

		$this->assertSame(['id' => 'r-1', 'title' => 'Embargo'], $host->read(id: 'r-1', source: ['schema' => 'restriction', 'asCaller' => true]));

		[$id, $options, $rbac, $multitenancy] = $service->calls[0];
		$this->assertSame('r-1', $id);
		$this->assertInstanceOf(ObjectFindOptions::class, $options);
		$this->assertSame('decidiq', $options->register);
		$this->assertSame('restriction', $options->schema);
		$this->assertTrue($rbac);
		$this->assertTrue($multitenancy);
	}//end testCallerReadAppliesRbacAndReturnsPayload()

	/**
	 * A system read turns RBAC and multitenancy off; an entity without getObject() falls back to jsonSerialize().
	 *
	 * @return void
	 */
	public function testSystemReadSkipsRbac(): void {
		$service = $this->objectService(entity: new class implements \JsonSerializable {
			/**
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'd-1'];
			}
		});
		$host = $this->host(objectService: $service);

		$this->assertSame(['id' => 'd-1'], $host->read(id: 'd-1', source: ['schema' => 'decision', 'asCaller' => false]));
		$this->assertFalse($service->calls[0][2]);
		$this->assertFalse($service->calls[0][3]);
	}//end testSystemReadSkipsRbac()

	/**
	 * An object OpenRegister does not find is null.
	 *
	 * @return void
	 */
	public function testMissingObjectIsNull(): void {
		$host = $this->host(objectService: $this->objectService(entity: null));
		$this->assertNull($host->read(id: 'gone', source: ['schema' => 'restriction', 'asCaller' => true]));
	}//end testMissingObjectIsNull()

	/**
	 * A fake object service whose find() records its arguments and answers $entity.
	 *
	 * @param object|null $entity What find() returns
	 *
	 * @return object
	 */
	private function objectService(?object $entity): object {
		return new class($entity) {
			/**
			 * @var list<array{0: string, 1: ObjectFindOptions, 2: bool, 3: bool}>
			 */
			public array $calls = [];

			public function __construct(private readonly ?object $entity) {
			}

			public function find(string $id, ObjectFindOptions $options, bool $_rbac, bool $_multitenancy): ?object {
				$this->calls[] = [$id, $options, $_rbac, $_multitenancy];
				return $this->entity;
			}
		};
	}//end objectService()

	/**
	 * A class using the trait around the given object service.
	 *
	 * @param object $objectService The fake object service
	 *
	 * @return object
	 */
	private function host(object $objectService): object {
		return new class($objectService) {
			use ReadsRestrictionObjects;

			public function __construct(private readonly object $objectService) {
			}

			/**
			 * @param array{schema: string, asCaller: bool} $source Where and how to read
			 *
			 * @return array<string, mixed>|null
			 */
			public function read(string $id, array $source): ?array {
				return $this->loadObject(id: $id, source: $source);
			}
		};
	}//end host()
}//end class
