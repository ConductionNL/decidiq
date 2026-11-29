<?php

/**
 * Unit tests for SyncConflictService: recording a field changed on both sides
 * and resolving it locally, externally or merged.
 *
 * @spec openspec/changes/notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTime;
use OCA\Decidiq\Exception\SyncConflictRefusedException;
use OCA\Decidiq\Service\SyncConflictService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */
class SyncConflictServiceTest extends TestCase {

	private const NOW = '2026-11-03T10:45:00+01:00';

	/**
	 * In-memory objects per schema, keyed by uuid.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private array $store = [];

	/**
	 * Every save: [schema, uuid, object, rbac].
	 *
	 * @var array<int, array{0: string, 1: ?string, 2: array<string, mixed>, 3: bool}>
	 */
	private array $saves = [];

	private int $counter = 0;

	protected function setUp(): void {
		$this->store = [
			'meeting' => [
				'm-1' => ['title' => 'Commissie Ruimte', 'location' => 'Raadszaal'],
			],
			'external-identifier' => [
				'b-1' => ['localObjectType' => 'meeting', 'localObjectId' => 'm-1', 'provider' => 'notubiz', 'externalId' => 'nb-4411', 'lastSyncedAt' => '2026-11-03T10:00:00+01:00'],
				'b-gone' => ['localObjectType' => 'meeting', 'localObjectId' => 'm-404', 'provider' => 'notubiz', 'externalId' => 'nb-1'],
			],
			'sync-conflict' => [],
		];
		$this->saves = [];
		$this->counter = 0;
	}//end setUp()

	public function testARecordedConflictKeepsBothValuesAndIsOpen(): void {
		$result = $this->service()->record(report: [
			'externalIdentifier' => 'b-1',
			'field'              => 'location',
			'externalValue'      => 'Burgerzaal',
			'externalChangedBy'  => 'Griffie',
			'externalChangedAt'  => '2026-11-03T10:30:00+01:00',
			'localChangedBy'     => 'fatima',
		]);

		self::assertTrue($result['created']);
		$conflict = $result['conflict'];
		self::assertSame('open', $conflict['status']);
		self::assertSame('location', $conflict['field']);
		self::assertSame('Raadszaal', $conflict['localValue']);
		self::assertSame('Burgerzaal', $conflict['externalValue']);
		self::assertSame('Griffie', $conflict['externalChangedBy']);
		self::assertSame('fatima', $conflict['localChangedBy']);
		self::assertSame('meeting', $conflict['localObjectType']);
		self::assertSame('m-1', $conflict['localObjectId']);
		self::assertSame('notubiz', $conflict['provider']);
		self::assertSame(self::NOW, $conflict['detectedAt']);
		self::assertCount(1, $this->store['sync-conflict']);
		self::assertFalse($this->saves[0][3], 'conflicts are written in system context');
	}//end testARecordedConflictKeepsBothValuesAndIsOpen()

	public function testAReportForTheSameOpenFieldUpdatesThatConflict(): void {
		$service = $this->service();
		$first = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Burgerzaal']);
		$second = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Trouwzaal']);

		self::assertFalse($second['created']);
		self::assertSame($first['conflict']['id'], $second['conflict']['id']);
		self::assertSame('Trouwzaal', $second['conflict']['externalValue']);
		self::assertSame(self::NOW, $second['conflict']['detectedAt']);
		self::assertCount(1, $this->store['sync-conflict']);
	}//end testAReportForTheSameOpenFieldUpdatesThatConflict()

	public function testAResolvedConflictDoesNotAbsorbANewReport(): void {
		$service = $this->service();
		$first = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Burgerzaal']);
		$service->resolve(id: $first['conflict']['id'], resolution: 'local');
		$second = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Trouwzaal']);

		self::assertTrue($second['created']);
		self::assertCount(2, $this->store['sync-conflict']);
	}//end testAResolvedConflictDoesNotAbsorbANewReport()

	public function testAReportForAnUnknownBindingIsRefused(): void {
		$this->assertRefused(404, fn () => $this->service()->record(report: ['externalIdentifier' => 'b-none', 'field' => 'location']));
	}//end testAReportForAnUnknownBindingIsRefused()

