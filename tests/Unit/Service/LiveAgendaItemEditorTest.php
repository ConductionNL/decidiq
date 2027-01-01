<?php

/**
 * Unit tests for LiveAgendaItemEditor: the chair edits and removes items other people created.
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
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Decidiq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Decidiq\Kernel\Contracts\AgendaServiceInterface;
use OCA\Decidiq\Listener\EntityPayloadReader;
use OCA\Decidiq\Service\LiveAgendaItemEditor;
use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(LiveAgendaItemEditor::class)]
#[UsesClass(RegisterOptions::class)]
#[UsesClass(EntityPayloadReader::class)]
class LiveAgendaItemEditorTest extends TestCase {

	/**
	 * The object service double.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The agenda service double.
	 *
	 * @var AgendaServiceInterface&MockObject
	 */
	private AgendaServiceInterface&MockObject $agenda;

	/**
	 * The editor under test.
	 *
	 * @var LiveAgendaItemEditor
	 */
	private LiveAgendaItemEditor $editor;

	/**
	 * Build the editor over doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->agenda  = $this->createMock(AgendaServiceInterface::class);
		$this->editor  = new LiveAgendaItemEditor(objectService: $this->objects, agenda: $this->agenda);
	}//end setUp()

	/**
	 * The item the object service finds, on the given meeting.
	 *
	 * @param string $meetingId The meeting the item is on
	 * @param string $lifecycle The meeting's lifecycle
	 *
	 * @return void
	 */
	private function itemOn(string $meetingId, string $lifecycle='opened'): void {
		$item = $this->createMock(ObjectEntity::class);
		$item->method('getObject')->willReturn(['id' => 'ai-2', 'meeting' => $meetingId, 'title' => 'Old']);
		$meeting = $this->createMock(ObjectEntity::class);
		$meeting->method('getObject')->willReturn(['id' => $meetingId, 'lifecycle' => $lifecycle]);
		$this->objects->method('find')->willReturnCallback(
			static function (string $id) use ($item, $meeting): ObjectEntity {
				if ($id === 'ai-2') {
					return $item;
				}

				return $meeting;
			}
		);
	}//end itemOn()

	/**
	 * An edit writes only the editable properties, with the app's authority.
	 *
	 * @return void
	 */
	public function testAnEditWritesTheEditablePropertiesPastTheSchemaRights(): void {
		$this->itemOn(meetingId: 'm-1');
		$writes = [];
		$this->objects->method('patchObject')->willReturnCallback(
			function (object $patch, bool $_rbac=true, bool $_multitenancy=true) use (&$writes): ObjectEntity {
				$writes[] = [$patch->objectId, $patch->data, $_rbac, $_multitenancy];
				return $this->createMock(ObjectEntity::class);
			}
		);

		$stored = $this->editor->update('m-1', 'ai-2', ['title' => 'New', 'meeting' => 'm-9', 'orderNumber' => 1]);

		self::assertSame(['title' => 'New'], $stored);
		self::assertSame([['ai-2', ['title' => 'New'], false, false]], $writes);
	}//end testAnEditWritesTheEditablePropertiesPastTheSchemaRights()

	/**
	 * An edit with nothing editable is refused and writes nothing.
	 *
	 * @return void
	 */
	public function testAnEditWithNothingEditableIsRefused(): void {
		$this->itemOn(meetingId: 'm-1');
		$this->objects->expects($this->never())->method('patchObject');

		$this->expectException(InvalidArgumentException::class);
		$this->editor->update('m-1', 'ai-2', ['orderNumber' => 1]);
	}//end testAnEditWithNothingEditableIsRefused()

	/**
	 * An item on another meeting is neither edited nor removed.
	 *
	 * @return void
	 */
	public function testAnItemOfAnotherMeetingIsRefused(): void {
		$this->itemOn(meetingId: 'm-other');
		$this->objects->expects($this->never())->method('deleteObject');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('This agenda item is not on this meeting.');
		$this->editor->remove('m-1', 'ai-2');
	}//end testAnItemOfAnotherMeetingIsRefused()

	/**
	 * A removal while the meeting is not in session is refused and deletes nothing.
	 *
	 * @return void
	 */
	public function testARemovalOutsideTheMeetingIsRefused(): void {
		$this->itemOn(meetingId: 'm-1', lifecycle: 'scheduled');
		$this->objects->expects($this->never())->method('deleteObject');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Agenda items can only be removed while the meeting is in session.');
		$this->editor->remove('m-1', 'ai-2');
	}//end testARemovalOutsideTheMeetingIsRefused()

	/**
	 * A chair's new item is stored after the last one, past the schema rights.
	 *
	 * @return void
	 */
	public function testAnAddedItemGoesAfterTheLastOne(): void {
		$this->itemOn(meetingId: 'm-1');
		$this->objects->method('findAll')->willReturn([['id' => 'ai-1', 'orderNumber' => 1], ['id' => 'ai-2', 'orderNumber' => 2]]);
		$saved = $this->createMock(ObjectEntity::class);
		$saved->method('getObject')->willReturn(['id' => 'ai-3', 'title' => 'Urgent', 'meeting' => 'm-1', 'orderNumber' => 3]);
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, object $options, bool $_rbac=true, bool $_multitenancy=true) use ($saved): ObjectEntity {
				self::assertSame(['title' => 'Urgent', 'itemType' => 'discussion', 'meeting' => 'm-1', 'orderNumber' => 3], $object);
				self::assertFalse($_rbac);
				self::assertFalse($_multitenancy);
				return $saved;
			}
		);

		$stored = $this->editor->add('m-1', ['title' => 'Urgent', 'orderNumber' => 1, 'lifecycle' => 'x']);

		self::assertSame('ai-3', $stored['id']);
	}//end testAnAddedItemGoesAfterTheLastOne()

	/**
	 * An item type the chair picks is kept; only a missing one becomes a discussion item.
	 *
	 * @return void
	 */
	public function testAnAddedItemKeepsTheChosenItemType(): void {
		$this->itemOn(meetingId: 'm-1');
		$this->objects->method('findAll')->willReturn([]);
		$saved = $this->createMock(ObjectEntity::class);
		$saved->method('getObject')->willReturn(['id' => 'ai-1']);
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object) use ($saved): ObjectEntity {
				self::assertSame('informational', $object['itemType']);
				self::assertSame(1, $object['orderNumber']);
				return $saved;
			}
		);

		$this->editor->add('m-1', ['title' => 'Notice', 'itemType' => 'informational']);
	}//end testAnAddedItemKeepsTheChosenItemType()

	/**
	 * An item is not added while the meeting is not in session.
	 *
	 * @return void
	 */
	public function testAnItemIsNotAddedOutsideTheMeeting(): void {
		$this->itemOn(meetingId: 'm-1', lifecycle: 'closed');
		$this->objects->expects($this->never())->method('saveObject');

		try {
			$this->editor->add('m-1', ['title' => 'Late']);
			self::fail('A closed meeting must refuse the item');
		} catch (InvalidArgumentException $refusal) {
			self::assertSame('Agenda items can only be added while the meeting is in session.', $refusal->getMessage());
		}
	}//end testAnItemIsNotAddedOutsideTheMeeting()

	/**
	 * An item without a title is refused in an open meeting.
	 *
	 * @return void
	 */
	public function testAnItemWithoutATitleIsRefused(): void {
		$this->itemOn(meetingId: 'm-1');
		$this->objects->expects($this->never())->method('saveObject');

		$this->expectExceptionMessage('An agenda item needs a title.');
		$this->editor->add('m-1', ['title' => '  ']);
	}//end testAnItemWithoutATitleIsRefused()

	/**
	 * A removal deletes past the schema rights and numbers the rest in their order.
	 *
	 * @return void
	 */
	public function testARemovalDeletesAndRenumbersTheRest(): void {
		$this->itemOn(meetingId: 'm-1');
		$deleted = [];
		$this->objects->method('deleteObject')->willReturnCallback(
			function (object $deletion, bool $_rbac=true, bool $_multitenancy=true) use (&$deleted): bool {
				$deleted[] = [$deletion->uuid, $_rbac, $_multitenancy];
				return true;
			}
		);
		$this->objects->method('findAll')->willReturn(
			[
				['id' => 'ai-3', 'orderNumber' => 3],
				['id' => 'ai-1', 'orderNumber' => 1],
				['id' => 'ai-2', 'orderNumber' => 2],
			]
		);
		$this->agenda->expects($this->once())->method('reorderItems')->with('m-1', ['ai-1', 'ai-3']);

		$this->editor->remove('m-1', 'ai-2');

		self::assertSame([['ai-2', false, false]], $deleted);
	}//end testARemovalDeletesAndRenumbersTheRest()
}//end class
