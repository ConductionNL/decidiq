<?php

/**
 * Unit tests for the HttpStatuses trait: each status constant is the
 * Nextcloud Http constant of the same name.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude infrastructure utility with no feature requirement of its own (the trait it tests carries the same exclusion)
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\HttpStatuses;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class HttpStatusesTest extends TestCase {

	/**
	 * Every STATUS_* constant a controller reads through the trait equals Http's.
	 *
	 * @return void
	 */
	public function testEveryStatusIsNextcloudsOwn(): void {
		$host      = new class {
			use HttpStatuses;
		};
		$constants = (new ReflectionClass($host))->getConstants();
		$this->assertGreaterThanOrEqual(14, count($constants));

		foreach ($constants as $name => $value) {
			$this->assertStringStartsWith('STATUS_', $name);
			$this->assertSame(constant(Http::class . '::' . $name), $value, $name);
		}
	}//end testEveryStatusIsNextcloudsOwn()
}//end class
