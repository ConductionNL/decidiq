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
}//end class
