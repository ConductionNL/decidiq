<?php

/**
 * Unit tests for DecisionListService refusals: no meeting, no Files backend.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\CaseSystemException;
use OCA\Decidiq\Service\DecisionListService;
use OCA\Decidiq\Service\MeetingFolderService;
use OCA\Decidiq\Support\FilinqPdf;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for DecisionListService.
 */
#[CoversClass(\OCA\Decidiq\Service\DecisionListService::class)]
#[UsesClass(\OCA\Decidiq\Exception\CaseSystemException::class)]
class DecisionListServiceTest extends TestCase {

	/**
	 * The service over a store answering the given meeting.
	 *
	 * @param ObjectEntity|null    $meeting The meeting entity.
	 * @param MeetingFolderService $folders The meeting folders.
	 *
	 * @return DecisionListService
	 */
	private function service(?ObjectEntity $meeting, MeetingFolderService $folders): DecisionListService {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($meeting);
		$objects->method('findAll')->willReturn([]);
		$pdf = $this->createMock(FilinqPdf::class);
		$pdf->method('fromHtml')->willReturn('%PDF list');
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters=[]): string => vsprintf($text, $parameters));

		return new DecisionListService(objectService: $objects, pdf: $pdf, folders: $folders, l10n: $l10n);
	}//end service()

	/**
	 * A meeting that does not exist answers 404 and nothing is written.
	 *
	 * @return void
	 */
	public function testAnUnknownMeetingIsRefused(): void {
		$folders = $this->createMock(MeetingFolderService::class);
		$folders->expects($this->never())->method('writeMeetingFile');

		try {
			$this->service(null, $folders)->render('m404', []);
			$this->fail('A decision list was rendered for no meeting');
		} catch (CaseSystemException $e) {
			$this->assertSame('Meeting not found', $e->getMessage());
			$this->assertSame(404, $e->getStatus());
		}
	}//end testAnUnknownMeetingIsRefused()

	/**
	 * Without a Files backend the list cannot be stored: 503.
	 *
	 * @return void
	 */
	public function testWithoutFilesTheListIsRefused(): void {
		$meeting = $this->createMock(ObjectEntity::class);
		$meeting->method('jsonSerialize')->willReturn(['id' => 'm1', 'title' => 'Raad']);
		$folders = $this->createMock(MeetingFolderService::class);
		$folders->expects($this->once())
			->method('writeMeetingFile')
			->with($this->anything(), 'Minutes', 'Besluitenlijst.pdf', '%PDF list')
			->willReturn(null);

		try {
			$this->service($meeting, $folders)->render('m1', []);
			$this->fail('A list that could not be stored was reported as stored');
		} catch (CaseSystemException $e) {
			$this->assertSame('The decision list could not be stored: the Files backend is unavailable.', $e->getMessage());
			$this->assertSame(503, $e->getStatus());
		}
	}//end testWithoutFilesTheListIsRefused()

}//end class
