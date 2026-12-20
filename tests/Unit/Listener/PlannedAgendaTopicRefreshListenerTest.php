<?php

/**
 * Unit tests for PlannedAgendaTopicRefreshListener::affectedTopics().
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/termijnagenda-register/spec.md#requirement-req-ltat-001-a-long-term-agenda-item-can-be-a-track-under-a-topic
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Listener;

use OCA\Decidiq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Decidiq\Listener\PlannedAgendaTopicRefreshListener;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Which topics a track change re-saves.
 */
class PlannedAgendaTopicRefreshListenerTest extends TestCase {

	/**
	 * The listener under test.
	 *
	 * @return PlannedAgendaTopicRefreshListener
	 */
	private function listener(): PlannedAgendaTopicRefreshListener {
		return new PlannedAgendaTopicRefreshListener(
			objectService: $this->createMock(originalClassName: ObjectServiceInterface::class),
			schemaResolver: $this->createMock(originalClassName: ListenerSchemaResolverInterface::class),
			logger: new NullLogger()
		);
	}//end listener()

	/**
	 * A new track, a deleted track and a realised track each refresh their topic.
	 *
	 * @return void
	 */
	public function testACreatedDeletedOrRealisedTrackRefreshesItsTopic(): void {
		$listener = $this->listener();

		self::assertSame(expected: ['topic-1'], actual: $listener->affectedTopics(new: ['parentItem' => 'topic-1', 'lifecycle' => 'planned'], old: null));
		self::assertSame(expected: ['topic-1'], actual: $listener->affectedTopics(new: null, old: ['parentItem' => 'topic-1']));
		self::assertSame(
			expected: ['topic-1'],
			actual: $listener->affectedTopics(new: ['parentItem' => 'topic-1', 'lifecycle' => 'realised'], old: ['parentItem' => 'topic-1', 'lifecycle' => 'planned'])
		);
	}//end testACreatedDeletedOrRealisedTrackRefreshesItsTopic()

	/**
	 * A track that moves refreshes both topics; an unchanged one and a topic refresh nothing.
	 *
	 * @return void
	 */
	public function testAMoveRefreshesBothAndNoChangeRefreshesNothing(): void {
		$listener = $this->listener();

		self::assertSame(
			expected: ['topic-1', 'topic-2'],
			actual: $listener->affectedTopics(new: ['parentItem' => 'topic-2', 'lifecycle' => 'planned'], old: ['parentItem' => 'topic-1', 'lifecycle' => 'planned'])
		);
		self::assertSame(
			expected: [],
			actual: $listener->affectedTopics(new: ['parentItem' => 'topic-1', 'lifecycle' => 'planned', 'subject' => 'b'], old: ['parentItem' => 'topic-1', 'lifecycle' => 'planned', 'subject' => 'a'])
		);
		self::assertSame(expected: [], actual: $listener->affectedTopics(new: ['subject' => 'A topic'], old: null));
	}//end testAMoveRefreshesBothAndNoChangeRefreshesNothing()

	/**
	 * A created track re-saves its topic as the system, without the topic's @self, so OpenRegister rewrites the counts.
	 *
	 * @return void
	 */
	public function testACreatedTrackResavesItsTopicAsTheSystem(): void {
		$track = new ObjectEntity();
		$track->setUuid('track-1');
		$track->setObject(['parentItem' => 'topic-1', 'lifecycle' => 'planned']);

		$topic = new ObjectEntity();
		$topic->setUuid('topic-1');
		$topic->setObject(['subject' => 'Housing', '@self' => ['id' => 'topic-1']]);

		$saved         = [];
		$objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objectService->method('find')->willReturn($topic);
		$objectService->expects($this->once())->method('runAsSystem')->willReturnCallback(static fn (callable $operation) => $operation());
		$objectService->expects($this->once())->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options) use (&$saved, $topic): ObjectEntity {
				$saved = ['object' => $object, 'uuid' => $options->uuid];
				return $topic;
			}
		);

		$resolver = $this->createMock(originalClassName: ListenerSchemaResolverInterface::class);
		$resolver->method('matchesSchema')->willReturn(true);

		$listener = new PlannedAgendaTopicRefreshListener(objectService: $objectService, schemaResolver: $resolver, logger: new NullLogger());
		$listener->handle(new ObjectCreatedEvent($track));

		self::assertSame(expected: ['object' => ['id' => 'topic-1', 'subject' => 'Housing'], 'uuid' => 'topic-1'], actual: $saved);
	}//end testACreatedTrackResavesItsTopicAsTheSystem()
}//end class
