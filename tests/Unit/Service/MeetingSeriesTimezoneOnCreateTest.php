<?php

/**
 * A new series stores its timezone: the body's, else the creator's.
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

use OCA\Decidiq\Service\AuditLogService;
use OCA\Decidiq\Service\MeetingSeriesService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Series creation settles the timezone on the template and every instance.
 *
 * @spec openspec/specs/meeting-series/spec.md#scenario-the-timezone-comes-from-the-body-then-from-the-creator
 */
final class MeetingSeriesTimezoneOnCreateTest extends TestCase {

	/**
	 * Stored objects by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $objects = [];

	/**
	 * Objects created without a uuid, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $created = [];

	/**
	 * A body without a timezone: the series takes the creator's, and keeps 11:00 local after 28 March.
	 *
	 * @return void
	 */
	public function testABodyWithoutATimezoneStoresTheCreatorsOnTheSeries(): void {
		$this->objects = [
			'tpl' => ['id' => 'tpl', 'title' => 'Bestuur', 'governanceBody' => 'body-1', 'scheduledDate' => '2027-03-22T11:00:00+01:00', 'lifecycle' => 'scheduled'],
			'body-1' => ['id' => 'body-1', 'name' => 'Bestuur'],
		];

		$result = $this->service(userTimezone: 'Europe/Amsterdam')->generateSeries('tpl', ['frequency' => 'weekly', 'interval' => 1, 'until' => '2027-04-05'], 'anna');

		$this->assertTrue($result['success']);
		$this->assertSame('Europe/Amsterdam', $this->objects['tpl']['timezone']);
		$this->assertSame(['2027-03-29T11:00:00+02:00', '2027-04-05T11:00:00+02:00'], array_column($this->created, 'scheduledDate'));
		$this->assertSame(['Europe/Amsterdam', 'Europe/Amsterdam'], array_column($this->created, 'timezone'));
	}//end testABodyWithoutATimezoneStoresTheCreatorsOnTheSeries()

	/**
	 * The body's timezone wins over the creator's.
	 *
	 * @return void
	 */
	public function testTheBodysTimezoneWinsOverTheCreators(): void {
		$this->objects = [
			'tpl' => ['id' => 'tpl', 'title' => 'Eilandsraad', 'governanceBody' => 'body-1', 'scheduledDate' => '2027-03-22T11:00:00-04:00', 'lifecycle' => 'scheduled'],
			'body-1' => ['id' => 'body-1', 'name' => 'Eilandsraad', 'timezone' => 'America/Curacao'],
		];

		$this->service(userTimezone: 'Europe/Amsterdam')->generateSeries('tpl', ['frequency' => 'weekly', 'interval' => 1, 'until' => '2027-03-29'], 'anna');

		$this->assertSame('America/Curacao', $this->objects['tpl']['timezone']);
		$this->assertSame(['2027-03-29T11:00:00-04:00'], array_column($this->created, 'scheduledDate'));
	}//end testTheBodysTimezoneWinsOverTheCreators()

	/**
	 * Without any usable timezone the template stays as it was, without a timezone key.
	 *
	 * @return void
	 */
	public function testNoUsableTimezoneLeavesTheTemplateWithoutOne(): void {
		$this->objects = [
			'tpl' => ['id' => 'tpl', 'title' => 'Bestuur', 'scheduledDate' => '2027-03-22T11:00:00+01:00', 'lifecycle' => 'scheduled'],
		];

		$this->service(userTimezone: '')->generateSeries('tpl', ['frequency' => 'weekly', 'interval' => 1, 'until' => '2027-03-29'], 'anna');

		$this->assertArrayNotHasKey('timezone', $this->objects['tpl']);
	}//end testNoUsableTimezoneLeavesTheTemplateWithoutOne()

	/**
	 * The service over an in-memory object store and a user timezone.
	 *
	 * @param string $userTimezone The creator's Nextcloud timezone
	 *
	 * @return MeetingSeriesService
	 */
	private function service(string $userTimezone): MeetingSeriesService {
		$objectService = $this->createStub(ObjectServiceInterface::class);
		$objectService->method('find')->willReturnCallback(
			fn (int|string $id, ?ObjectFindOptions $options = null): ?ObjectEntity => isset($this->objects[(string)$id]) ? $this->entity(row: $this->objects[(string)$id]) : null
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$uuid = $options->uuid;
				if ($uuid === null) {
					$uuid = 'gen-' . (count($this->created) + 1);
					$this->created[] = array_merge(['id' => $uuid], $object);
				}

				$this->objects[$uuid] = array_merge(['id' => $uuid], $object);
				return $this->entity(row: $this->objects[$uuid]);
			}
		);
		$objectService->method('findAll')->willReturn([]);

		$config = $this->createStub(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			static fn (string $user, string $app, string $key, mixed $default = ''): string => ($user === 'anna' && $app === 'core' && $key === 'timezone') ? $userTimezone : (string)$default
		);

		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $id === IConfig::class ? $config : $objectService);

		$auditLog = $this->createStub(AuditLogService::class);
		$auditLog->method('append')->willReturn(['success' => true, 'entry' => [], 'message' => 'ok']);

		return new MeetingSeriesService($container, $this->createStub(LoggerInterface::class), $auditLog);
	}//end service()

	/**
	 * An entity answering a row.
	 *
	 * @param array<string, mixed> $row The stored row
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $row): ObjectEntity {
		$entity = $this->createStub(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($row);
		$entity->method('getObject')->willReturn($row);
		return $entity;
	}//end entity()
}//end class
