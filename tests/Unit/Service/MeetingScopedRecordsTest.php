<?php

/**
 * Unit tests for MeetingScopedRecords.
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
 * @spec openspec/specs/meeting-attendees/spec.md#requirement-req-mapm-001-attendance-is-recorded-per-meeting
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use JsonSerializable;
use OCA\Decidiq\Service\MeetingScopedRecords;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\TestCase;

final class MeetingScopedRecordsTest extends TestCase {

	private function records(?ObjectServiceInterface $service = null): MeetingScopedRecords {
		return new MeetingScopedRecords(($service ?? $this->createStub(ObjectServiceInterface::class)), 'attendance');

	}//end records()

	public function testRowsForAsksTheRegisterForThatSchemaAndMeeting(): void {
		$service = $this->createMock(ObjectServiceInterface::class);
		$service->expects($this->once())
			->method('findAll')
			->with(['filters' => ['register' => 'decidiq', 'schema' => 'attendance', 'meeting' => 'm-1'], 'limit' => 1000])
			->willReturn([['id' => 'a-1']]);

		$this->assertSame([['id' => 'a-1']], $this->records($service)->rowsFor(meetingId: 'm-1'));

	}//end testRowsForAsksTheRegisterForThatSchemaAndMeeting()

	public function testOfMeetingRechecksTheMeetingReferenceAndKeepsReadOrder(): void {
		$entity = new class() implements JsonSerializable {

			public function jsonSerialize(): array {
				return ['id' => 'a-3', 'meeting' => ['id' => 'm-1']];
			}
		};
		$rows   = [
			['id' => 'a-1', 'meeting' => 'm-1'],
			['id' => 'a-2', 'meeting' => 'm-2'],
			$entity,
			['id' => 'a-4', 'meeting' => ['uuid' => 'm-1']],
			['id' => 'a-5'],
			'not a row',
		];

		$records = $this->records()->ofMeeting(rows: $rows, meetingId: 'm-1');

		$this->assertSame(['a-1', 'a-3', 'a-4'], array_column($records, 'id'));

	}//end testOfMeetingRechecksTheMeetingReferenceAndKeepsReadOrder()

	public function testIdOfReadsIdThenUuidThenTheSelfBlock(): void {
		$records = $this->records();

		$this->assertSame('a', $records->idOf(row: ['id' => 'a', 'uuid' => 'b']));
		$this->assertSame('b', $records->idOf(row: ['uuid' => 'b']));
		$this->assertSame('c', $records->idOf(row: ['@self' => ['id' => 'c']]));
		$this->assertSame('', $records->idOf(row: ['@self' => 'broken']));
		$this->assertSame('', $records->idOf(row: []));

	}//end testIdOfReadsIdThenUuidThenTheSelfBlock()

	public function testRefIdReadsABareUuidOrAnExpandedObject(): void {
		$records = $this->records();

		$this->assertSame('m-1', $records->refId(ref: 'm-1'));
		$this->assertSame('m-2', $records->refId(ref: ['id' => 'm-2']));
		$this->assertSame('', $records->refId(ref: null));

	}//end testRefIdReadsABareUuidOrAnExpandedObject()
}//end class
