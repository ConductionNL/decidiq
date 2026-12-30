<?php

/**
 * Unit tests for OriObjects: the public ORI API reads an object as an array,
 * and an object it cannot read is not found, never an error.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/public-publication/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\OriObjects;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

final class OriObjectsTest extends TestCase {

	/**
	 * OriObjects over a container whose object service has the given find().
	 *
	 * @param callable $find What the object service's find() does.
	 *
	 * @return OriObjects
	 */
	private function objects(callable $find): OriObjects {
		$service = new class($find) {
			/**
			 * Constructor.
			 *
			 * @param callable $find The find behaviour.
			 */
			public function __construct(private readonly mixed $find) {
			}

			/**
			 * Find an object.
			 *
			 * @param string $id      The id.
			 * @param mixed  $options The find options.
			 *
			 * @return mixed
			 */
			public function find(string $id, mixed $options): mixed {
				return ($this->find)($id, $options);
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->atLeastOnce())
			->method('get')
			->with('OCA\\OpenRegister\\Service\\ObjectService')
			->willReturn($service);

		return new OriObjects($container);
	}//end objects()

	/**
	 * A found object comes back serialised, asked for in the decidiq register and the given schema.
	 *
	 * @return void
	 */
	public function testAFoundObjectIsReturnedSerialised(): void {
		$seen   = null;
		$entity = new class() {
			/**
			 * The serialised object.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'd-1', 'title' => 'Decision'];
			}
		};

		$objects = $this->objects(
			static function (string $id, mixed $options) use (&$seen, $entity): object {
				$seen = [$id, $options];
				return $entity;
			}
		);

		$this->assertSame(['id' => 'd-1', 'title' => 'Decision'], $objects->find('d-1', 'decision'));
		$this->assertSame('d-1', $seen[0]);
		$this->assertSame('decidiq', $seen[1]->register);
		$this->assertSame('decision', $seen[1]->schema);
	}//end testAFoundObjectIsReturnedSerialised()

	/**
	 * An unknown id, and an id that OpenRegister refuses by throwing, are both not found.
	 *
	 * @return void
	 */
	public function testAnUnknownOrHiddenObjectIsNotFound(): void {
		$this->assertNull($this->objects(static fn (): mixed => null)->find('x', 'decision'));
		$this->assertNull(
			$this->objects(static fn (): never => throw new DoesNotExistException('hidden'))->find('x', 'decision')
		);
	}//end testAnUnknownOrHiddenObjectIsNotFound()

	/**
	 * Any other failure is not swallowed as "not found".
	 *
	 * @return void
	 */
	public function testAnotherFailureIsNotHidden(): void {
		$objects = $this->objects(static fn (): never => throw new RuntimeException('database down'));

		$this->expectException(RuntimeException::class);
		$objects->find('x', 'decision');
	}//end testAnotherFailureIsNotHidden()

	/**
	 * A publication rule's lookup row is passed on, and a missing object gives null.
	 *
	 * @return void
	 */
	public function testARuledRowIsPassedOnAndAMissingOneIsNull(): void {
		$objects = new OriObjects($this->createStub(ContainerInterface::class));

		$this->assertSame(['id' => 'v-1'], $objects->ruledRow(static fn (): array => ['id' => 'v-1']));
		$this->assertNull($objects->ruledRow(static fn (): never => throw new DoesNotExistException('no such vote')));
		$this->assertNull($objects->ruledRow(static fn (): mixed => null));
	}//end testARuledRowIsPassedOnAndAMissingOneIsNull()
}//end class
