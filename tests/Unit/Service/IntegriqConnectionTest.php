<?php

/**
 * Unit tests for IntegriqConnection: link lookup and response status.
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

use OCA\Decidiq\Service\IntegriqConnection;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for IntegriqConnection.
 */
#[CoversClass(\OCA\Decidiq\Service\IntegriqConnection::class)]
class IntegriqConnectionTest extends TestCase {

	/**
	 * A store that cannot be read means the connection is not linked.
	 *
	 * @return void
	 */
	public function testAnUnreadableStoreIsNotLinked(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willThrowException(new RuntimeException('integriq not installed'));

		$this->assertFalse((new IntegriqConnection(objectService: $objects))->isLinked('case-system'));
	}//end testAnUnreadableStoreIsNotLinked()

	/**
	 * Connections without a source are skipped; the first with one is followed.
	 *
	 * @return void
	 */
	public function testConnectionsWithoutASourceAreSkipped(): void {
		$source  = $this->createMock(ObjectEntity::class);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn(['results' => [['app' => 'decidiq'], ['source' => 'src-1']]]);
		$objects->expects($this->once())
			->method('find')
			->with('src-1', $this->callback(static fn ($options): bool => $options->schema === 'source' && $options->register === 'integriq'))
			->willReturn($source);

		$connection = new IntegriqConnection(objectService: $objects);

		$this->assertSame($source, $connection->source('case-system'));
	}//end testConnectionsWithoutASourceAreSkipped()

	/**
	 * Only connections without a source mean there is no source.
	 *
	 * @return void
	 */
	public function testNoSourceAtAll(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn([['source' => '']]);
		$objects->expects($this->never())->method('find');

		$this->assertFalse((new IntegriqConnection(objectService: $objects))->isLinked('case-system'));
	}//end testNoSourceAtAll()

	/**
	 * The status comes from the response, else from the stored object's response, else 200.
	 *
	 * @return void
	 */
	public function testStatusOf(): void {
		$connection = new IntegriqConnection(objectService: $this->createMock(ObjectServiceInterface::class));
		$stored     = new class {
			public function getObject(): array {
				return ['response' => ['statusCode' => 404]];
			}
		};
		$direct     = new class {
			public function getResponse(): array {
				return ['statusCode' => 502];
			}
		};

		$this->assertSame(404, $connection->statusOf($stored));
		$this->assertSame(502, $connection->statusOf($direct));
		$this->assertSame(200, $connection->statusOf('nothing'));
	}//end testStatusOf()

}//end class
