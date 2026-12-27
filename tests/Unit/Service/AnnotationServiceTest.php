<?php

/**
 * Unit tests for AnnotationService: listing behind the visibility filter,
 * creation bound to the file's current version, author-only changes, counts
 * and the author's own export and removal.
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
 * @spec openspec/changes/archive/2026-11-29-document-annotations/specs/document-annotations/spec.md#requirement-req-ann-002-visibility-is-private-by-default-and-enforced-server-side
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Exception\MissingObjectException;
use OCA\Decidiq\Service\AnnotationInput;
use OCA\Decidiq\Service\AnnotationService;
use OCA\Decidiq\Service\AnnotationStore;
use OCA\Decidiq\Service\AnnotationVisibilityService;
use OCA\Decidiq\Service\CsvCell;
use OCA\Decidiq\Service\DocumentVersionReader;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The service decides who sees and changes what; the store only persists.
 */
#[CoversClass(\OCA\Decidiq\Service\AnnotationService::class)]
#[UsesClass(\OCA\Decidiq\Service\CsvCell::class)]
#[UsesClass(\OCA\Decidiq\Exception\MissingObjectException::class)]
#[UsesClass(\OCA\Decidiq\Exception\AccessDeniedException::class)]
class AnnotationServiceTest extends TestCase {

	private AnnotationStore&MockObject $store;

	private AnnotationVisibilityService&MockObject $visibility;

	private DocumentVersionReader&MockObject $versions;

	private AnnotationInput&MockObject $input;

	private AnnotationService $service;

	/**
	 * The current version every read answers.
	 */
	private const CURRENT = [
		'fileVersion'  => '200',
		'versionLabel' => 'v2',
		'name'         => 'Raadsvoorstel.pdf',
		'path'         => '/Raad/Raadsvoorstel.pdf',
		'paper'        => ['schema' => 'agenda-item', 'objectId' => 'item-1'],
	];

	/**
	 * Build the service over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store      = $this->createMock(type: AnnotationStore::class);
		$this->visibility = $this->createMock(type: AnnotationVisibilityService::class);
		$this->versions   = $this->createMock(type: DocumentVersionReader::class);
		$this->input      = $this->createMock(type: AnnotationInput::class);

		$time = $this->createMock(type: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime('2026-12-01T10:00:00+00:00'));

		$this->service = new AnnotationService(
			store: $this->store,
			visibility: $this->visibility,
			versions: $this->versions,
			timeFactory: $time,
			csvCell: new CsvCell(),
			input: $this->input
		);
	}//end setUp()

	/**
	 * The list keeps only readable annotations, sorts them by page and marks
	 * those made on an earlier version as not current.
	 *
	 * @return void
	 */
	public function testListForDocumentFiltersSortsAndMarksVersion(): void {
		$this->versions->expects($this->once())->method('current')
			->with('carol', 7, ['schema' => 'agenda-item', 'objectId' => 'item-1'])
			->willReturn(self::CURRENT);
		$this->store->expects($this->once())->method('rows')->with(['fileId' => 7])->willReturn(
			[
				['id' => 'a', 'page' => 3, 'fileVersion' => '200'],
				['id' => 'hidden', 'page' => 1, 'fileVersion' => '200'],
				['id' => 'b', 'page' => 2, 'fileVersion' => '100'],
				['id' => 'c'],
			]
		);
		$this->visibility->method('canRead')->willReturnCallback(static fn (array $a): bool => $a['id'] !== 'hidden');
		$this->visibility->method('hasFaction')->with('carol')->willReturn(true);

		$list = $this->service->listForDocument(fileId: 7, userId: 'carol', context: ['agendaItem' => 'item-1', 'meeting' => 'm-1']);

		self::assertSame(expected: ['c', 'b', 'a'], actual: array_column($list['results'], 'id'));
		self::assertSame(expected: [false, false, true], actual: array_column($list['results'], 'current'));
		self::assertSame(expected: '200', actual: $list['fileVersion']);
		self::assertSame(expected: 'v2', actual: $list['versionLabel']);
		self::assertSame(expected: 'Raadsvoorstel.pdf', actual: $list['name']);
		self::assertSame(expected: '/Raad/Raadsvoorstel.pdf', actual: $list['path']);
		self::assertSame(expected: self::CURRENT['paper'], actual: $list['paper']);
		self::assertTrue(condition: $list['canShareWithFaction']);
	}//end testListForDocumentFiltersSortsAndMarksVersion()

