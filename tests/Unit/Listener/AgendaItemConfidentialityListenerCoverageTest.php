<?php

/**
 * Edge-case tests for AgendaItemConfidentialityListener.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Listener;

use OCP\EventDispatcher\Event;
use OCA\Decidiq\Listener\AgendaItemConfidentialityListener;
use OCA\Decidiq\Service\ListenerSchemaResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Decidiq\Listener\ClosedItemObjects;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Events without an object, foreign schemas, missing items and reference objects.
 */
#[CoversClass(\OCA\Decidiq\Listener\AgendaItemConfidentialityListener::class)]
#[UsesClass(\OCA\Decidiq\Service\ListenerSchemaResolver::class)]
#[UsesClass(\OCA\Decidiq\Listener\EntityPayloadReader::class)]
#[UsesClass(\OCA\Decidiq\Listener\ClosedItemAudience::class)]
#[UsesClass(\OCA\Decidiq\Service\ReferenceId::class)]
#[CoversClass(ClosedItemObjects::class)]
#[UsesClass(\OCA\Decidiq\Support\RegisterOptions::class)]
class AgendaItemConfidentialityListenerCoverageTest extends TestCase {

	/**
	 * The object service mock.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * The listener under test.
	 *
	 * @var AgendaItemConfidentialityListener
	 */
	private AgendaItemConfidentialityListener $listener;

	/**
	 * Every saveObject() call, as [schema, uuid, object].
	 *
	 * @var array<int,array{0:string,1:string,2:array<string,mixed>}>
	 */
	private array $saved = [];

	/**
	 * The logger mock: any warning means the listener swallowed a failure.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up the listener with the real schema resolver.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				$this->saved[] = [(string)$options->target->schema, (string)$options->uuid, $object];
				return new ObjectEntity();
			}
		);

		$mapper = new class {
			/**
			 * Resolve a schema by id.
			 *
			 * @param string|int $id Schema id.
			 *
			 * @return Schema
			 */
			public function find(string|int $id): Schema {
				$slugs = ['41' => 'agenda-item', '52' => 'digital-document', '83' => 'confidentiality-restriction', '93' => 'meeting'];
				if (isset($slugs[(string)$id]) === false) {
					throw new RuntimeException('Schema ' . $id . ' does not exist');
				}

				$schema = new Schema();
				$schema->setSlug($slugs[(string)$id]);
				return $schema;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($mapper);

		$this->logger = $this->createMock(LoggerInterface::class);
		$this->logger->expects(self::never())->method('warning');
		$this->listener = new AgendaItemConfidentialityListener(
			objectService: $this->objectService,
			schemaResolver: new ListenerSchemaResolver(container: $container, logger: $this->createMock(LoggerInterface::class)),
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * A production-shaped entity.
	 *
	 * @param string|null          $uuid     Object id.
	 * @param string               $schemaId Numeric schema id.
	 * @param array<string, mixed> $payload  Stored payload.
	 *
	 * @return ObjectEntity
	 */
	private function entity(?string $uuid, string $schemaId, array $payload): ObjectEntity {
		$entity = new ObjectEntity();
		if ($uuid !== null) {
			$entity->setUuid($uuid);
		}

		$entity->setRegister('7');
		$entity->setSchema($schemaId);
		$entity->setObject($payload);
		return $entity;
	}//end entity()

	/**
	 * Events that carry no object touch nothing.
	 *
	 * @return void
	 */
	public function testEventsWithoutAnObjectTouchNothing(): void {
		$this->objectService->expects(self::never())->method('find');
		$this->objectService->expects(self::never())->method('findAll');

		$creating = new Event();
		$this->listener->handle($creating);

		self::assertFalse($creating->isPropagationStopped());
		self::assertSame([], $this->saved);
	}//end testEventsWithoutAnObjectTouchNothing()

	/**
	 * A saved object of another schema (a meeting) is neither an item nor a restriction.
	 *
	 * @return void
	 */
	public function testAnObjectOfAnotherSchemaIsIgnoredAfterSave(): void {
		$this->objectService->expects(self::never())->method('find');
		$this->objectService->expects(self::never())->method('findAll');

		$this->listener->handle(new ObjectCreatedEvent($this->entity(uuid: 'm-1', schemaId: '93', payload: ['public' => false, 'scope' => 'item', 'lifecycle' => 'imposed', 'targetAgendaItem' => 'item-1'])));

		self::assertSame([], $this->saved);
	}//end testAnObjectOfAnotherSchemaIsIgnoredAfterSave()

	/**
	 * An imposed item restriction without a target agenda item closes nothing.
	 *
	 * @return void
	 */
	public function testAnImposedRestrictionWithoutTargetClosesNothing(): void {
		$this->objectService->expects(self::never())->method('find');
		$this->objectService->expects(self::never())->method('findAll');

		$this->listener->handle(new ObjectCreatedEvent($this->entity(uuid: 'gh-1', schemaId: '83', payload: ['scope' => 'item', 'lifecycle' => 'imposed'])));

		self::assertSame([], $this->saved);
	}//end testAnImposedRestrictionWithoutTargetClosesNothing()

	/**
	 * An imposed restriction on an item that no longer exists closes nothing.
	 *
	 * @return void
	 */
	public function testAnImposedRestrictionOnAMissingItemClosesNothing(): void {
		$this->objectService->expects(self::once())->method('find')->willReturn(null);
		$this->objectService->expects(self::never())->method('findAll');

		$restriction = $this->entity(uuid: 'gh-1', schemaId: '83', payload: ['scope' => 'item', 'lifecycle' => 'imposed', 'targetAgendaItem' => ['id' => 'item-404']]);
		$this->listener->handle(new ObjectCreatedEvent($restriction));

		self::assertSame([], $this->saved);
	}//end testAnImposedRestrictionOnAMissingItemClosesNothing()

	/**
	 * A non-public item without any id cannot have its papers looked up.
	 *
	 * @return void
	 */
	public function testANonPublicItemWithoutIdLooksUpNoPapers(): void {
		$this->objectService->expects(self::never())->method('findAll');

		$this->listener->handle(new ObjectCreatedEvent($this->entity(uuid: null, schemaId: '41', payload: ['public' => false])));

		self::assertSame([], $this->saved);
	}//end testANonPublicItemWithoutIdLooksUpNoPapers()

	/**
	 * A paper referencing its item as an object (with uuid) is still closed.
	 *
	 * @return void
	 */
	public function testAPaperReferencingItsItemAsAnObjectIsClosed(): void {
		$this->objectService->expects(self::once())->method('find')
			->with('item-7')
			->willReturn($this->entity(uuid: 'item-7', schemaId: '41', payload: ['public' => false]));

		$new = $this->entity(uuid: 'paper-9', schemaId: '52', payload: ['agendaItem' => ['uuid' => 'item-7']]);
		$event = new ObjectUpdatingEvent($new, $new);
		$this->listener->handle($event);

		self::assertSame(['public' => false], $event->getModifiedData());
	}//end testAPaperReferencingItsItemAsAnObjectIsClosed()
}//end class
