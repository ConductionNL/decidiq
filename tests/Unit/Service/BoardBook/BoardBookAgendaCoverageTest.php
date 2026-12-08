<?php

/**
 * Tests for BoardBookAgenda: lookups that fail or find nothing, and attachment
 * nodes that lack or break their getters.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service\BoardBook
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

namespace OCA\Decidiq\Tests\Unit\Service\BoardBook;

use OCA\Decidiq\Service\BoardBook\BoardBookAgenda;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Failure and fallback paths of the board book reads.
 */
#[CoversClass(BoardBookAgenda::class)]
class BoardBookAgendaCoverageTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The container.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The agenda.
	 *
	 * @var BoardBookAgenda
	 */
	private BoardBookAgenda $agenda;

	/**
	 * Build the agenda.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects   = $this->createMock(ObjectServiceInterface::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->agenda    = new BoardBookAgenda(objectService: $this->objects, container: $this->container, logger: $this->logger);
	}//end setUp()

	/**
	 * A failing meeting lookup is logged and reads as no meeting.
	 *
	 * @return void
	 */
	public function testAFailingLookupIsNoMeeting(): void {
		$this->objects->method('find')->willThrowException(new \RuntimeException('down'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: board book lookup failed',
			['schema' => 'meeting', 'id' => 'm1', 'exception' => 'down']
		);

		$this->assertNull($this->agenda->meeting(meetingId: 'm1'));
	}//end testAFailingLookupIsNoMeeting()

	/**
	 * A lookup that finds nothing is no meeting.
	 *
	 * @return void
	 */
	public function testNothingFoundIsNoMeeting(): void {
		$this->objects->expects($this->once())->method('find')->willReturn(null);
		$this->logger->expects($this->never())->method('warning');

		$this->assertNull($this->agenda->meeting(meetingId: 'm2'));
	}//end testNothingFoundIsNoMeeting()

	/**
	 * A meeting without a governance body has no body name and reads nothing.
	 *
	 * @return void
	 */
	public function testNoBodyNameWithoutABody(): void {
		$this->objects->expects($this->never())->method('find');

		$this->assertSame('', $this->agenda->bodyName(meeting: []));
		$this->assertSame('', $this->agenda->bodyName(meeting: ['governanceBody' => ['name' => 'no id']]));
		$this->assertSame('', $this->agenda->bodyId(meeting: ['governanceBody' => ['id' => ['nested']]]));
	}//end testNoBodyNameWithoutABody()

	/**
	 * A failing list read is logged and reads as no items.
	 *
	 * @return void
	 */
	public function testAFailingListReadIsEmpty(): void {
		$this->objects->method('findAll')->willThrowException(new \RuntimeException('down'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Decidiq: board book lookup failed',
			['schema' => 'agenda-item', 'meetingId' => 'm1', 'exception' => 'down']
		);

		$this->assertSame([], $this->agenda->items(meetingId: 'm1'));
	}//end testAFailingListReadIsEmpty()

	/**
	 * Rows that are not arrays are skipped.
	 *
	 * @return void
	 */
	public function testNonRowsAreSkipped(): void {
		$this->objects->method('findAll')->willReturn(['scalar', 12, ['id' => 'a', 'meeting' => 'm1']]);

		$this->assertSame(['a'], array_column($this->agenda->items(meetingId: 'm1'), 'id'));
	}//end testNonRowsAreSkipped()

	/**
	 * An item without an id has no attachments; unreadable attachments are logged at debug.
	 *
	 * @return void
	 */
	public function testUnreadableAttachments(): void {
		$this->container->expects($this->once())->method('get')->with('OCA\OpenRegister\Service\FileService')
			->willThrowException(new \RuntimeException('no files app'));
		$this->logger->expects($this->once())->method('debug')->with(
			'Decidiq: board book attachments unreadable',
			['itemId' => 'a', 'error' => 'no files app']
		);

		$result = $this->agenda->attachments(items: [['title' => 'no id'], ['id' => 'a']]);
		$this->assertSame(['' => [], 'a' => []], $result['rows']);
	}//end testUnreadableAttachments()

	/**
	 * A node lacking getters, or whose getter throws, yields empty values.
	 *
	 * @return void
	 */
	public function testNodesWithMissingOrBrokenGetters(): void {
		$node  = new class {
			/** @return string */
			public function getName(): string {
				return 'bijlage.pdf';
			}
			/** @return string */
			public function getEtag(): string {
				throw new \RuntimeException('gone');
			}
			/** @return null */
			public function getMimetype(): ?string {
				return null;
			}
		};
		$files = new class($node) {
			/** @param object $node The node. */
			public function __construct(private object $node) {
			}
			/**
			 * @param string $id The object id.
			 * @return array<int, object>
			 */
			public function getFiles(string $id): array {
				return [$this->node];
			}
		};
		$this->container->method('get')->willReturn($files);

		$result = $this->agenda->attachments(items: [['id' => 'a']]);
		$this->assertSame(['a' => [['id' => '', 'name' => 'bijlage.pdf', 'etag' => '', 'mime' => '', 'size' => 0]]], $result['rows']);
	}//end testNodesWithMissingOrBrokenGetters()
}//end class
