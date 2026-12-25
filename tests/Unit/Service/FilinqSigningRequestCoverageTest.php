<?php

/**
 * Unit tests for FilinqSigningRequest's refusals.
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

use OCA\Decidiq\Service\FilinqSigningRequest;
use OCA\Decidiq\Service\MeetingFolderService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A subject without a PDF is refused before anything is sent.
 */
#[CoversClass(\OCA\Decidiq\Service\FilinqSigningRequest::class)]
class FilinqSigningRequestCoverageTest extends TestCase {

	/**
	 * A motion has no PDF to sign; nothing is read.
	 *
	 * @return void
	 */
	public function testAMotionIsRefused(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('find');
		$request = new FilinqSigningRequest(objectService: $objects, folders: $this->createMock(MeetingFolderService::class));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('No PDF of this motion to sign was found. Generate the PDF first.');
		$request->payload(subjectType: 'motion', subjectId: 'mo-1', signatories: []);
	}//end testAMotionIsRefused()

	/**
	 * A decision list of a meeting that cannot be read is refused without
	 * looking in the meeting folder.
	 *
	 * @return void
	 */
	public function testADecisionListOfAnUnreadableMeetingIsRefused(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('find')->willThrowException(new RuntimeException('database down'));
		$folders = $this->createMock(MeetingFolderService::class);
		$folders->expects($this->never())->method('meetingFile');
		$request = new FilinqSigningRequest(objectService: $objects, folders: $folders);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('No PDF of this decision-list to sign was found. Generate the PDF first.');
		$request->payload(subjectType: 'decision-list', subjectId: 'meet-1', signatories: []);
	}//end testADecisionListOfAnUnreadableMeetingIsRefused()
}//end class