	public function testAReportForABindingWhoseObjectIsGoneIsRefused(): void {
		$this->assertRefused(404, fn () => $this->service()->record(report: ['externalIdentifier' => 'b-gone', 'field' => 'location']));
	}//end testAReportForABindingWhoseObjectIsGoneIsRefused()

	public function testAReportWithoutBindingOrWithABadFieldIsRefused(): void {
		$this->assertRefused(400, fn () => $this->service()->record(report: ['field' => 'location']));
		$this->assertRefused(400, fn () => $this->service()->record(report: ['externalIdentifier' => 'b-1', 'field' => 'a.b']));
		$this->assertRefused(400, fn () => $this->service()->record(report: ['externalIdentifier' => 'b-1', 'field' => 'id']));
		$this->assertRefused(400, fn () => $this->service()->record(report: ['externalIdentifier' => 'b-1']));
	}//end testAReportWithoutBindingOrWithABadFieldIsRefused()

	public function testOnlyTheSecretariatOrAnAdminHandlesConflicts(): void {
		$this->assertRefused(401, fn () => $this->service(uid: null)->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location']));
		$this->assertRefused(403, fn () => $this->service(uid: 'member')->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location']));
		$this->assertRefused(403, fn () => $this->service(uid: 'member')->resolve(id: 'c-1', resolution: 'local'));

		$result = $this->service(uid: 'admin')->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'X']);
		self::assertTrue($result['created']);
	}//end testOnlyTheSecretariatOrAnAdminHandlesConflicts()

	public function testTakingTheExternalValueWritesItAsTheCaller(): void {
		$service = $this->service();
		$id = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Burgerzaal'])['conflict']['id'];
		$this->saves = [];

		$resolved = $service->resolve(id: $id, resolution: 'external', note: 'Griffie leidend');

		self::assertSame('Burgerzaal', $this->store['meeting']['m-1']['location']);
		self::assertSame('Commissie Ruimte', $this->store['meeting']['m-1']['title'], 'other fields are kept');
		self::assertSame(['meeting', 'm-1'], [$this->saves[0][0], $this->saves[0][1]]);
		self::assertTrue($this->saves[0][3], 'the object is written as the caller');
		self::assertSame('resolved-external', $resolved['status']);
		self::assertSame('clerk', $resolved['resolvedBy']);
		self::assertSame(self::NOW, $resolved['resolvedAt']);
		self::assertSame('Griffie leidend', $resolved['resolution']);
		self::assertSame(self::NOW, $this->store['external-identifier']['b-1']['lastSyncedAt']);
	}//end testTakingTheExternalValueWritesItAsTheCaller()

	public function testKeepingTheLocalValueLeavesTheObjectAlone(): void {
		$service = $this->service();
		$id = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Burgerzaal'])['conflict']['id'];
		$this->saves = [];

		$resolved = $service->resolve(id: $id, resolution: 'local');

		self::assertSame('Raadszaal', $this->store['meeting']['m-1']['location']);
		self::assertSame([], array_filter($this->saves, static fn (array $s): bool => $s[0] === 'meeting'));
		self::assertSame('resolved-local', $resolved['status']);
		self::assertNull($resolved['resolution']);
		self::assertSame(self::NOW, $this->store['external-identifier']['b-1']['lastSyncedAt']);
	}//end testKeepingTheLocalValueLeavesTheObjectAlone()

	public function testAMergedValueIsWrittenAndRequired(): void {
		$service = $this->service();
		$id = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Burgerzaal'])['conflict']['id'];

		$this->assertRefused(400, fn () => $service->resolve(id: $id, resolution: 'merged'));
		$this->assertRefused(400, fn () => $service->resolve(id: $id, resolution: 'merged', mergedValue: ''));
		self::assertSame('open', $this->store['sync-conflict'][$id]['status'], 'a refused merge leaves it open');

		$resolved = $service->resolve(id: $id, resolution: 'merged', mergedValue: 'Raadszaal (Burgerzaal bij drukte)');
		self::assertSame('Raadszaal (Burgerzaal bij drukte)', $this->store['meeting']['m-1']['location']);
		self::assertSame('resolved-merged', $resolved['status']);
	}//end testAMergedValueIsWrittenAndRequired()

