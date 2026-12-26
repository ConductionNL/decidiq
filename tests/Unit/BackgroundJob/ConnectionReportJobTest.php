<?php

/**
 * ConnectionReportJob unit tests.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-10-07-adopt-connection-registry/specs/admin-settings/spec.md#requirement-req-adm-conn-002-decidiq-reports-which-signing-and-translation-services-answer
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\BackgroundJob;

use OCA\Decidiq\BackgroundJob\ConnectionReportJob;
use OCA\Decidiq\Service\ConnectionReportService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Unit tests for ConnectionReportJob.
 */
#[CoversClass(\OCA\Decidiq\BackgroundJob\ConnectionReportJob::class)]
class ConnectionReportJobTest extends TestCase {

	/**
	 * The job reports once per run, and runs once a day.
	 *
	 * A shorter interval would write a row on integriq far more often than a
	 * binding can change.
	 *
	 * @return void
	 */
	public function testTheJobReportsOncePerRunOnADailyInterval(): void {
		$reporter = $this->createMock(type: ConnectionReportService::class);
		$reporter->expects($this->once())->method('reportBindings');

		$job = new ConnectionReportJob(
			time: $this->createMock(type: ITimeFactory::class),
			reporter: $reporter,
		);

		$run = new ReflectionMethod($job, 'run');
		$run->invoke($job, null);

		$interval = new ReflectionProperty($job, 'interval');
		$this->assertSame(expected: 86400, actual: $interval->getValue($job));
	}//end testTheJobReportsOncePerRunOnADailyInterval()

	/**
	 * The job is registered in appinfo/info.xml, or Nextcloud never schedules it.
	 *
	 * @return void
	 */
	public function testTheJobIsRegisteredInInfoXml(): void {
		// Deliberately file_get_contents() + simplexml_load_string() rather than
		// simplexml_load_file(). Under the Nextcloud bootstrap lib/base.php calls
		// libxml_set_external_entity_loader() with a loader returning null, and
		// that resolver also handles the primary document, so load_file() returns
		// false for a well-formed info.xml. Parsing a string never touches it.
		$infoXml = simplexml_load_string(
			(string)file_get_contents(dirname(__DIR__, 3) . '/appinfo/info.xml')
		);
		$this->assertNotFalse(condition: $infoXml);

		$jobs = array_map('strval', $infoXml->xpath('/info/background-jobs/job'));
		$this->assertContains(needle: ConnectionReportJob::class, haystack: $jobs);
	}//end testTheJobIsRegisteredInInfoXml()
}//end class
