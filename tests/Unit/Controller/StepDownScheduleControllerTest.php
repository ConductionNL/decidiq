<?php

/**
 * Tests for StepDownScheduleController.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/step-down-schedule-export/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\StepDownScheduleController;
use OCA\Decidiq\Exception\ExportBundleException;
use OCA\Decidiq\Service\StepDown\StepDownScheduleExport;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * A body the caller cannot read is a 404 before any export; a refusal keeps
 * its status; a PDF downloads as an attachment.
 *
 * @spec openspec/changes/step-down-schedule-export/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
 */
class StepDownScheduleControllerTest extends TestCase {
	/**
	 * The controller over doubles.
	 *
	 * @param bool                   $readable Whether the caller may read the body.
	 * @param StepDownScheduleExport $exports  The export double.
	 *
	 * @return StepDownScheduleController
	 */
	private function controller(bool $readable, StepDownScheduleExport $exports): StepDownScheduleController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnMap(
			[
				['depublicationDate', null, '2027-12-31'],
				['window', '', 'all'],
				['publicationDate', '', '2027-01-15'],
			]
		);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($readable === true ? $this->createMock(ObjectEntityInterface::class) : null);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new StepDownScheduleController($request, $exports, $objects, $l10n);
	}//end controller()

	/**
	 * An unreadable body never reaches the export.
	 *
	 * @return void
	 */
	public function testUnreadableBodyIsNotFound(): void {
		$exports = $this->createMock(StepDownScheduleExport::class);
		$exports->expects(self::never())->method('export');

		$response = $this->controller(false, $exports)->export('body-1');
		self::assertInstanceOf(JSONResponse::class, $response);
		self::assertSame(404, $response->getStatus());
	}//end testUnreadableBodyIsNotFound()

	/**
	 * A refusal answers with its own status and message.
	 *
	 * @return void
	 */
	public function testRefusalKeepsItsStatus(): void {
		$exports = $this->createMock(StepDownScheduleExport::class);
		$exports->method('export')->willThrowException(new ExportBundleException('dates', 400));

		$response = $this->controller(true, $exports)->export('body-1');
		self::assertSame(400, $response->getStatus());
		self::assertSame(['message' => 'dates'], $response->getData());
	}//end testRefusalKeepsItsStatus()

	/**
	 * The PDF downloads as an attachment with the request's dates passed on.
	 *
	 * @return void
	 */
	public function testPdfDownloads(): void {
		$exports = $this->createMock(StepDownScheduleExport::class);
		$exports->expects(self::once())->method('export')
			->with('body-1', 'all', '2027-01-15', '2027-12-31')
			->willReturn(['name' => 'step-down-schedule-raad-2027-01-15.pdf', 'pdf' => '%PDF']);

		$response = $this->controller(true, $exports)->export('body-1');
		self::assertInstanceOf(DataDisplayResponse::class, $response);
		self::assertSame('%PDF', $response->getData());
		// getHeaders() reaches the server container; the headers set are read directly.
		$headers = (new \ReflectionProperty(\OCP\AppFramework\Http\Response::class, 'headers'))->getValue($response);
		self::assertSame('application/pdf', $headers['Content-Type']);
		self::assertSame('attachment; filename="step-down-schedule-raad-2027-01-15.pdf"', $headers['Content-Disposition']);
	}//end testPdfDownloads()
}//end class