	/**
	 * A new annotation takes its author, file and version from the session
	 * and the file, never from the request, and defaults to private.
	 *
	 * @return void
	 */
	public function testCreateBindsTheAnnotationToTheCurrentVersion(): void {
		$data = ['meeting' => 'm-1', 'author' => 'mallory', 'fileVersion' => '1'];
		$this->versions->method('current')->with('carol', 7, ['schema' => 'meeting', 'objectId' => 'm-1'])->willReturn(self::CURRENT);
		$this->input->method('anchor')->with($data)->willReturn(['annotationType' => 'highlight', 'page' => 1]);
		$this->input->method('content')->with($data, [])->willReturn(['color' => 'yellow']);
		$this->input->method('context')->with($data)->willReturn(['meeting' => 'm-1']);
		$this->visibility->expects($this->once())->method('assertMayShare')->with('private', 'carol', 'm-1');
		$this->store->expects($this->once())->method('save')->with(
			[
				'annotationType' => 'highlight',
				'page'           => 1,
				'color'          => 'yellow',
				'meeting'        => 'm-1',
				'visibility'     => 'private',
				'fileId'         => 7,
				'fileVersion'    => '200',
				'versionLabel'   => 'v2',
				'documentName'   => 'Raadsvoorstel.pdf',
				'author'         => 'carol',
				'createdAt'      => '2026-12-01T10:00:00+00:00',
			],
			null
		)->willReturn(['id' => 'new']);

		self::assertSame(
			expected: ['id' => 'new', 'current' => true],
			actual: $this->service->create(fileId: 7, data: $data, userId: 'carol')
		);
	}//end testCreateBindsTheAnnotationToTheCurrentVersion()

	/**
	 * An explicit visibility is checked for the meeting the context names;
	 * without a meeting the check gets an empty one.
	 *
	 * @return void
	 */
	public function testCreateChecksAnExplicitVisibility(): void {
		$this->versions->method('current')->with('carol', 7, [])->willReturn(self::CURRENT);
		$this->input->method('anchor')->willReturn([]);
		$this->input->method('content')->willReturn([]);
		$this->input->method('context')->willReturn([]);
		$this->visibility->expects($this->once())->method('assertMayShare')->with('faction', 'carol', '');
		$this->store->method('save')->willReturnCallback(static fn (array $a): array => $a);

		$saved = $this->service->create(fileId: 7, data: ['visibility' => 'faction'], userId: 'carol');

		self::assertSame(expected: 'faction', actual: $saved['visibility']);
	}//end testCreateChecksAnExplicitVisibility()

	/**
	 * An annotation the user cannot see answers as missing, before any
	 * author check.
	 *
	 * @return void
	 */
	public function testUpdateOfAnInvisibleAnnotationIsMissing(): void {
		$this->store->method('find')->with('a-1')->willReturn(['id' => 'a-1', 'author' => 'dave']);
		$this->visibility->method('canRead')->willReturn(false);
		$this->visibility->expects($this->never())->method('assertAuthor');
		$this->store->expects($this->never())->method('save');

		$this->expectException(MissingObjectException::class);
		$this->service->update(id: 'a-1', data: [], userId: 'carol');
	}//end testUpdateOfAnInvisibleAnnotationIsMissing()

	/**
	 * An annotation that does not exist answers as missing.
	 *
	 * @return void
	 */
	public function testDeleteOfAnUnknownAnnotationIsMissing(): void {
		$this->store->method('find')->willReturn(null);
		$this->store->expects($this->never())->method('removeAll');

		$this->expectException(MissingObjectException::class);
		$this->service->delete(id: 'nope', userId: 'carol');
	}//end testDeleteOfAnUnknownAnnotationIsMissing()

