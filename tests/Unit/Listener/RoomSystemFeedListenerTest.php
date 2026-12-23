<?php

/**
 * Unit tests for RoomSystemFeedListener: created objects and a failing room system.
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

use OCA\Decidiq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Decidiq\Listener\RoomSystemFeedListener;
use OCA\Decidiq\Service\RoomSystemFeed;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for RoomSystemFeedListener.
 */
#[CoversClass(\OCA\Decidiq\Listener\RoomSystemFeedListener::class)]
#[UsesClass(\OCA\Decidiq\Listener\EntityPayloadReader::class)]
class RoomSystemFeedListenerTest extends TestCase {

	/**
	 * A created meeting entity.
	 *
	 * @return ObjectEntity
	 */
	private function meeting(): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn(['title' => 'Raad']);
		$entity->method('getUuid')->willReturn('m1');
		return $entity;
	}//end meeting()

	/**
	 * A schema resolver answering `meeting`.
	 *
	 * @return ListenerSchemaResolverInterface
	 */
	private function resolver(): ListenerSchemaResolverInterface {
		$resolver = $this->createMock(ListenerSchemaResolverInterface::class);
		$resolver->method('schemaSlug')->willReturn('meeting');
		return $resolver;
	}//end resolver()

	/**
	 * A created object has no previous state.
	 *
	 * @return void
	 */
	public function testACreatedObjectIsPassedWithoutAnOldRow(): void {
		$feed = $this->createMock(RoomSystemFeed::class);
		$feed->expects($this->once())->method('agendaChanged')->with(['id' => 'm1', 'title' => 'Raad'], [])->willReturn(true);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		(new RoomSystemFeedListener($feed, $this->resolver(), $logger))->handle(new ObjectCreatedEvent($this->meeting()));
	}//end testACreatedObjectIsPassedWithoutAnOldRow()

	/**
	 * A room system that fails is logged; the save is never broken.
	 *
	 * @return void
	 */
	public function testAFailingRoomSystemIsLogged(): void {
		$feed = $this->createMock(RoomSystemFeed::class);
		$feed->method('agendaChanged')->willThrowException(new RuntimeException('room offline'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with('Decidiq: the room system could not be updated', ['exception' => 'room offline']);

		(new RoomSystemFeedListener($feed, $this->resolver(), $logger))->handle(new ObjectCreatedEvent($this->meeting()));
	}//end testAFailingRoomSystemIsLogged()

}//end class
