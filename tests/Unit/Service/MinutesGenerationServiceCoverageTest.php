<?php

/**
 * Unit tests for meeting references and signers in MinutesGenerationService.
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

use OCA\Decidiq\Service\MinutesDraftRenderer;
use OCA\Decidiq\Service\MinutesGenerationService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Decidiq\Support\RegisterOptions;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * An expanded meeting reference, an unidentifiable one, and a second signer.
 */
#[CoversClass(\OCA\Decidiq\Service\MinutesGenerationService::class)]
#[UsesClass(\OCA\Decidiq\Service\MinutesDraftRenderer::class)]
#[UsesClass(\OCA\Decidiq\Service\MinutesRecordReader::class)]
#[UsesClass(\OCA\Decidiq\Service\MeetingAttendanceReader::class)]
#[UsesClass(\OCA\Decidiq\Service\MeetingScopedRecords::class)]
#[UsesClass(RegisterOptions::class)]
class MinutesGenerationServiceCoverageTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * Service under test.
	 *
	 * @var MinutesGenerationService
	 */
	private MinutesGenerationService $service;

	/**
	 * Build the service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->objects->method('setRegister')->willReturnSelf();
		$this->objects->method('setSchema')->willReturnSelf();
		$this->service = new MinutesGenerationService(
			logger: $this->createMock(LoggerInterface::class),
			renderer: new MinutesDraftRenderer(),
			objectService: $this->objects,
		);
	}//end setUp()

	/**
	 * An entity double with the given data.
	 *
	 * @param array<string,mixed> $data The data.
	 *
	 * @return ObjectEntity&MockObject
	 */
	private function entity(array $data): ObjectEntity&MockObject {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn($data);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * Serve the minutes and the meeting (whose data carries no id).
	 *
	 * @param array<string,mixed> $minutes The minutes data.
	 *
	 * @return void
	 */
	private function serve(array $minutes): void {
		$this->objects->method('find')->willReturnCallback(
			fn (string $id): ?ObjectEntity => match ($id) {
				'min-1' => $this->entity($minutes),
				'm-1'   => $this->entity(['title' => 'Raadsvergadering']),
				default => null,
			}
		);
	}//end serve()

	/**
	 * A meeting without its own id takes the id from the minutes' expanded reference.
	 *
	 * @return void
	 */
	public function testMeetingIdFromExpandedReference(): void {
		$this->serve(['title' => 'Notulen', 'relations' => ['meeting' => 'm-1'], 'meeting' => ['uuid' => 'm-1']]);
		$queried = [];
		$this->objects->method('findAll')->willReturnCallback(
			function (array $config) use (&$queried): array {
				$queried[] = $config['filters'];
				if (($config['filters']['schema'] ?? '') === 'agenda-item') {
					return [$this->entity(['title' => 'Opening', 'orderNumber' => 1])];
				}

				return [];
			}
		);

		$draft = $this->service->generateDraft(minutesId: 'min-1');

		$this->assertStringContainsString('Raadsvergadering', $draft);
		$this->assertStringContainsString('Opening', $draft);
		$this->assertContains('m-1', array_merge(...array_map('array_values', $queried)));
	}//end testMeetingIdFromExpandedReference()

	/**
	 * A findAll page of plain data arrays is read as it is.
	 *
	 * @return void
	 */
	public function testAPlainArrayPageIsReadAsData(): void {
		$this->serve(['title' => 'Notulen', 'meeting' => 'm-1']);
		$this->objects->method('findAll')->willReturnCallback(
			static fn (array $config): array => (($config['filters']['schema'] ?? '') === 'agenda-item') ? [['title' => 'Rondvraag', 'orderNumber' => 1]] : []
		);

		$this->assertStringContainsString('Rondvraag', $this->service->generateDraft(minutesId: 'min-1'));
	}//end testAPlainArrayPageIsReadAsData()

	/**
	 * A meeting that cannot be identified reads no related objects.
	 *
	 * @return void
	 */
	public function testUnidentifiedMeetingReadsNoParts(): void {
		$this->serve(['title' => 'Notulen', 'relations' => ['meeting' => 'm-1'], 'meeting' => ['name' => 'x']]);
		$this->objects->expects(self::never())->method('findAll');

		$this->assertStringContainsString('Raadsvergadering', $this->service->generateDraft(minutesId: 'min-1'));
	}//end testUnidentifiedMeetingReadsNoParts()

	/**
	 * Approving adds the approver to the existing signers once.
	 *
	 * @return void
	 */
	public function testApprovalAddsASecondSignerOnce(): void {
		$this->serve(['lifecycle' => 'review', 'signedBy' => ['Voorzitter']]);
		$saved = [];
		$this->objects->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): ObjectEntity {
				$saved[] = $object;
				return $this->entity($object);
			}
		);

		$result = $this->service->transition(minutesId: 'min-1', newLifecycle: 'approved', displayName: 'Griffier');

		$this->assertSame(['Voorzitter', 'Griffier'], $result['signedBy']);
		$this->assertSame('approved', $saved[0]['lifecycle']);
	}//end testApprovalAddsASecondSignerOnce()

	/**
	 * Approving raises the version by one.
	 *
	 * @return void
	 */
	public function testApprovalRaisesTheVersionByOne(): void {
		$saved = [];
		$this->objects->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): ObjectEntity {
				$saved[] = $object;
				return $this->entity(data: $object);
			}
		);

		$this->serve(minutes: ['lifecycle' => 'review', 'version' => 3]);
		$this->service->transition(minutesId: 'min-1', newLifecycle: 'approved', displayName: 'Griffier');
		$this->assertSame(expected: 4, actual: $saved[0]['version']);
	}//end testApprovalRaisesTheVersionByOne()

	/**
	 * Minutes without a version start at 1, so approval makes them 2.
	 *
	 * @return void
	 */
	public function testApprovalOfUnversionedMinutesMakesVersionTwo(): void {
		$saved = [];
		$this->objects->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): ObjectEntity {
				$saved[] = $object;
				return $this->entity(data: $object);
			}
		);

		$this->serve(minutes: ['lifecycle' => 'review']);
		$this->service->transition(minutesId: 'min-1', newLifecycle: 'approved', displayName: 'Griffier');
		$this->assertSame(expected: 2, actual: $saved[0]['version']);
	}//end testApprovalOfUnversionedMinutesMakesVersionTwo()

}//end class
