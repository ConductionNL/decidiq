<?php

/**
 * Edge-case unit tests for PlannedAgendaTrackGuardListener.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Listener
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

namespace OCA\Decidiq\Tests\Unit\Listener;

use OCA\Decidiq\Listener\PlannedAgendaTrackGuardListener;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Foreign events, a deleted topic, untitled items and expanded references.
 */
#[CoversClass(\OCA\Decidiq\Listener\PlannedAgendaTrackGuardListener::class)]
#[UsesClass(\OCA\Decidiq\Listener\SaveGuardEvent::class)]
#[UsesClass(\OCA\Decidiq\Listener\EntityPayloadReader::class)]
class PlannedAgendaTrackGuardListenerEdgeTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * Listener under test.
	 *
	 * @var PlannedAgendaTrackGuardListener
	 */
	private PlannedAgendaTrackGuardListener $listener;

	/**
	 * Build the listener.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects  = $this->createMock(ObjectServiceInterface::class);
		$this->listener = new PlannedAgendaTrackGuardListener($this->objects, new NullLogger());
	}//end setUp()

	/**
	 * An entity double with the given row.
	 *
	 * @param array<string,mixed> $row The row.
	 *
	 * @return ObjectEntity&MockObject
	 */
	private function entity(array $row): ObjectEntity&MockObject {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn($row);
		$entity->method('jsonSerialize')->willReturn($row);
		return $entity;
	}//end entity()

	/**
	 * An event that is no save is ignored.
	 *
	 * @return void
	 */
	public function testOtherEventsAreIgnored(): void {
		$this->objects->expects(self::never())->method('find');
		$event = new Event();

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
	}//end testOtherEventsAreIgnored()

	/**
	 * A topic that no longer exists does not block the save.
	 *
	 * @return void
	 */
	public function testDeletedTopicDoesNotBlock(): void {
		$this->objects->expects(self::once())->method('find')
			->with('gone', self::anything())
			->willThrowException(new DoesNotExistException('gone'));
		$event = new ObjectCreatingEvent($this->entity(['subject' => 'Track', 'parentItem' => ['id' => ' gone ']]));

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
	}//end testDeletedTopicDoesNotBlock()

	/**
	 * An untitled track under an untitled track is refused naming "this item".
	 *
	 * @return void
	 */
	public function testUntitledParentIsNamedThisItem(): void {
		$this->objects->method('find')->willReturn($this->entity(['parentItem' => ['uuid' => 'topic']]));
		$event = new ObjectUpdatingEvent($this->entity(['id' => 'new', 'parentItem' => 'track']));

		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(
			['message' => 'The item was not saved: "this item" is itself a track, so it cannot have tracks. Add this track to its topic instead.'],
			$event->getErrors()
		);
	}//end testUntitledParentIsNamedThisItem()

	/**
	 * A create event that carries no object reads nothing and refuses nothing.
	 *
	 * @return void
	 */
	public function testACreateWithoutAnObjectIsIgnored(): void {
		$this->objects->expects(self::never())->method('find');
		$event = new Event();

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
	}//end testACreateWithoutAnObjectIsIgnored()
}//end class
