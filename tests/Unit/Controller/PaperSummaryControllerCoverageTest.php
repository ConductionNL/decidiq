<?php

/**
 * Request-parameter tests for PaperSummaryController.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Controller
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

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\PaperSummaryController;
use OCA\Decidiq\Kernel\Contracts\PaperSummaryServiceInterface;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A comparison passes the compared file as an integer; a summary passes none.
 */
#[CoversClass(\OCA\Decidiq\Controller\PaperSummaryController::class)]
class PaperSummaryControllerCoverageTest extends TestCase {

	/**
	 * The controller over a request carrying these parameters.
	 *
	 * @param array<string, mixed>         $params    The request parameters.
	 * @param PaperSummaryServiceInterface $summaries The summary service.
	 *
	 * @return PaperSummaryController
	 */
	private function controller(array $params, PaperSummaryServiceInterface $summaries): PaperSummaryController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default));
		return new PaperSummaryController(request: $request, summaries: $summaries);
	}//end controller()

	/**
	 * A comparedFileId sent as text reaches the service as an integer.
	 *
	 * @return void
	 */
	public function testAComparedFileIsPassedAsAnInteger(): void {
		$summaries = $this->createMock(PaperSummaryServiceInterface::class);
		$summaries->expects(self::once())->method('request')
			->with('item-1', 900412, 'comparison', self::identicalTo(910001))
			->willReturn(['status' => 'requested']);

		$response = $this->controller(['fileId' => '900412', 'kind' => 'comparison', 'comparedFileId' => '910001'], $summaries)->create(id: 'item-1');

		self::assertSame([201, ['status' => 'requested']], [$response->getStatus(), $response->getData()]);
	}//end testAComparedFileIsPassedAsAnInteger()

	/**
	 * An empty comparedFileId is no comparison.
	 *
	 * @return void
	 */
	public function testAnEmptyComparedFileIsNone(): void {
		$summaries = $this->createMock(PaperSummaryServiceInterface::class);
		$summaries->expects(self::once())->method('request')
			->with('item-1', 900412, 'summary', self::identicalTo(null))
			->willReturn(['status' => 'requested']);

		$response = $this->controller(['fileId' => 900412, 'comparedFileId' => ''], $summaries)->create(id: 'item-1');

		self::assertSame(201, $response->getStatus());
	}//end testAnEmptyComparedFileIsNone()
}//end class
