<?php

/**
 * Unit tests for the failure paths of ActionItemMigrationService.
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

use OCA\Decidiq\Kernel\Contracts\ActionItemWriterInterface;
use OCA\Decidiq\Service\ActionItemMigrationService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Every failing read and write leaves the legacy object for the next run, and is counted.
 */
#[CoversClass(\OCA\Decidiq\Service\ActionItemMigrationService::class)]
class ActionItemMigrationServiceCoverageTest extends TestCase {

	/**
	 * Legacy rows per schema.
	 *
	 * @var array<string, list<array<string,mixed>>|\Throwable>
	 */
	private array $legacy = [];

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The VTODO writer.
	 *
	 * @var ActionItemWriterInterface&MockObject
	 */
	private ActionItemWriterInterface&MockObject $writer;

	/**
	 * Logged warnings.
	 *
	 * @var list<array{0:string,1:array<string,mixed>}>
	 */
	private array $warnings = [];

	/**
	 * Service under test.
	 *
	 * @var ActionItemMigrationService
	 */
	private ActionItemMigrationService $service;

	/**
	 * Build the service over fakes.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->objects->method('findAll')->willReturnCallback(
			function (array $config): array {
				$rows = ($this->legacy[$config['filters']['schema']] ?? []);
				if ($rows instanceof \Throwable) {
					throw $rows;
				}

				return ['results' => $rows];
			}
		);
		$this->writer = $this->createMock(ActionItemWriterInterface::class);
		$logger       = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message, array $context): void {
				$this->warnings[] = [$message, $context];
			}
		);
		$this->service = new ActionItemMigrationService(objectService: $this->objects, writer: $this->writer, logger: $logger);
	}//end setUp()

	/**
	 * Statuses map onto the VTODO vocabulary.
	 *
	 * @return void
	 */
	public function testStatusMapping(): void {
		$this->assertSame('completed', ActionItemMigrationService::toActionItem(data: ['status' => 'Done'], uuid: 'u')['taskStatus']);
		$this->assertSame('completed', ActionItemMigrationService::toActionItem(data: ['taskStatus' => 'completed'], uuid: 'u')['taskStatus']);
		$this->assertSame('cancelled', ActionItemMigrationService::toActionItem(data: ['taskStatus' => 'cancelled'], uuid: 'u')['taskStatus']);
		$this->assertSame('in-progress', ActionItemMigrationService::toActionItem(data: ['taskStatus' => 'in-progress'], uuid: 'u')['taskStatus']);
		$this->assertSame('open', ActionItemMigrationService::toActionItem(data: ['taskStatus' => 'weird'], uuid: 'u')['taskStatus']);
	}//end testStatusMapping()

	/**
	 * A schema that cannot be listed counts as empty.
	 *
	 * @return void
	 */
	public function testUnlistableSchemaIsEmpty(): void {
		$this->legacy['task']       = new RuntimeException('no schema');
		$this->legacy['ActionItem'] = [['id' => 'a-1', 'owner' => 'ann']];

		$this->assertSame(['ann'], $this->service->pendingOwners());
	}//end testUnlistableSchemaIsEmpty()

	/**
	 * A throwing writer fails the item and leaves it unmarked.
	 *
	 * @return void
	 */
	public function testThrowingWriterFailsTheItem(): void {
		$this->legacy['task'] = [['id' => 't-1', 'owner' => 'ann', 'title' => 'T']];
		$this->writer->method('findByField')->willThrowException(new RuntimeException('dav down'));
		$this->objects->expects(self::never())->method('saveObject');

		$counts = $this->service->migrateUser('ann');

		$this->assertSame(['migrated' => 0, 'delegations' => 0, 'skipped' => 0, 'failed' => 1], $counts);
		$this->assertSame([['Decidiq: a legacy action item could not be projected', ['uuid' => 't-1', 'error' => 'dav down']]], $this->warnings);
	}//end testThrowingWriterFailsTheItem()

	/**
	 * A failing mark fails the item and does not archive it.
	 *
	 * @return void
	 */
	public function testFailingMarkFailsAndDoesNotArchive(): void {
		$this->legacy['task'] = [['id' => 't-1', 'owner' => 'ann']];
		$this->writer->method('findByField')->willReturn(['uid' => 'v-1']);
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('locked'));
		$this->objects->expects(self::never())->method('deleteObject');

		$counts = $this->service->migrateUser('ann');

		$this->assertSame(1, $counts['failed']);
		$this->assertSame([['Decidiq: a migrated legacy object could not be marked', ['uuid' => 't-1', 'error' => 'locked']]], $this->warnings);
	}//end testFailingMarkFailsAndDoesNotArchive()

	/**
	 * A failing archive still counts as migrated, and is logged.
	 *
	 * @return void
	 */
	public function testFailingArchiveStillMigrates(): void {
		$this->legacy['ActionItem'] = [['id' => 'a-1', 'owner' => 'ann']];
		$this->writer->method('findByField')->willReturn(['id' => 'v-2']);
		$this->objects->expects(self::once())->method('saveObject')
			->with(self::callback(static fn (array $data): bool => $data[ActionItemMigrationService::MARKER] === 'v-2'));
		$this->objects->method('deleteObject')->willThrowException(new RuntimeException('no archive'));

		$counts = $this->service->migrateUser('ann');

		$this->assertSame(1, $counts['migrated']);
		$this->assertSame([['Decidiq: a migrated legacy object could not be archived', ['uuid' => 'a-1', 'error' => 'no archive']]], $this->warnings);
	}//end testFailingArchiveStillMigrates()

	/**
	 * Delegations of others are left alone, unusable ones skipped, failing reads and updates counted as failed.
	 *
	 * @return void
	 */
	public function testDelegationOutcomes(): void {
		$this->legacy['delegation'] = [
			['id' => 'd-other', 'owner' => 'bob', 'task' => 't-1', 'substitute' => 'sub'],
			['id' => 'd-no-target', 'owner' => 'ann', 'substitute' => 'sub'],
			['id' => 'd-no-assignee', 'owner' => 'ann', 'task' => 't-1'],
			['id' => 'd-read-fails', 'owner' => 'ann', 'task' => 't-broken', 'substitute' => 'sub'],
			['id' => 'd-update-fails', 'owner' => 'ann', 'actionItem' => 't-2', 'delegate' => 'del'],
		];
		$this->writer->method('findByField')->willReturnCallback(
			static function (string $field, string $value): ?array {
				if ($value === 't-broken') {
					throw new RuntimeException('dav down');
				}

				return ['uid' => 'v-' . $value];
			}
		);
		$this->writer->expects(self::once())->method('update')
			->with('v-t-2', ['assignee' => 'del', 'delegationNote' => 'Delegated to del (migrated from legacy delegation d-update-fails)'])
			->willReturn(null);
		$this->objects->expects(self::never())->method('saveObject');

		$counts = $this->service->migrateUser('ann');

		$this->assertSame(['migrated' => 0, 'delegations' => 0, 'skipped' => 2, 'failed' => 2], $counts);
		$this->assertSame([['Decidiq: the item of a legacy delegation could not be read', ['uuid' => 'd-read-fails', 'error' => 'dav down']]], $this->warnings);
	}//end testDelegationOutcomes()

}//end class
