<?php

/**
 * Unit tests for OriMeetingVisibility.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\OriMeetingVisibility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What an anonymous ORI caller sees of meetings and agenda items (REQ-ORI-008).
 *
 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
 */
class OriMeetingVisibilityTest extends TestCase {

	/**
	 * Every lifecycle state with whether a public meeting in it is shown.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function lifecycleProvider(): array {
		return [
			'draft'     => ['draft', false],
			'scheduled' => ['scheduled', true],
			'opened'    => ['opened', true],
			'paused'    => ['paused', true],
			'adjourned' => ['adjourned', true],
			'closed'    => ['closed', true],
			'cancelled' => ['cancelled', false],
			'unknown'   => ['published', false],
		];
	}//end lifecycleProvider()

	/**
	 * A public meeting is shown only once it has left draft and was not cancelled.
	 *
	 * @param string $lifecycle The meeting lifecycle
	 * @param bool   $expected  Whether it is public
	 *
	 * @return void
	 */
	#[DataProvider('lifecycleProvider')]
	public function testAPublicMeetingIsShownByItsLifecycle(string $lifecycle, bool $expected): void {
		self::assertSame(expected: $expected, actual: OriMeetingVisibility::isPublicMeeting(meeting: ['isPublic' => true, 'lifecycle' => $lifecycle]));
	}//end testAPublicMeetingIsShownByItsLifecycle()

	/**
	 * A meeting not marked public, or with no flag at all, is withheld in any state.
	 *
	 * @return void
	 */
	public function testAMeetingNotMarkedPublicIsWithheld(): void {
		self::assertFalse(condition: OriMeetingVisibility::isPublicMeeting(meeting: ['isPublic' => false, 'lifecycle' => 'closed']));
		self::assertFalse(condition: OriMeetingVisibility::isPublicMeeting(meeting: ['lifecycle' => 'scheduled']));
		self::assertFalse(condition: OriMeetingVisibility::isPublicMeeting(meeting: ['isPublic' => 'true', 'lifecycle' => 'scheduled']));
		self::assertFalse(condition: OriMeetingVisibility::isPublicMeeting(meeting: ['isPublic' => true]));
		self::assertFalse(condition: OriMeetingVisibility::isPublicMeeting(meeting: null));
	}//end testAMeetingNotMarkedPublicIsWithheld()

	/**
	 * An agenda item is public on its own unless marked non-public, internal or confidential.
	 *
	 * @return void
	 */
	public function testAnAgendaItemOnItsOwn(): void {
		self::assertTrue(condition: OriMeetingVisibility::isPublicItemOnItsOwn(item: []));
		self::assertTrue(condition: OriMeetingVisibility::isPublicItemOnItsOwn(item: ['public' => true, 'confidentiality' => 'public']));
		self::assertTrue(condition: OriMeetingVisibility::isPublicItemOnItsOwn(item: ['confidentiality' => '']));
		self::assertFalse(condition: OriMeetingVisibility::isPublicItemOnItsOwn(item: ['public' => false]));
		self::assertFalse(condition: OriMeetingVisibility::isPublicItemOnItsOwn(item: ['confidentiality' => 'internal']));
		self::assertFalse(condition: OriMeetingVisibility::isPublicItemOnItsOwn(item: ['confidentiality' => 'confidential']));
	}//end testAnAgendaItemOnItsOwn()

	/**
	 * A public agenda item is shown only with a public meeting.
	 *
	 * @return void
	 */
	public function testAnAgendaItemNeedsAPublicMeeting(): void {
		$meeting = ['isPublic' => true, 'lifecycle' => 'opened'];
		self::assertTrue(condition: OriMeetingVisibility::isPublicAgendaItem(item: [], meeting: $meeting));
		self::assertFalse(condition: OriMeetingVisibility::isPublicAgendaItem(item: [], meeting: ['isPublic' => true, 'lifecycle' => 'draft']));
		self::assertFalse(condition: OriMeetingVisibility::isPublicAgendaItem(item: [], meeting: null));
		self::assertFalse(condition: OriMeetingVisibility::isPublicAgendaItem(item: ['confidentiality' => 'confidential'], meeting: $meeting));
	}//end testAnAgendaItemNeedsAPublicMeeting()

	/**
	 * The meeting id is read from a plain id or a relation object.
	 *
	 * @return void
	 */
	public function testMeetingIdOf(): void {
		self::assertSame(expected: 'm-1', actual: OriMeetingVisibility::meetingIdOf(item: ['meeting' => 'm-1']));
		self::assertSame(expected: 'm-2', actual: OriMeetingVisibility::meetingIdOf(item: ['meeting' => ['id' => 'm-2']]));
		self::assertSame(expected: 'm-3', actual: OriMeetingVisibility::meetingIdOf(item: ['meeting' => ['uuid' => 'm-3']]));
		self::assertNull(actual: OriMeetingVisibility::meetingIdOf(item: ['meeting' => '']));
		self::assertNull(actual: OriMeetingVisibility::meetingIdOf(item: []));
	}//end testMeetingIdOf()

	/**
	 * A meeting is read once however many of its agenda items are judged.
	 *
	 * @return void
	 */
	public function testAMeetingIsReadOncePerVisibility(): void {
		$store = new class {
			/** @var list<string> */
			public array $reads = [];

			public function find(string $id, mixed $options=null): object {
				$this->reads[] = $id;
				return new class {
					public function jsonSerialize(): array {
						return ['isPublic' => true, 'lifecycle' => 'opened'];
					}
				};
			}
		};
		$items = [['id' => 'a1', 'meeting' => 'm-1'], ['id' => 'a2', 'meeting' => ['id' => 'm-1']]];

		$visible = (new OriMeetingVisibility(objectService: $store))->visibleObjects(resource: 'agendaitems', objects: $items);

		self::assertSame(expected: $items, actual: $visible);
		self::assertSame(expected: ['m-1'], actual: $store->reads);
	}//end testAMeetingIsReadOncePerVisibility()

	/**
	 * An object that serialises itself is judged, and returned, as its data.
	 *
	 * @return void
	 */
	public function testASerialisableObjectIsJudgedAsItsData(): void {
		$store = new class {
			public function find(string $id, mixed $options=null): object {
				return new class {
					public function jsonSerialize(): array {
						return ['isPublic' => true, 'lifecycle' => 'opened'];
					}
				};
			}
		};
		$item = new class {
			public function jsonSerialize(): array {
				return ['id' => 'a1', 'meeting' => 'm-1'];
			}
		};

		$visible = (new OriMeetingVisibility(objectService: $store))->visibleObjects(resource: 'agendaitems', objects: [$item]);

		self::assertSame(expected: [['id' => 'a1', 'meeting' => 'm-1']], actual: $visible);
	}//end testASerialisableObjectIsJudgedAsItsData()
}//end class