	/**
	 * Update merges the new content over the stored annotation, applies a
	 * new visibility, and saves without the id and current flag.
	 *
	 * @return void
	 */
	public function testUpdateMergesContentAndVisibility(): void {
		$stored = ['id' => 'a-1', 'author' => 'carol', 'meeting' => 'm-1', 'visibility' => 'private', 'color' => 'yellow', 'current' => true];
		$this->store->method('find')->willReturn($stored);
		$this->visibility->method('canRead')->willReturn(true);
		$this->visibility->expects($this->once())->method('assertAuthor')->with($stored, 'carol');
		$this->input->method('content')->with(['color' => 'red', 'visibility' => 'meeting'], $stored)->willReturn(['color' => 'red']);
		$this->visibility->expects($this->once())->method('assertMayShare')->with('meeting', 'carol', 'm-1');
		$this->store->expects($this->once())->method('save')->with(
			['color' => 'red', 'author' => 'carol', 'meeting' => 'm-1', 'visibility' => 'meeting'],
			'a-1'
		)->willReturn(['id' => 'a-1', 'color' => 'red']);

		self::assertSame(
			expected: ['id' => 'a-1', 'color' => 'red'],
			actual: $this->service->update(id: 'a-1', data: ['color' => 'red', 'visibility' => 'meeting'], userId: 'carol')
		);
	}//end testUpdateMergesContentAndVisibility()

	/**
	 * Without a visibility in the request, the stored one is kept; with none
	 * stored and no meeting, private and an empty meeting are checked.
	 *
	 * @return void
	 */
	public function testUpdateKeepsTheStoredVisibility(): void {
		$stored = ['id' => 'a-1', 'author' => 'carol'];
		$this->store->method('find')->willReturn($stored);
		$this->visibility->method('canRead')->willReturn(true);
		$this->input->method('content')->willReturn([]);
		$this->visibility->expects($this->once())->method('assertMayShare')->with('private', 'carol', '');
		$this->store->expects($this->once())->method('save')->with(['author' => 'carol'], 'a-1')->willReturn([]);

		$this->service->update(id: 'a-1', data: [], userId: 'carol');
	}//end testUpdateKeepsTheStoredVisibility()

	/**
	 * Someone else's visible annotation cannot be changed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-annotations/spec.md#scenario-non-author-cannot-modify-a-shared-annotation
	 */
	public function testUpdateByANonAuthorIsRefused(): void {
		$this->store->method('find')->willReturn(['id' => 'a-1', 'author' => 'dave']);
		$this->visibility->method('canRead')->willReturn(true);
		$this->visibility->method('assertAuthor')->willThrowException(new AccessDeniedException('not yours'));
		$this->store->expects($this->never())->method('save');

		$this->expectException(AccessDeniedException::class);
		$this->service->update(id: 'a-1', data: [], userId: 'carol');
	}//end testUpdateByANonAuthorIsRefused()

	/**
	 * The author deletes their own annotation.
	 *
	 * @return void
	 */
	public function testDeleteRemovesTheAuthorsAnnotation(): void {
		$stored = ['id' => 'a-1', 'author' => 'carol'];
		$this->store->method('find')->willReturn($stored);
		$this->visibility->method('canRead')->willReturn(true);
		$this->visibility->expects($this->once())->method('assertAuthor')->with($stored, 'carol');
		$this->store->expects($this->once())->method('removeAll')->with(['a-1'])->willReturn(1);

		$this->service->delete(id: 'a-1', userId: 'carol');
	}//end testDeleteRemovesTheAuthorsAnnotation()

	/**
	 * Counts per agenda item include only readable annotations on an item.
	 *
	 * @return void
	 */
	public function testCountsForMeetingCountVisibleAnnotationsPerItem(): void {
		$this->store->expects($this->once())->method('rows')->with(['meeting' => 'm-1'])->willReturn(
			[
				['id' => '1', 'agendaItem' => 'i-1'],
				['id' => '2', 'agendaItem' => 'i-1'],
				['id' => '3', 'agendaItem' => 'i-2'],
				['id' => 'hidden', 'agendaItem' => 'i-2'],
				['id' => '5'],
			]
		);
		$this->visibility->method('canRead')->willReturnCallback(static fn (array $a): bool => $a['id'] !== 'hidden');

		self::assertSame(
			expected: ['i-1' => 2, 'i-2' => 1],
			actual: $this->service->countsForMeeting(meetingId: 'm-1', userId: 'carol')
		);
	}//end testCountsForMeetingCountVisibleAnnotationsPerItem()

