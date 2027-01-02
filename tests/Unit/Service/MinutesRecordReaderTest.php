<?php

/**
 * Unit tests for MinutesRecordReader: reading minutes and the meeting they belong to.
 *
 * @spec openspec/specs/resolution-minutes/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\MissingObjectException;
use OCA\Decidiq\Service\MinutesRecordReader;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Decidiq\Service\MinutesRecordReader::class)]
#[UsesClass(\OCA\Decidiq\Support\RegisterOptions::class)]
class MinutesRecordReaderTest extends TestCase {

	/**
	 * An entity whose object is $data.
	 *
	 * @param string               $uuid The uuid.
	 * @param array<string, mixed> $data The object.
	 *
	 * @return ObjectEntity The entity.
	 */
	private static function entity(string $uuid, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	public function testMinutesAreReadFromTheDecidiqRegister(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('setRegister')->with('decidiq');
		$objects->expects($this->once())->method('setSchema')->with('minutes');
		$objects->method('find')->with('min-1')->willReturn(self::entity('min-1', ['title' => 'Notulen']));

		$this->assertSame(['id' => 'min-1', 'title' => 'Notulen'], (new MinutesRecordReader($objects, $this->createMock(LoggerInterface::class)))->require('min-1'));
	}//end testMinutesAreReadFromTheDecidiqRegister()

	public function testMissingMinutesAreRequiredInVain(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn(null);

		$this->expectException(MissingObjectException::class);
		$this->expectExceptionMessage('Minutes not found.');
		(new MinutesRecordReader($objects, $this->createMock(LoggerInterface::class)))->require('min-9');
	}//end testMissingMinutesAreRequiredInVain()

	public function testAnEmbeddedMeetingIsReturnedAsIsAndOneWithoutIdIsNone(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('find');
		$reader = new MinutesRecordReader($objects, $this->createMock(LoggerInterface::class));

		$this->assertSame(['id' => 'm-1', 'title' => 'Raad'], $reader->linkedMeeting(['relations' => ['meeting' => ['id' => 'm-1', 'title' => 'Raad']]], 'log'));
		$this->assertNull($reader->linkedMeeting(['meeting' => ['id' => '']], 'log'));
		$this->assertNull($reader->linkedMeeting(['meeting' => ['title' => 'no id']], 'log'));
		$this->assertNull($reader->linkedMeeting([], 'log'));
	}//end testAnEmbeddedMeetingIsReturnedAsIsAndOneWithoutIdIsNone()

	public function testAMeetingReferenceIsReadAndAMissingOneIsNone(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(static function (string $id, ?ObjectFindOptions $options = null): ?ObjectEntity {
			TestCase::assertSame('decidiq', $options?->register);
			TestCase::assertSame('meeting', $options?->schema);
			return ($id === 'm-1') ? self::entity('m-1', ['title' => 'Raad']) : null;
		});
		$reader = new MinutesRecordReader($objects, $this->createMock(LoggerInterface::class));

		$this->assertSame(['id' => 'm-1', 'title' => 'Raad'], $reader->linkedMeeting(['meeting' => 'm-1'], 'log'));
		$this->assertNull($reader->linkedMeeting(['meeting' => 'm-9'], 'log'));
	}//end testAMeetingReferenceIsReadAndAMissingOneIsNone()

	public function testAnUnreachableOpenRegisterIsA503AndLogged(): void {
		$cause   = new RuntimeException('connection refused');
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willThrowException($cause);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('meeting read failed', ['exception' => 'connection refused', 'meetingId' => 'm-1']);

		try {
			(new MinutesRecordReader($objects, $logger))->linkedMeeting(['meeting' => 'm-1'], 'meeting read failed');
			$this->fail('Expected a 503.');
		} catch (RuntimeException $e) {
			$this->assertSame(503, $e->getCode());
			$this->assertSame('OpenRegister service is temporarily unavailable. Please try again later.', $e->getMessage());
			$this->assertSame($cause, $e->getPrevious());
		}
	}//end testAnUnreachableOpenRegisterIsA503AndLogged()
	/**
	 * An agenda item gives its title and payload; an empty id, a missing item or a failing read give a fallback title.
	 *
	 * @return void
	 */
	public function testAnAgendaItemGivesItsTitleAndPayload(): void {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn(['name' => 'Financien', 'links' => [['path' => '/apps/deck/']]]);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			static function (string $id) use ($entity): ?ObjectEntity {
				if ($id === 'broken') {
					throw new RuntimeException('down');
				}

				return $id === 'ai-1' ? $entity : null;
			}
		);
		$reader = new MinutesRecordReader($objects, $this->createMock(LoggerInterface::class));

		$this->assertSame(['title' => 'Financien', 'item' => ['name' => 'Financien', 'links' => [['path' => '/apps/deck/']]]], $reader->agendaItem(agendaItemId: 'ai-1'));
		$this->assertSame(['title' => 'Agendapunt', 'item' => []], $reader->agendaItem(agendaItemId: ''));
		$this->assertSame(['title' => 'ai-9', 'item' => []], $reader->agendaItem(agendaItemId: 'ai-9'));
		$this->assertSame(['title' => 'broken', 'item' => []], $reader->agendaItem(agendaItemId: 'broken'));
	}//end testAnAgendaItemGivesItsTitleAndPayload()

	/**
	 * Saving the minutes with their document record writes them; a failed write is logged, not thrown.
	 *
	 * @return void
	 */
	public function testSavingTheDocumentRecordIsFailSoft(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->exactly(2))->method('saveObject')->willReturnOnConsecutiveCalls(
			$this->createMock(ObjectEntity::class),
			$this->throwException(new RuntimeException('down'))
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$reader = new MinutesRecordReader($objects, $logger);

		$reader->saveWithDocument(minutesId: 'min-1', minutes: ['id' => 'min-1']);
		$reader->saveWithDocument(minutesId: 'min-1', minutes: ['id' => 'min-1']);
	}//end testSavingTheDocumentRecordIsFailSoft()
}//end class
