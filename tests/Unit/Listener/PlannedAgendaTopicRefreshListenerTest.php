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
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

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
			objectService: $this->createMock(type: ObjectServiceInterface::class),
			schemaResolver: $this->createMock(type: ListenerSchemaResolverInterface::class),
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
		$objectService = $this->createMock(type: ObjectServiceInterface::class);
		$objectService->method('find')->willReturn($topic);
		$objectService->expects($this->once())->method('runAsSystem')->willReturnCallback(static fn (callable $operation) => $operation());
		$objectService->expects($this->once())->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options) use (&$saved, $topic): ObjectEntity {
				$saved = ['object' => $object, 'uuid' => $options->uuid];
				return $topic;
			}
		);

		$resolver = $this->createMock(type: ListenerSchemaResolverInterface::class);
		$resolver->method('matchesSchema')->willReturn(true);

		$listener = new PlannedAgendaTopicRefreshListener(objectService: $objectService, schemaResolver: $resolver, logger: new NullLogger());
		$listener->handle(new ObjectCreatedEvent($track));

		self::assertSame(expected: ['object' => ['id' => 'topic-1', 'subject' => 'Housing'], 'uuid' => 'topic-1'], actual: $saved);
	}//end testACreatedTrackResavesItsTopicAsTheSystem()

	/**
	 * A track entity with the given payload.
	 *
	 * @param array<string, mixed> $data The payload.
	 *
	 * @return ObjectEntity
	 */
	private function track(array $data): ObjectEntity {
		$track = new ObjectEntity();
		$track->setUuid('track-1');
		$track->setObject($data);
		return $track;
	}//end track()

	/**
	 * A resolver that says whether the event is about a planned agenda item.
	 *
	 * @param bool $matches Whether the schema matches.
	 *
	 * @return ListenerSchemaResolverInterface
	 */
	private function resolver(bool $matches): ListenerSchemaResolverInterface {
		$resolver = $this->createMock(type: ListenerSchemaResolverInterface::class);
		$resolver->method('matchesSchema')->willReturn($matches);
		return $resolver;
	}//end resolver()

	/**
	 * A moved track re-saves both topics, and a deleted track re-saves its old topic.
	 *
	 * @return void
	 */
	public function testAnUpdatedAndADeletedTrackResaveTheirTopics(): void {
		$found = [];
		$objectService = $this->createMock(type: ObjectServiceInterface::class);
		$objectService->method('find')->willReturnCallback(
			function (string $id) use (&$found): ObjectEntity {
				$found[] = $id;
				$topic = new ObjectEntity();
				$topic->setUuid($id);
				$topic->setObject(['subject' => $id]);
				return $topic;
			}
		);
		$objectService->method('runAsSystem')->willReturnCallback(static fn (callable $operation) => $operation());
		$objectService->expects($this->exactly(3))->method('saveObject')->willReturn(new ObjectEntity());

		$listener = new PlannedAgendaTopicRefreshListener(objectService: $objectService, schemaResolver: $this->resolver(matches: true), logger: new NullLogger());
		$listener->handle(new ObjectUpdatedEvent($this->track(['parentItem' => 'topic-2']), $this->track(['parentItem' => 'topic-1'])));
		$listener->handle(new ObjectDeletedEvent($this->track(['parentItem' => 'topic-3'])));

		self::assertSame(expected: ['topic-1', 'topic-2', 'topic-3'], actual: $found);
	}//end testAnUpdatedAndADeletedTrackResaveTheirTopics()

	/**
	 * A track of another schema, and an event that is not an object event, change nothing.
	 *
	 * @return void
	 */
	public function testAnotherSchemaAndOtherEventsAreIgnored(): void {
		$objectService = $this->createMock(type: ObjectServiceInterface::class);
		$objectService->expects($this->never())->method('find');
		$objectService->expects($this->never())->method('saveObject');

		$other = new PlannedAgendaTopicRefreshListener(objectService: $objectService, schemaResolver: $this->resolver(matches: false), logger: new NullLogger());
		$other->handle(new ObjectCreatedEvent($this->track(['parentItem' => 'topic-1'])));

		$matching = new PlannedAgendaTopicRefreshListener(objectService: $objectService, schemaResolver: $this->resolver(matches: true), logger: new NullLogger());
		$matching->handle(new \OCP\EventDispatcher\Event());
	}//end testAnotherSchemaAndOtherEventsAreIgnored()

	/**
	 * A topic that no longer exists is skipped, and a failing save is logged, never thrown.
	 *
	 * @return void
	 */
	public function testAMissingTopicIsSkippedAndAFailingSaveIsLogged(): void {
		$objectService = $this->createMock(type: ObjectServiceInterface::class);
		$lookups = 0;
		$objectService->method('find')->willReturnCallback(static function () use (&$lookups): ?ObjectEntity {
			$lookups++;
			return ($lookups === 1) ? null : new ObjectEntity();
		});
		$objectService->method('runAsSystem')->willThrowException(new RuntimeException('database down'));
		$objectService->expects($this->never())->method('saveObject');

		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('could not be refreshed'),
			['topic' => 'topic-1', 'msg' => 'database down']
		);

		$listener = new PlannedAgendaTopicRefreshListener(objectService: $objectService, schemaResolver: $this->resolver(matches: true), logger: $logger);
		$listener->handle(new ObjectCreatedEvent($this->track(['parentItem' => 'topic-0'])));
		$listener->handle(new ObjectCreatedEvent($this->track(['parentItem' => 'topic-1'])));
	}//end testAMissingTopicIsSkippedAndAFailingSaveIsLogged()
}//end class
