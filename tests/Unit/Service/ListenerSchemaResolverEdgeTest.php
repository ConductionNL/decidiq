<?php

/**
 * Edge-case unit tests for ListenerSchemaResolver.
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

use OCA\Decidiq\Service\ListenerSchemaResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Throwing accessors, integer schema ids in a row and a declared getSchemaSlug().
 */
#[CoversClass(\OCA\Decidiq\Service\ListenerSchemaResolver::class)]
class ListenerSchemaResolverEdgeTest extends TestCase {

	/**
	 * A resolver whose schema mapper knows schema 12 as "meeting".
	 *
	 * @return ListenerSchemaResolver
	 */
	private function resolver(): ListenerSchemaResolver {
		$mapper = new class {
			/**
			 * Find a schema.
			 *
			 * @param string $id The id.
			 *
			 * @return object
			 */
			public function find(string $id): object {
				return new class($id) {
					/**
					 * Constructor.
					 *
					 * @param string $id The id.
					 */
					public function __construct(private string $id) {
					}

					/**
					 * The slug.
					 *
					 * @return string
					 */
					public function getSlug(): string {
						return $this->id === '12' ? 'Meeting' : '';
					}
				};
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\\OpenRegister\\Db\\SchemaMapper')->willReturn($mapper);
		return new ListenerSchemaResolver(container: $container, logger: $this->createMock(LoggerInterface::class));
	}//end resolver()

	/**
	 * An accessor that throws reads as empty.
	 *
	 * @return void
	 */
	public function testThrowingAccessorReadsEmpty(): void {
		$entity = new class {
			/**
			 * Fail.
			 *
			 * @return string
			 */
			public function getSchema(): string {
				throw new \RuntimeException('not loaded');
			}
		};

		$this->assertSame('', $this->resolver()->readValue($entity, 'getSchema'));
		$this->assertSame('', $this->resolver()->schemaSlug($entity));
	}//end testThrowingAccessorReadsEmpty()

	/**
	 * An integer schema id in the row is resolved through the schema mapper.
	 *
	 * @return void
	 */
	public function testIntegerRowSchemaIsResolved(): void {
		$this->assertSame('meeting', $this->resolver()->schemaSlug(null, ['_schema' => 12]));
		$this->assertTrue($this->resolver()->matchesSchema(null, 'MEETING', ['schema' => 12]));
	}//end testIntegerRowSchemaIsResolved()

	/**
	 * A declared getSchemaSlug() wins over getSchema().
	 *
	 * @return void
	 */
	public function testDeclaredSchemaSlugWins(): void {
		$entity = new class {
			/**
			 * The slug.
			 *
			 * @return string
			 */
			public function getSchemaSlug(): string {
				return 'Agenda-Item';
			}

			/**
			 * The id.
			 *
			 * @return string
			 */
			public function getSchema(): string {
				return '12';
			}
		};

		$this->assertSame('agenda-item', $this->resolver()->schemaSlug($entity));
	}//end testDeclaredSchemaSlugWins()

}//end class