	public function testAResolvedConflictCannotBeResolvedAgain(): void {
		$service = $this->service();
		$id = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Burgerzaal'])['conflict']['id'];
		$service->resolve(id: $id, resolution: 'local');

		$this->assertRefused(409, fn () => $service->resolve(id: $id, resolution: 'external'));
		self::assertSame('Raadszaal', $this->store['meeting']['m-1']['location']);
	}//end testAResolvedConflictCannotBeResolvedAgain()

	public function testAnUnknownConflictOrResolutionIsRefused(): void {
		$this->assertRefused(404, fn () => $this->service()->resolve(id: 'c-none', resolution: 'local'));
		$this->assertRefused(400, fn () => $this->service()->resolve(id: 'c-none', resolution: 'both'));
	}//end testAnUnknownConflictOrResolutionIsRefused()

	public function testAnObjectSaveTheCallerMayNotMakeIsRefused(): void {
		$service = $this->service(failObjectWrites: true);
		$id = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Burgerzaal'])['conflict']['id'];

		$this->assertRefused(403, fn () => $service->resolve(id: $id, resolution: 'external'));
		self::assertSame('open', $this->store['sync-conflict'][$id]['status']);
	}//end testAnObjectSaveTheCallerMayNotMakeIsRefused()

	/**
	 * Assert the callable throws a refusal with this status.
	 *
	 * @param int      $status The expected HTTP status
	 * @param callable $call   The call
	 *
	 * @return void
	 */
	private function assertRefused(int $status, callable $call): void {
		try {
			$call();
		} catch (SyncConflictRefusedException $e) {
			self::assertSame($status, $e->getStatus(), $e->getMessage());
			return;
		}

		self::fail('Expected a refusal with status ' . $status);
	}//end assertRefused()

	/**
	 * The service over the in-memory store.
	 *
	 * @param string|null $uid              The signed-in user ('clerk' is in the secretariat, 'admin' an admin)
	 * @param bool        $failObjectWrites Whether a save as the caller throws
	 *
	 * @return SyncConflictService
	 */
	private function service(?string $uid='clerk', bool $failObjectWrites=false): SyncConflictService {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options=null): ?ObjectEntity {
				$row = ($this->store[(string)$options?->schema][(string)$id] ?? null);
				if ($row === null) {
					return null;
				}

				return $this->entity(data: ['id' => (string)$id, '@self' => []] + $row, uuid: (string)$id);
			}
		);
		$objects->method('findAll')->willReturnCallback(
			function (array $config=[]): array {
				$filters = $config['filters'];
				$rows = [];
				foreach (($this->store[$filters['schema']] ?? []) as $id => $row) {
					$rows[] = ['id' => $id] + $row;
				}

				return ['results' => $rows];
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options, bool $_rbac=true) use ($failObjectWrites): ObjectEntity {
				$schema = (string)$options->target->schema;
				if ($failObjectWrites === true && $_rbac === true) {
					throw new \RuntimeException('Not allowed');
				}

				$uuid = $options->uuid ?? ('c-' . (++$this->counter));
				$this->saves[] = [$schema, $options->uuid, $object, $_rbac];
				$this->store[$schema][$uuid] = $object;
				return $this->entity(data: ['id' => $uuid, '@self' => []] + $object, uuid: $uuid);
			}
		);

		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $u): bool => $u === 'admin');
		$groups->method('isInGroup')->willReturnCallback(
			static fn (string $u, string $g): bool => $u === 'clerk' && $g === 'decidiq-secretariat'
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(static fn () => new DateTime(self::NOW));

		return new SyncConflictService(objectService: $objects, userSession: $session, groupManager: $groups, timeFactory: $time);
	}//end service()

	/**
	 * An entity mock serialising to the data.
	 *
	 * @param array<string, mixed> $data The serialised object
	 * @param string               $uuid The uuid
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data, string $uuid): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		$entity->method('getUuid')->willReturn($uuid);
		return $entity;
	}//end entity()
}//end class