	/**
	 * A blank meeting has no counts and reads nothing.
	 *
	 * @return void
	 */
	public function testCountsForABlankMeetingAreEmpty(): void {
		$this->store->expects($this->never())->method('rows');

		self::assertSame(expected: [], actual: $this->service->countsForMeeting(meetingId: ' ', userId: 'carol'));
	}//end testCountsForABlankMeetingAreEmpty()

	/**
	 * The export holds only the user's own annotations, oldest first, with
	 * defaults for missing fields.
	 *
	 * @return void
	 */
	public function testExportRowsHoldOnlyOwnAnnotationsOldestFirst(): void {
		$this->store->expects($this->once())->method('rows')->with(['author' => 'carol'])->willReturn(
			[
				[
					'id'             => 'a',
					'author'         => 'carol',
					'documentName'   => 'Nota.pdf',
					'page'           => 2,
					'annotationType' => 'sticky-note',
					'bodyText'       => 'Check',
					'visibility'     => 'faction',
					'versionLabel'   => 'v1',
					'createdAt'      => '2026-12-02',
				],
				['id' => 'b', 'author' => 'carol', 'fileId' => 9, 'quote' => 'Quoted', 'createdAt' => '2026-12-01'],
				['id' => 'x', 'author' => 'dave', 'createdAt' => '2026-11-01'],
				['author' => 'carol', 'createdAt' => '2026-10-01'],
			]
		);

		self::assertSame(
			expected: [
				['document' => 'File 9', 'page' => 0, 'type' => '', 'text' => 'Quoted', 'visibility' => 'private', 'version' => '', 'date' => '2026-12-01'],
				['document' => 'Nota.pdf', 'page' => 2, 'type' => 'sticky-note', 'text' => 'Check', 'visibility' => 'faction', 'version' => 'v1', 'date' => '2026-12-02'],
			],
			actual: $this->service->exportRows(userId: 'carol')
		);
	}//end testExportRowsHoldOnlyOwnAnnotationsOldestFirst()

	/**
	 * A blank user has nothing to export and nothing is read.
	 *
	 * @return void
	 */
	public function testABlankUserOwnsNothing(): void {
		$this->store->expects($this->never())->method('rows');
		$this->store->expects($this->once())->method('removeAll')->with([])->willReturn(0);

		self::assertSame(expected: [], actual: $this->service->exportRows(userId: ''));
		self::assertSame(expected: 0, actual: $this->service->deleteOwn(userId: ''));
	}//end testABlankUserOwnsNothing()

	/**
	 * The CSV has a header row and escaped cells, CRLF terminated.
	 *
	 * @return void
	 */
	public function testExportCsvEscapesCells(): void {
		$this->store->method('rows')->willReturn(
			[['id' => 'a', 'author' => 'carol', 'documentName' => 'A, B.pdf', 'bodyText' => '=SUM(1)', 'createdAt' => 'd']]
		);

		self::assertSame(
			expected: "document,page,type,text,visibility,version,date\r\n\"A, B.pdf\",0,,'=SUM(1),private,,d\r\n",
			actual: $this->service->exportCsv(userId: 'carol')
		);
	}//end testExportCsvEscapesCells()

	/**
	 * DeleteOwn removes every annotation the user wrote and nobody else's.
	 *
	 * @return void
	 */
	public function testDeleteOwnRemovesOnlyTheUsersAnnotations(): void {
		$this->store->method('rows')->willReturn(
			[['id' => 'a', 'author' => 'carol'], ['id' => 'b', 'author' => 'dave'], ['id' => 'c', 'author' => 'carol']]
		);
		$this->store->expects($this->once())->method('removeAll')->with(['a', 'c'])->willReturn(2);

		self::assertSame(expected: 2, actual: $this->service->deleteOwn(userId: 'carol'));
	}//end testDeleteOwnRemovesOnlyTheUsersAnnotations()
}//end class
