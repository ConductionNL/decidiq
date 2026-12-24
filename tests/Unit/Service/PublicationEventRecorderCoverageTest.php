<?php

/**
 * Unit tests for the remaining PublicationEventRecorder paths.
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
 * @spec openspec/specs/public-publication/spec.md#requirement-req-psd-002-agendas-papers-decisions-and-minutes-are-recorded-as-events
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\PublicationEventRecorder;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Agenda publication, unknown sources, relation shapes and failing reads and writes.
 *
 *
 * @spec openspec/specs/public-publication/spec.md#requirement-req-psd-002-agendas-papers-decisions-and-minutes-are-recorded-as-events
 */
#[CoversClass(\OCA\Decidiq\Service\PublicationEventRecorder::class)]
final class PublicationEventRecorderCoverageTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Saved events.
	 *
	 * @var list<array<string,mixed>>
	 */
	private array $saved = [];

	/**
	 * The recorder under test.
	 *
	 * @var PublicationEventRecorder
	 */
	private PublicationEventRecorder $recorder;

	/**
	 * Build the recorder over a capturing object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->objects->method('saveObject')->willReturnCallback(
			function (array $object): ObjectEntity {
				$this->saved[] = $object;
				return $this->createMock(ObjectEntity::class);
			}
		);
		$this->recorder = new PublicationEventRecorder(objectService: $this->objects, logger: $this->logger);
	}//end setUp()

	/**
	 * A first publication records "Agenda published", unpublished, with the body taken from a relation object.
	 *
	 * @return void
	 */
	public function testAgendaPublished(): void {
		$this->recorder->agendaPublished(meetingId: 'm-1', meeting: ['title' => 'Raad', 'governanceBody' => ['id' => 'body-1']], revised: false);

		$this->assertCount(1, $this->saved);
		$event = $this->saved[0];
		$this->assertSame('agenda', $event['kind']);
		$this->assertSame('body-1', $event['governanceBody']);
		$this->assertSame('m-1', $event['meeting']);
		$this->assertSame('meeting', $event['objectType']);
		$this->assertSame('m-1', $event['objectId']);
		$this->assertSame('Raad', $event['title']);
		$this->assertSame('Agenda published', $event['summary']);
		$this->assertFalse($event['isPublished']);
		$this->assertArrayHasKey('occurredAt', $event);
	}//end testAgendaPublished()

	/**
	 * A revised publication says so; a body given as a list takes its first id, a missing one is left out.
	 *
	 * @return void
	 */
	public function testRevisedAgendaPublished(): void {
		$this->recorder->agendaPublished(meetingId: 'm-1', meeting: ['governanceBody' => ['body-2']], revised: true);
		$this->recorder->agendaPublished(meetingId: 'm-2', meeting: ['governanceBody' => ''], revised: true);

		$this->assertSame('Revised agenda published', $this->saved[0]['summary']);
		$this->assertSame('body-2', $this->saved[0]['governanceBody']);
		$this->assertSame('', $this->saved[0]['title']);
		$this->assertArrayNotHasKey('governanceBody', $this->saved[1]);
	}//end testRevisedAgendaPublished()

	/**
	 * An unknown source type records nothing.
	 *
	 * @return void
	 */
	public function testPublishedIgnoresUnknownSource(): void {
		$this->objects->expects(self::never())->method('saveObject');

		$this->recorder->published(sourceType: 'motion', sourceId: 'x', source: [], bodyId: 'b');

		$this->assertSame([], $this->saved);
	}//end testPublishedIgnoresUnknownSource()

	/**
	 * A published agenda is its own meeting.
	 *
	 * @return void
	 */
	public function testPublishedAgendaIsItsOwnMeeting(): void {
		$this->recorder->published(sourceType: 'agenda', sourceId: 'm-7', source: ['title' => 'Agenda', 'meeting' => 'other'], bodyId: null);

		$this->assertSame('m-7', $this->saved[0]['meeting']);
		$this->assertSame('meeting', $this->saved[0]['objectType']);
		$this->assertSame('Agenda published', $this->saved[0]['summary']);
		$this->assertTrue($this->saved[0]['isPublished']);
		$this->assertArrayNotHasKey('governanceBody', $this->saved[0]);
	}//end testPublishedAgendaIsItsOwnMeeting()

	/**
	 * Published minutes take the meeting from the source relation.
	 *
	 * @return void
	 */
	public function testPublishedMinutesTakeTheirMeeting(): void {
		$this->recorder->published(sourceType: 'minutes', sourceId: 'min-1', source: ['meeting' => ['id' => 'm-3']], bodyId: 'b');

		$this->assertSame('m-3', $this->saved[0]['meeting']);
		$this->assertSame('minutes', $this->saved[0]['objectType']);
		$this->assertSame('Minutes published', $this->saved[0]['summary']);
	}//end testPublishedMinutesTakeTheirMeeting()

	/**
	 * A paper whose meeting cannot be read records nothing and warns.
	 *
	 * @return void
	 */
	public function testPaperAddedWarnsWhenTheMeetingCannotBeRead(): void {
		$this->objects->method('find')->willThrowException(new \RuntimeException('db down'));
		$this->logger->expects(self::once())->method('warning')->with(
			'Decidiq: no publication event for a paper, its meeting could not be read',
			['objectId' => 'm-1', 'error' => 'db down']
		);

		$this->recorder->paperAdded(schema: 'meeting', objectId: 'm-1', fileName: 'a.pdf');

		$this->assertSame([], $this->saved);
	}//end testPaperAddedWarnsWhenTheMeetingCannotBeRead()

	/**
	 * A paper on a meeting that no longer exists records nothing.
	 *
	 * @return void
	 */
	public function testPaperAddedOnAMissingMeetingIsSilent(): void {
		$this->objects->expects(self::once())->method('find')->willReturn(null);

		$this->recorder->paperAdded(schema: 'meeting', objectId: 'm-gone', fileName: 'a.pdf');

		$this->assertSame([], $this->saved);
	}//end testPaperAddedOnAMissingMeetingIsSilent()

	/**
	 * A paper on an agenda item without a meeting reads no meeting and records nothing.
	 *
	 * @return void
	 */
	public function testPaperAddedOnAnItemWithoutMeeting(): void {
		$item = $this->createMock(ObjectEntity::class);
		$item->method('getObject')->willReturn(['meeting' => 42]);
		$this->objects->expects(self::once())->method('find')->willReturn($item);

		$this->recorder->paperAdded(schema: 'agenda-item', objectId: 'i-1', fileName: 'a.pdf');

		$this->assertSame([], $this->saved);
	}//end testPaperAddedOnAnItemWithoutMeeting()

	/**
	 * A failing write is logged, not thrown.
	 *
	 * @return void
	 */
	public function testFailingWriteIsLogged(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('saveObject')->willThrowException(new \RuntimeException('read-only'));
		$this->logger->expects(self::once())->method('warning')
			->with('Decidiq: publication event not recorded', ['kind' => 'decision', 'error' => 'read-only']);
		$recorder = new PublicationEventRecorder(objectService: $objects, logger: $this->logger);

		$recorder->published(sourceType: 'decision', sourceId: 'd-1', source: [], bodyId: 'b');
	}//end testFailingWriteIsLogged()

}//end class
