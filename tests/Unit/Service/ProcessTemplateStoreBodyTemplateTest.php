<?php

/**
 * Tests for ProcessTemplateStore::bodyTemplate().
 *
 * A governance body names its process template by slug or UUID; the store
 * resolves it and answers null whenever there is nothing to resolve.
 *
 * @category  Test
 * @package   OCA\Decidiq\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/decidiq
 *
 * @spec openspec/specs/process-configuration/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ProcessTemplateStore;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins how a governance body's process template is resolved.
 */
class ProcessTemplateStoreBodyTemplateTest extends TestCase {

	/**
	 * The ObjectService double.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The store under test.
	 *
	 * @var ProcessTemplateStore
	 */
	private ProcessTemplateStore $store;

	/**
	 * Build the store with fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->store = new ProcessTemplateStore(objectService: $this->objects, logger: $this->logger);

	}//end setUp()

	/**
	 * An entity carrying the given object.
	 *
	 * @param array<string, mixed> $object The object data
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $object): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('body-1');
		$entity->setObject($object);
		return $entity;

	}//end entity()

	/**
	 * No body id (null or empty) looks nothing up.
	 *
	 * @return void
	 */
	public function testNoBodyIdLooksNothingUp(): void {
		$this->objects->expects($this->never())->method('find');
		$this->objects->expects($this->never())->method('findAll');

		$this->assertNull($this->store->bodyTemplate(null));
		$this->assertNull($this->store->bodyTemplate(''));

	}//end testNoBodyIdLooksNothingUp()

	/**
	 * A missing body has no template.
	 *
	 * @return void
	 */
	public function testAMissingBodyHasNoTemplate(): void {
		$this->objects->expects($this->once())->method('find')->with('body-1', $this->anything())->willReturn(null);
		$this->objects->expects($this->never())->method('findAll');

		$this->assertNull($this->store->bodyTemplate('body-1'));

	}//end testAMissingBodyHasNoTemplate()

	/**
	 * A body without a (string, non-empty) processTemplate has no template.
	 *
	 * @return void
	 */
	public function testABodyNamingNoTemplateHasNone(): void {
		$this->objects->method('find')->willReturnOnConsecutiveCalls(
			$this->entity(['name' => 'Raad']),
			$this->entity(['processTemplate' => ['slug' => 'x']]),
			$this->entity(['processTemplate' => ''])
		);
		$this->objects->expects($this->never())->method('findAll');
		$this->logger->expects($this->never())->method('debug');

		$this->assertNull($this->store->bodyTemplate('body-1'));
		$this->assertNull($this->store->bodyTemplate('body-1'));
		$this->assertNull($this->store->bodyTemplate('body-1'));

	}//end testABodyNamingNoTemplateHasNone()

	/**
	 * A body's template slug resolves through the process-template schema.
	 *
	 * @return void
	 */
	public function testABodyTemplateResolvesBySlug(): void {
		$this->objects->method('find')->willReturn($this->entity(['processTemplate' => 'association-alv']));
		$this->objects->expects($this->once())->method('findAll')->with(
			$this->callback(
				static fn (array $query): bool => ($query['filters']['slug'] ?? null) === 'association-alv'
					&& ($query['filters']['schema'] ?? null) === 'process-template'
			)
		)->willReturn([['slug' => 'association-alv', 'states' => ['draft']]]);

		$this->assertSame(['slug' => 'association-alv', 'states' => ['draft']], $this->store->bodyTemplate('body-1'));

	}//end testABodyTemplateResolvesBySlug()

	/**
	 * A failing lookup is logged and answers null.
	 *
	 * @return void
	 */
	public function testAFailingLookupAnswersNull(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('register down'));
		$this->logger->expects($this->once())->method('debug')->with(
			'Decidiq: body template resolution skipped',
			['error' => 'register down']
		);

		$this->assertNull($this->store->bodyTemplate('body-1'));

	}//end testAFailingLookupAnswersNull()
}//end class
