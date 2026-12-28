<?php

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\AgendaExportController;
use OCA\Decidiq\Kernel\Contracts\AgendaAuthorizationGuardInterface;
use OCA\Decidiq\Service\AgendaCsvExport;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * Only the chair, secretary and admin download the agenda CSV.
 *
 * @spec openspec/specs/agenda-publication/spec.md
 */
class AgendaExportControllerTest extends TestCase {

	public function testAnAuthorisedCallerDownloadsTheCsv(): void {
		$guard = $this->createMock(AgendaAuthorizationGuardInterface::class);
		$guard->method('requireUser')->willReturn(null);
		$guard->method('requireChairOrAdmin')->willReturn(null);
		$export = $this->createMock(AgendaCsvExport::class);
		$export->method('export')->with('m-1')->willReturn("Nummer\r\n");

		$response = (new AgendaExportController($this->createMock(IRequest::class), $export, $guard))->csv(meetingId: 'm-1');

		$this->assertInstanceOf(DataDisplayResponse::class, $response);
		$this->assertSame("Nummer\r\n", $response->getData());
	}//end testAnAuthorisedCallerDownloadsTheCsv()

	public function testAFirstRefusalIsReturnedAndNothingIsExported(): void {
		$refusal = new JSONResponse(['message' => 'no'], 403);
		$guard = $this->createMock(AgendaAuthorizationGuardInterface::class);
		$guard->method('requireUser')->willReturn(null);
		$guard->method('requireChairOrAdmin')->willReturn($refusal);
		$export = $this->createMock(AgendaCsvExport::class);
		$export->expects($this->never())->method('export');

		$response = (new AgendaExportController($this->createMock(IRequest::class), $export, $guard))->csv(meetingId: 'm-1');

		$this->assertSame($refusal, $response);
	}//end testAFirstRefusalIsReturnedAndNothingIsExported()
}//end class
