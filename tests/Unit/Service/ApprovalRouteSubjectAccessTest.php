<?php

/**
 * Tests: a route's subject is reached in the register it lives in, not only in decidiq's.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalRouteService;
use OCA\Decidiq\Service\ApprovalRouteStepMapper;
use OCA\Decidiq\Service\ApprovalStageGuard;
use OCA\Decidiq\Service\MandateDirectory;
use OCA\Decidiq\Service\RegisterObjectStore;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\Decidiq\Service\ApprovalRouteService::assertSubjectAccessible
 * @covers \OCA\Decidiq\Service\RegisterObjectStore::findForeign
 *
 * @spec openspec/specs/approval-routes/spec.md (REQ-AR-008)
 */
class ApprovalRouteSubjectAccessTest extends TestCase {

	/**
	 * @var ObjectServiceInterface&MockObject
	 */
	private $objects;

	/**
	 * Build the OpenRegister double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
	}//end setUp()

	/**
	 * The engine over a real store on the OpenRegister double.
	 *
	 * @return ApprovalRouteService The service.
	 */
	private function service(): ApprovalRouteService {
		$store = new RegisterObjectStore(objectService: $this->objects);

		return new ApprovalRouteService(
			store: $store,
			guard: new ApprovalStageGuard(mandates: new MandateDirectory(store: $store)),
			mapper: new ApprovalRouteStepMapper(),
		);
	}//end service()

	/**
	 * A row OpenRegister would hand back.
	 *
	 * @return ObjectEntityInterface&MockObject The row.
	 */
	private function row(): ObjectEntityInterface {
		$row = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$row->method('jsonSerialize')->willReturn(['id' => 'doc-1']);

		return $row;
	}//end row()

	/**
	 * A dossiq document: decidiq's register refuses the schema, so the subject is read by uuid anywhere.
	 *
	 * @return void
	 */
	public function testAnotherAppsSubjectIsReadOutsideDecidiqsRegister(): void {
		$seen = [];
		$this->objects->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use (&$seen) {
				$seen[] = [$id, $options?->register, $options?->schema];
				if ($options?->register === 'decidiq') {
					throw new RuntimeException('Schema slug "informatieobject" is not carried by register "decidiq"');
				}

				return $this->row();
			}
		);

		$this->service()->assertSubjectAccessible(subject: 'doc-1', subjectSchema: 'informatieobject');

		self::assertSame(expected: [['doc-1', 'decidiq', 'informatieobject'], ['doc-1', null, null]], actual: $seen);
	}//end testAnotherAppsSubjectIsReadOutsideDecidiqsRegister()

	/**
	 * A subject named with its register is read in that register, never in decidiq's.
	 *
	 * @return void
	 */
	public function testANamedRegisterIsReadThere(): void {
		$this->objects->expects($this->once())->method('find')->with(
			'doc-1',
			$this->callback(
				callback: static fn (ObjectFindOptions $options): bool => $options->register === 'dossiq' && $options->schema === 'informatieobject'
			)
		)->willReturn($this->row());

		$this->service()->assertSubjectAccessible(subject: 'doc-1', subjectSchema: 'informatieobject', subjectRegister: 'dossiq');
	}//end testANamedRegisterIsReadThere()

	/**
	 * The fallback still runs as the caller: nothing back is a refusal.
	 *
	 * @return void
	 */
	public function testAForeignSubjectTheCallerCannotReachIsRefused(): void {
		$this->objects->method('find')->willReturnCallback(
			static function (int|string $id, ?ObjectFindOptions $options = null) {
				if ($options?->register === 'decidiq') {
					throw new RuntimeException('Schema slug "informatieobject" is not carried by register "decidiq"');
				}

				return null;
			}
		);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'This subject cannot be reached');
		$this->service()->assertSubjectAccessible(subject: 'doc-1', subjectSchema: 'informatieobject');
	}//end testAForeignSubjectTheCallerCannotReachIsRefused()

	/**
	 * A decidiq schema whose object is absent is refused without searching other registers.
	 *
	 * @return void
	 */
	public function testAMissingDecidiqSubjectIsRefusedWithoutAFallback(): void {
		$this->objects->expects($this->once())->method('find')->willReturn(null);

		$this->expectException(exception: RuntimeException::class);
		$this->service()->assertSubjectAccessible(subject: 'd-1', subjectSchema: 'decision');
	}//end testAMissingDecidiqSubjectIsRefusedWithoutAFallback()

	/**
	 * An empty uuid reads nothing.
	 *
	 * @return void
	 */
	public function testFindForeignWithoutAUuidReadsNothing(): void {
		$this->objects->expects($this->never())->method('find');

		self::assertNull(actual: (new RegisterObjectStore(objectService: $this->objects))->findForeign(uuid: ' '));
	}//end testFindForeignWithoutAUuidReadsNothing()
}//end class
