<?php

/**
 * Unit tests for OriSerializer: a payload without its own type takes the
 * collection's, and a commitment publishes only date and note per progress entry.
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
 * @spec openspec/specs/ori-api/spec.md#requirement-req-fpp-001-the-public-sees-commitment-and-motion-progress
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\OriSerializer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Only allow-listed fields reach the public.
 */
#[CoversClass(\OCA\Decidiq\Service\OriSerializer::class)]
class OriSerializerCoverageTest extends TestCase {

	/**
	 * A payload without an oriType is typed by the collection.
	 *
	 * @return void
	 */
	public function testAPayloadWithoutItsOwnTypeTakesTheFallback(): void {
		$serializer = new OriSerializer();

		self::assertSame(expected: 'Besluit', actual: $serializer->serializePayload(object: ['uuid' => 'p-1', 'oriType' => ''], fallbackType: 'Besluit')['@type']);
		self::assertSame(expected: 'Verslag', actual: $serializer->serializePayload(object: ['uuid' => 'p-1', 'oriType' => 'Verslag'], fallbackType: 'Besluit')['@type']);
	}//end testAPayloadWithoutItsOwnTypeTakesTheFallback()

	/**
	 * A commitment's progress keeps only each entry's date and note, and drops non-entries.
	 *
	 * @return void
	 */
	public function testCommitmentProgressIsNarrowedToDateAndNote(): void {
		$serialized = (new OriSerializer())->serialize(
			type: 'Commitment',
			object: [
				'uuid'     => 'c-1',
				'deadline' => '2027-01-01',
				'progress' => [
					['date' => '2026-11-01', 'note' => 'Started', 'author' => 'internal-uid'],
					'stray text',
				],
			]
		);

		self::assertSame(expected: [['date' => '2026-11-01', 'note' => 'Started']], actual: $serialized['progress']);
		self::assertSame(expected: '2027-01-01', actual: $serialized['deadline']);
	}//end testCommitmentProgressIsNarrowedToDateAndNote()

	/**
	 * A commitment without progress publishes no progress key.
	 *
	 * @return void
	 */
	public function testACommitmentWithoutProgressHasNoProgressKey(): void {
		$serialized = (new OriSerializer())->serialize(type: 'Commitment', object: ['uuid' => 'c-2', 'deadline' => '2027-01-01']);

		self::assertArrayNotHasKey(key: 'progress', array: $serialized);
		self::assertSame(expected: '2027-01-01', actual: $serialized['deadline']);
	}//end testACommitmentWithoutProgressHasNoProgressKey()

	/**
	 * The open data feed never carries an agenda item's links, label or address.
	 *
	 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-006-links-never-reach-the-public
	 *
	 * @return void
	 */
	public function testAPublishedMeetingLeavesTheLinksOfItsAgendaItemsOut(): void {
		$serialized = (new OriSerializer())->serializePayload(
			object: [
				'uuid'      => 'p-1',
				'oriType'   => 'Vergadering',
				'agendaItems' => [
					['title' => 'Budget follow-up', 'links' => [['label' => 'Finance dashboard', 'path' => '/apps/dashboard/', 'newTab' => false]]],
					'stray text',
				],
			],
			fallbackType: 'Vergadering'
		);

		self::assertSame(expected: [['title' => 'Budget follow-up'], 'stray text'], actual: $serialized['agenda_items']);
		self::assertStringNotContainsString(needle: 'Finance dashboard', haystack: (string)json_encode($serialized));
		self::assertStringNotContainsString(needle: '/apps/dashboard/', haystack: (string)json_encode($serialized));
	}//end testAPublishedMeetingLeavesTheLinksOfItsAgendaItemsOut()
}//end class
