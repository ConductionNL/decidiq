<?php

/**
 * Unit tests for SyncConflictService: recording a field changed on both sides
 * and resolving it locally, externally or merged.
 *
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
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
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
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

	/**
	 * The last generated uuid number.
	 *
	 * @var integer
	 */
	private int $counter = 0;

	/**
	 * A meeting, two bindings and no conflicts.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = [
			'meeting' => [
				'm-1' => ['title' => 'Commissie Ruimte', 'location' => 'Raadszaal'],
			],
			'external-identifier' => [
				'b-1' => [
					'localObjectType' => 'meeting',
					'localObjectId'   => 'm-1',
					'provider'        => 'notubiz',
					'externalId'      => 'nb-4411',
					'lastSyncedAt'    => '2026-11-03T10:00:00+01:00',
				],
				'b-gone' => ['localObjectType' => 'meeting', 'localObjectId' => 'm-404', 'provider' => 'notubiz', 'externalId' => 'nb-1'],
			],
			'sync-conflict' => [],
		];
		$this->saves = [];
		$this->counter = 0;
	}//end setUp()

	/**
	 * A recorded conflict keeps both values and is open.
	 *
	 * @return void
	 */
	public function testARecordedConflictKeepsBothValuesAndIsOpen(): void {
		$result = $this->service()->record(report: [
			'externalIdentifier' => 'b-1',
			'field'              => 'location',
			'externalValue'      => 'Burgerzaal',
			'externalChangedBy'  => 'Griffie',
			'externalChangedAt'  => '2026-11-03T10:30:00+01:00',
			'localChangedBy'     => 'fatima',
		]);

		self::assertTrue(condition: $result['created']);
		$conflict = $result['conflict'];
		self::assertSame(expected: 'open', actual: $conflict['status']);
		self::assertSame(expected: 'location', actual: $conflict['field']);
		self::assertSame(expected: 'Raadszaal', actual: $conflict['localValue']);
		self::assertSame(expected: 'Burgerzaal', actual: $conflict['externalValue']);
		self::assertSame(expected: 'Griffie', actual: $conflict['externalChangedBy']);
		self::assertSame(expected: 'fatima', actual: $conflict['localChangedBy']);
		self::assertSame(expected: 'meeting', actual: $conflict['localObjectType']);
		self::assertSame(expected: 'm-1', actual: $conflict['localObjectId']);
		self::assertSame(expected: 'notubiz', actual: $conflict['provider']);
		self::assertSame(expected: self::NOW, actual: $conflict['detectedAt']);
		self::assertCount(expectedCount: 1, haystack: $this->store['sync-conflict']);
		self::assertFalse(condition: $this->saves[0][3], message: 'conflicts are written in system context');
	}//end testARecordedConflictKeepsBothValuesAndIsOpen()

	/**
	 * A report for the same open field updates that conflict.
	 *
	 * @return void
	 */
	public function testAReportForTheSameOpenFieldUpdatesThatConflict(): void {
		$service = $this->service();
		$first = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Burgerzaal']);
		$second = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Trouwzaal']);

		self::assertFalse(condition: $second['created']);
		self::assertSame(expected: $first['conflict']['id'], actual: $second['conflict']['id']);
		self::assertSame(expected: 'Trouwzaal', actual: $second['conflict']['externalValue']);
		self::assertSame(expected: self::NOW, actual: $second['conflict']['detectedAt']);
		self::assertCount(expectedCount: 1, haystack: $this->store['sync-conflict']);
	}//end testAReportForTheSameOpenFieldUpdatesThatConflict()

	/**
	 * A resolved conflict does not absorb a new report.
	 *
	 * @return void
	 */
	public function testAResolvedConflictDoesNotAbsorbANewReport(): void {
		$service = $this->service();
		$first = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Burgerzaal']);
		$service->resolve(id: $first['conflict']['id'], resolution: 'local');
		$second = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Trouwzaal']);

		self::assertTrue(condition: $second['created']);
		self::assertCount(expectedCount: 2, haystack: $this->store['sync-conflict']);
	}//end testAResolvedConflictDoesNotAbsorbANewReport()

	/**
	 * A report for an unknown binding is refused.
	 *
	 * @return void
	 */
	public function testAReportForAnUnknownBindingIsRefused(): void {
		$this->assertRefused(status: 404, call: fn () => $this->service()->record(report: ['externalIdentifier' => 'b-none', 'field' => 'location']));
	}//end testAReportForAnUnknownBindingIsRefused()

	/**
	 * A binding that cannot be read counts as unknown, and nothing is written.
	 *
	 * @return void
	 */
	public function testAReportForAnUnreadableBindingIsRefused(): void {
		$this->assertRefused(status: 404, call: fn () => $this->service()->record(report: ['externalIdentifier' => 'b-broken', 'field' => 'location']));
		self::assertSame(expected: [], actual: $this->saves);
	}//end testAReportForAnUnreadableBindingIsRefused()

	/**
	 * A report for a binding whose object is gone is refused.
	 *
	 * @return void
	 */
	public function testAReportForABindingWhoseObjectIsGoneIsRefused(): void {
		$this->assertRefused(status: 404, call: fn () => $this->service()->record(report: ['externalIdentifier' => 'b-gone', 'field' => 'location']));
	}//end testAReportForABindingWhoseObjectIsGoneIsRefused()

	/**
	 * A report without binding or with a bad field is refused.
	 *
	 * @return void
	 */
	public function testAReportWithoutBindingOrWithABadFieldIsRefused(): void {
		$this->assertRefused(status: 400, call: fn () => $this->service()->record(report: ['field' => 'location']));
		$this->assertRefused(status: 400, call: fn () => $this->service()->record(report: ['externalIdentifier' => 'b-1', 'field' => 'a.b']));
		$this->assertRefused(status: 400, call: fn () => $this->service()->record(report: ['externalIdentifier' => 'b-1', 'field' => 'id']));
		$this->assertRefused(status: 400, call: fn () => $this->service()->record(report: ['externalIdentifier' => 'b-1']));
	}//end testAReportWithoutBindingOrWithABadFieldIsRefused()

	/**
	 * Only the secretariat or an admin handles conflicts.
	 *
	 * @return void
	 */
	public function testOnlyTheSecretariatOrAnAdminHandlesConflicts(): void {
		$this->assertRefused(status: 401, call: fn () => $this->service(uid: null)->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location']));
		$report = ['externalIdentifier' => 'b-1', 'field' => 'location'];
		$this->assertRefused(status: 403, call: fn () => $this->service(uid: 'member')->record(report: $report));
		$this->assertRefused(status: 403, call: fn () => $this->service(uid: 'member')->resolve(id: 'c-1', resolution: 'local'));

		$result = $this->service(uid: 'admin')->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'X']);
		self::assertTrue(condition: $result['created']);
	}//end testOnlyTheSecretariatOrAnAdminHandlesConflicts()

	/**
	 * Taking the external value writes it as the caller.
	 *
	 * @return void
	 */
	public function testTakingTheExternalValueWritesItAsTheCaller(): void {
		$service = $this->service();
		$id = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Burgerzaal'])['conflict']['id'];
		$this->saves = [];

		$resolved = $service->resolve(id: $id, resolution: 'external', note: 'Griffie leidend');

		self::assertSame(expected: 'Burgerzaal', actual: $this->store['meeting']['m-1']['location']);
		self::assertSame(expected: 'Commissie Ruimte', actual: $this->store['meeting']['m-1']['title'], message: 'other fields are kept');
		self::assertSame(expected: ['meeting', 'm-1'], actual: [$this->saves[0][0], $this->saves[0][1]]);
		self::assertTrue(condition: $this->saves[0][3], message: 'the object is written as the caller');
		self::assertSame(expected: 'resolved-external', actual: $resolved['status']);
		self::assertSame(expected: 'clerk', actual: $resolved['resolvedBy']);
		self::assertSame(expected: self::NOW, actual: $resolved['resolvedAt']);
		self::assertSame(expected: 'Griffie leidend', actual: $resolved['resolution']);
		self::assertSame(expected: self::NOW, actual: $this->store['external-identifier']['b-1']['lastSyncedAt']);
	}//end testTakingTheExternalValueWritesItAsTheCaller()

	/**
	 * Keeping the local value leaves the object alone.
	 *
	 * @return void
	 */
	public function testKeepingTheLocalValueLeavesTheObjectAlone(): void {
		$service = $this->service();
		$id = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Burgerzaal'])['conflict']['id'];
		$this->saves = [];

		$resolved = $service->resolve(id: $id, resolution: 'local');

		self::assertSame(expected: 'Raadszaal', actual: $this->store['meeting']['m-1']['location']);
		self::assertSame(expected: [], actual: array_filter($this->saves, static fn (array $s): bool => $s[0] === 'meeting'));
		self::assertSame(expected: 'resolved-local', actual: $resolved['status']);
		self::assertNull(actual: $resolved['resolution']);
		self::assertSame(expected: self::NOW, actual: $this->store['external-identifier']['b-1']['lastSyncedAt']);
	}//end testKeepingTheLocalValueLeavesTheObjectAlone()

	/**
	 * A merged value is written and required.
	 *
	 * @return void
	 */
	public function testAMergedValueIsWrittenAndRequired(): void {
		$service = $this->service();
		$id = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Burgerzaal'])['conflict']['id'];

		$this->assertRefused(status: 400, call: fn () => $service->resolve(id: $id, resolution: 'merged'));
		$this->assertRefused(status: 400, call: fn () => $service->resolve(id: $id, resolution: 'merged', mergedValue: ''));
		self::assertSame(expected: 'open', actual: $this->store['sync-conflict'][$id]['status'], message: 'a refused merge leaves it open');

		$resolved = $service->resolve(id: $id, resolution: 'merged', mergedValue: 'Raadszaal (Burgerzaal bij drukte)');
		self::assertSame(expected: 'Raadszaal (Burgerzaal bij drukte)', actual: $this->store['meeting']['m-1']['location']);
		self::assertSame(expected: 'resolved-merged', actual: $resolved['status']);
	}//end testAMergedValueIsWrittenAndRequired()

	/**
	 * A resolved conflict cannot be resolved again.
	 *
	 * @return void
	 */
	public function testAResolvedConflictCannotBeResolvedAgain(): void {
		$service = $this->service();
		$id = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Burgerzaal'])['conflict']['id'];
		$service->resolve(id: $id, resolution: 'local');

		$this->assertRefused(status: 409, call: fn () => $service->resolve(id: $id, resolution: 'external'));
		self::assertSame(expected: 'Raadszaal', actual: $this->store['meeting']['m-1']['location']);
	}//end testAResolvedConflictCannotBeResolvedAgain()

	/**
	 * An unknown conflict or resolution is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownConflictOrResolutionIsRefused(): void {
		$this->assertRefused(status: 404, call: fn () => $this->service()->resolve(id: 'c-none', resolution: 'local'));
		$this->assertRefused(status: 400, call: fn () => $this->service()->resolve(id: 'c-none', resolution: 'both'));
	}//end testAnUnknownConflictOrResolutionIsRefused()

	/**
	 * An object save the caller may not make is refused.
	 *
	 * @return void
	 */
	public function testAnObjectSaveTheCallerMayNotMakeIsRefused(): void {
		$service = $this->service(failObjectWrites: true);
		$id = $service->record(report: ['externalIdentifier' => 'b-1', 'field' => 'location', 'externalValue' => 'Burgerzaal'])['conflict']['id'];

		$this->assertRefused(status: 403, call: fn () => $service->resolve(id: $id, resolution: 'external'));
		self::assertSame(expected: 'open', actual: $this->store['sync-conflict'][$id]['status']);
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
			self::assertSame(expected: $status, actual: $e->getStatus(), message: $e->getMessage());
			return;
		}

		self::fail(message: 'Expected a refusal with status ' . $status);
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
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options=null): ?ObjectEntity {
				if ((string)$id === 'b-broken') {
					throw new \RuntimeException('register offline');
				}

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

		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $u): bool => $u === 'admin');
		$groups->method('isInGroup')->willReturnCallback(
			static fn (string $u, string $g): bool => $u === 'clerk' && $g === 'decidiq-secretariat'
		);
		$time = $this->createMock(originalClassName: ITimeFactory::class);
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
		$entity = $this->createMock(originalClassName: ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		$entity->method('getUuid')->willReturn($uuid);
		return $entity;
	}//end entity()
}//end class
