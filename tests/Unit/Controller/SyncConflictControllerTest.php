<?php

/**
 * Unit tests for SyncConflictController: status codes for reporting and
 * resolving sync conflicts.
 *
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\SyncConflictController;
use OCA\Decidiq\Exception\SyncConflictRefusedException;
use OCA\Decidiq\Service\SyncConflictService;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */
class SyncConflictControllerTest extends TestCase {

	/**
	 * A new conflict answers201 and an updated one200.
	 *
	 * @return void
	 */
	public function testANewConflictAnswers201AndAnUpdatedOne200(): void {
		$service = $this->createMock(originalClassName: SyncConflictService::class);
		$service->expects(self::exactly(count: 2))->method('record')
			->with(['externalIdentifier' => 'b-1', 'field' => 'location'])
			->willReturnOnConsecutiveCalls(
				['conflict' => ['id' => 'c-1', 'status' => 'open'], 'created' => true],
				['conflict' => ['id' => 'c-1', 'status' => 'open'], 'created' => false]
			);
		$controller = $this->controller(service: $service, params: ['externalIdentifier' => 'b-1', 'field' => 'location']);

		$first = $controller->create();
		self::assertSame(expected: 201, actual: $first->getStatus());
		self::assertSame(expected: ['id' => 'c-1', 'status' => 'open'], actual: $first->getData());
		self::assertSame(expected: 200, actual: $controller->create()->getStatus());
	}//end testANewConflictAnswers201AndAnUpdatedOne200()

	/**
	 * A refused report answers its status.
	 *
	 * @return void
	 */
	public function testARefusedReportAnswersItsStatus(): void {
		foreach ([400, 401, 403, 404] as $status) {
			$service = $this->createMock(originalClassName: SyncConflictService::class);
			$service->method('record')->willThrowException(new SyncConflictRefusedException(message: 'No', status: $status));

			$response = $this->controller(service: $service, params: [])->create();
			self::assertSame(expected: $status, actual: $response->getStatus());
			self::assertSame(expected: ['message' => 'No'], actual: $response->getData());
		}
	}//end testARefusedReportAnswersItsStatus()

	/**
	 * Resolve passes the choice and answers200.
	 *
	 * @return void
	 */
	public function testResolvePassesTheChoiceAndAnswers200(): void {
		$service = $this->createMock(originalClassName: SyncConflictService::class);
		$service->expects(self::once())->method('resolve')
			->with('c-1', 'merged', 'Raadszaal', 'samen')
			->willReturn(['id' => 'c-1', 'status' => 'resolved-merged']);
		$controller = $this->controller(service: $service, params: ['resolution' => 'merged', 'mergedValue' => 'Raadszaal', 'note' => 'samen']);

		$response = $controller->resolve(id: 'c-1');
		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: 'resolved-merged', actual: $response->getData()['status']);
	}//end testResolvePassesTheChoiceAndAnswers200()

	/**
	 * A non text note is dropped.
	 *
	 * @return void
	 */
	public function testANonTextNoteIsDropped(): void {
		$service = $this->createMock(originalClassName: SyncConflictService::class);
		$service->expects(self::once())->method('resolve')->with('c-1', 'local', null, null)->willReturn(['id' => 'c-1']);

		$this->controller(service: $service, params: ['resolution' => 'local', 'note' => ['x']])->resolve(id: 'c-1');
	}//end testANonTextNoteIsDropped()

	/**
	 * A refused resolution answers its status.
	 *
	 * @return void
	 */
	public function testARefusedResolutionAnswersItsStatus(): void {
		foreach ([400, 403, 404, 409] as $status) {
			$service = $this->createMock(originalClassName: SyncConflictService::class);
			$service->method('resolve')->willThrowException(new SyncConflictRefusedException(message: 'No', status: $status));

			$response = $this->controller(service: $service, params: ['resolution' => 'local'])->resolve(id: 'c-1');
			self::assertSame(expected: $status, actual: $response->getStatus());
		}
	}//end testARefusedResolutionAnswersItsStatus()

	/**
	 * The controller over a request with these parameters.
	 *
	 * @param SyncConflictService  $service The service mock
	 * @param array<string, mixed> $params  The request parameters
	 *
	 * @return SyncConflictController
	 */
	private function controller(SyncConflictService $service, array $params): SyncConflictController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn($params);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default)
		);

		return new SyncConflictController(request: $request, conflicts: $service);
	}//end controller()
}//end class
