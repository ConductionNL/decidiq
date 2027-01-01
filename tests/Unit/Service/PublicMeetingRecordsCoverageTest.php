<?php

/**
 * Edge-case tests for PublicMeetingRecords.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Service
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

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\PublicMeetingRecords;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Payloads without an id or of another ORI type, and meetings without a date.
 */
#[CoversClass(\OCA\Decidiq\Service\PublicMeetingRecords::class)]
class PublicMeetingRecordsCoverageTest extends TestCase {

	/**
	 * A payload entity.
	 *
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return ObjectEntity
	 */
	private function payload(array $payload): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($payload);
		return $entity;
	}//end payload()

	/**
	 * Only payloads with an id and the asked ORI type are listed; an empty or unreadable date adds nothing.
	 *
	 * @return void
	 */
	public function testPayloadsWithoutIdOrOfAnotherTypeAreSkipped(): void {
		$past = '2020-01-01T10:00:00+00:00';
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn([
			$this->payload(['oriType' => 'Vergadering', 'title' => 'Zonder id', 'publicationDate' => $past]),
			$this->payload(['id' => '', 'oriType' => 'Vergadering', 'title' => 'Leeg id', 'publicationDate' => $past]),
			$this->payload(['id' => 'b-1', 'oriType' => 'Besluit', 'title' => 'Ander type', 'publicationDate' => $past]),
			$this->payload(['id' => 'v-1', 'oriType' => 'Vergadering', 'title' => 'Raad', 'meetingDate' => 'z-no-date', 'publicationDate' => $past]),
			$this->payload(['@self' => ['id' => 'v-2'], 'oriType' => 'Vergadering', 'title' => 'Commissie', 'meetingDate' => '', 'publicationDate' => $past]),
		]);
		$l10n = $this->createMock(IL10N::class);
		$l10n->expects(self::never())->method('l');
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n);

		$records = new PublicMeetingRecords(objectService: $objects, l10nFactory: $factory);

		self::assertSame(
			[
				['id' => 'v-1', 'title' => 'Raad', 'subtitle' => ''],
				['id' => 'v-2', 'title' => 'Commissie', 'subtitle' => ''],
			],
			$records->meetings()
		);
	}//end testPayloadsWithoutIdOrOfAnotherTypeAreSkipped()

	/**
	 * A payload that is not yet published, already withdrawn, or has no publication date is not listed.
	 *
	 * @return void
	 */
	public function testPayloadsOutsideTheirPublicationWindowAreSkipped(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn([
			$this->payload(['id' => 'f-1', 'oriType' => 'Vergadering', 'title' => 'Toekomst', 'publicationDate' => '2999-01-01T10:00:00+00:00']),
			$this->payload(['id' => 'w-1', 'oriType' => 'Vergadering', 'title' => 'Ingetrokken', 'publicationDate' => '2020-01-01T10:00:00+00:00', 'depublicationDate' => '2020-06-01T10:00:00+00:00']),
			$this->payload(['id' => 'n-1', 'oriType' => 'Vergadering', 'title' => 'Zonder datum']),
			$this->payload(['id' => 'ok-1', 'oriType' => 'Vergadering', 'title' => 'Live', 'publicationDate' => '2020-01-01T10:00:00+00:00', 'depublicationDate' => '2999-01-01T10:00:00+00:00']),
		]);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($this->createMock(IL10N::class));

		$records = new PublicMeetingRecords(objectService: $objects, l10nFactory: $factory);

		self::assertSame([['id' => 'ok-1', 'title' => 'Live', 'subtitle' => '']], $records->meetings());
	}//end testPayloadsOutsideTheirPublicationWindowAreSkipped()

	/**
	 * The portal record of a meeting lists each item by order and title only, so an item's links never reach a visitor.
	 *
	 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-006-links-never-reach-the-public
	 *
	 * @return void
	 */
	public function testThePortalRecordOfAMeetingLeavesTheLinksOfItsItemsOut(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn([
			$this->payload([
				'id'              => 'v-1',
				'oriType'         => 'Vergadering',
				'title'           => 'Raad',
				'publicationDate' => '2020-01-01T10:00:00+00:00',
				'agendaItems'     => [
					['order' => 1, 'title' => 'Budget follow-up', 'links' => [['label' => 'Finance dashboard', 'path' => '/apps/dashboard/']]],
				],
			]),
		]);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n);

		$record = (new PublicMeetingRecords(objectService: $objects, l10nFactory: $factory))->meeting(id: 'v-1');

		self::assertSame(expected: [['order' => '1', 'item' => 'Budget follow-up']], actual: $record['rows']);
		self::assertStringNotContainsString(needle: 'Finance dashboard', haystack: (string)json_encode($record));
		self::assertStringNotContainsString(needle: '/apps/dashboard/', haystack: (string)json_encode($record));
	}//end testThePortalRecordOfAMeetingLeavesTheLinksOfItsItemsOut()
}//end class
