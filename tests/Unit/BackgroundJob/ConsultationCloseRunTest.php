<?php

/**
 * Unit tests for ConsultationCloseRun: one auto-close sweep's services,
 * clock and counters.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/citizen-participation/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\BackgroundJob;

use OCA\Decidiq\BackgroundJob\ConsultationCloseRun;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ConsultationCloseRunTest extends TestCase {

	/**
	 * A run starts at zero closed and zero errors, carries its services and clock, and counts up.
	 *
	 * @return void
	 */
	public function testARunCarriesItsServicesAndCounts(): void {
		$objects   = new stdClass();
		$lifecycle = new stdClass();
		$run       = new ConsultationCloseRun(objectService: $objects, lifecycleService: $lifecycle, now: 1797685000);

		$this->assertSame([0, 0], [$run->closed, $run->errors]);
		$this->assertSame($objects, $run->objectService);
		$this->assertSame($lifecycle, $run->lifecycleService);
		$this->assertSame(1797685000, $run->now);

		$run->closed++;
		$run->closed++;
		$run->errors++;
		$this->assertSame([2, 1], [$run->closed, $run->errors]);
	}//end testARunCarriesItsServicesAndCounts()
}//end class
