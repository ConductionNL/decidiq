<?php

/**
 * RegulatorExportService paths the main test leaves out: the minutes
 * scope, translated messages, and the download and listing failures.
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
 * @spec openspec/changes/archive/2026-06-12-board-meeting-resolutions/tasks.md#task-6.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AuditLogService;
use OCA\Decidiq\Service\RegulatorExportService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Decidiq\Service\RegulatorExportService::class)]
#[UsesClass(\OCA\Decidiq\Service\RegulatorExportRenderer::class)]
#[UsesClass(\OCA\Decidiq\Service\RowListNormaliser::class)]
#[UsesClass(\OCA\Decidiq\Service\CsvCell::class)]
class RegulatorExportServiceCoverageTest extends TestCase {

	/**
	 * A service over a mocked ObjectService.
	 *
	 * @param ObjectServiceInterface $objects The object service
	 * @param IL10N|null             $l10n    The translator
	 *
	 * @return RegulatorExportService
	 */
	private function service(ObjectServiceInterface $objects, ?IL10N $l10n = null): RegulatorExportService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		return new RegulatorExportService(
			container: $container,
			logger: $this->createMock(LoggerInterface::class),
			auditLogService: $this->createMock(AuditLogService::class),
			l10n: $l10n,
		);
	}//end service()

	/**
	 * The minutes scope exports only minutes of the board's meetings.
	 *
	 * @return void
	 */
	public function testGenerateMinutesFiltersByBoardMeetings(): void {
		$rows = [
			'meeting' => [['id' => 'm-1', 'boardIntegration' => 'b-1']],
			'minutes' => [
				['id' => 'min-1', 'meetingIntegration' => 'm-1', 'title' => 'Kept'],
				['id' => 'min-2', 'meetingIntegration' => 'm-9', 'title' => 'Dropped'],
				['id' => 'min-3', 'title' => 'NoMeeting'],
			],
		];
		$queries = [];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use ($rows, &$queries): array {
				$queries[] = $config;
				return $rows[$config['schema']] ?? [];
			}
		);
		$objects->method('saveObject')->willThrowException(new RuntimeException('read only'));

		$result = $this->service($objects)->generate('b-1', 'minutes', 'csv', 'alice');

		$this->assertTrue($result['success']);
		$this->assertSame(1, $result['export']['recordCount']);
		$this->assertStringContainsString('min-1,m-1', $result['body']);
		$this->assertStringNotContainsString('min-2', $result['body']);
		$this->assertStringNotContainsString('min-3', $result['body']);
		$this->assertSame(['register' => 'decidiq', 'schema' => 'minutes', 'limit' => 5000], $queries[1]);
	}//end testGenerateMinutesFiltersByBoardMeetings()

	/**
	 * With a translator every message goes through it, with its parameters.
	 *
	 * @return void
	 */
	public function testMessagesAreTranslated(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $params = []): string => 'NL:' . vsprintf($text, $params)
		);
		$objects = $this->createMock(ObjectServiceInterface::class);

		$service = $this->service($objects, $l10n);
		$this->assertSame('NL:Unsupported scope: bogus', $service->generate('b-1', 'bogus', 'csv', 'alice')['message']);
		$this->assertSame('NL:Choose an export.', $service->download('', 'alice')['message']);
	}//end testMessagesAreTranslated()

	/**
	 * An empty export id is refused before OpenRegister is asked.
	 *
	 * @return void
	 */
	public function testDownloadRefusesEmptyId(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('find');

		$result = $this->service($objects)->download('', 'alice');

		$this->assertFalse($result['success']);
		$this->assertSame('Choose an export.', $result['message']);
	}//end testDownloadRefusesEmptyId()

	/**
	 * A lookup failure is reported as a load failure.
	 *
	 * @return void
	 */
	public function testDownloadReportsLoadFailure(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willThrowException(new RuntimeException('db down'));

		$result = $this->service($objects)->download('exp-1', 'alice');

		$this->assertFalse($result['success']);
		$this->assertSame('The export could not be loaded.', $result['message']);
	}//end testDownloadReportsLoadFailure()

	/**
	 * A stored record whose regeneration is refused passes the refusal on.
	 *
	 * @return void
	 */
	public function testDownloadPassesOnGenerateRefusal(): void {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn([]);
		$entity->method('getObject')->willReturn(['boardIntegration' => 'b-1', 'scope' => 'bogus', 'format' => 'csv']);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($entity);

		$result = $this->service($objects)->download('exp-1', 'alice');

		$this->assertFalse($result['success']);
		$this->assertSame('Unsupported scope: bogus', $result['message']);
	}//end testDownloadPassesOnGenerateRefusal()

	/**
	 * A listing failure returns an empty, unsuccessful list.
	 *
	 * @return void
	 */
	public function testListExportsReportsFailure(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willThrowException(new RuntimeException('db down'));

		$this->assertSame(
			['success' => false, 'exports' => [], 'count' => 0],
			$this->service($objects)->listExports('b-1')
		);
	}//end testListExportsReportsFailure()

	/**
	 * A listing without OpenRegister returns an empty, unsuccessful list and logs why.
	 *
	 * @return void
	 */
	public function testListExportsReportsFailureWhenObjectServiceIsUnavailable(): void {
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no service'));

		$messages = [];
		$logger   = $this->createMock(type: LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			static function (string $message) use (&$messages): void {
				$messages[] = $message;
			}
		);

		$service = new RegulatorExportService(
			container: $container,
			logger: $logger,
			auditLogService: $this->createMock(type: AuditLogService::class),
		);

		$this->assertSame(
			expected: ['success' => false, 'exports' => [], 'count' => 0],
			actual: $service->listExports('b-1')
		);
		$this->assertContains(needle: 'Decidiq: RegulatorExportService unable to resolve ObjectService', haystack: $messages);
	}//end testListExportsReportsFailureWhenObjectServiceIsUnavailable()
}//end class
