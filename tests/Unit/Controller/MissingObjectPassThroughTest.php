<?php

/**
 * MissingObjectPassThrough rethrows only an unknown OpenRegister object.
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
 * @spec exclude infrastructure utility with no feature requirement of its own
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\MissingObjectPassThrough;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * The catch-all helper of the controllers.
 */
#[CoversTrait(\OCA\Decidiq\Controller\MissingObjectPassThrough::class)]
class MissingObjectPassThroughTest extends TestCase {

	/**
	 * A host that exposes the trait's private method.
	 *
	 * @return object
	 */
	private function host(): object {
		return new class {
			use MissingObjectPassThrough;

			/**
			 * Call the trait.
			 *
			 * @param Throwable $e The exception.
			 *
			 * @return void
			 */
			public function pass(Throwable $e): void {
				$this->passMissingObject(e: $e);
			}
		};
	}//end host()

	/**
	 * An unknown OpenRegister object is rethrown unchanged.
	 *
	 * @return void
	 */
	public function testAnUnknownObjectIsRethrown(): void {
		$missing = new DoesNotExistException('No such object');

		try {
			$this->host()->pass($missing);
			self::fail('The unknown object was swallowed');
		} catch (DoesNotExistException $e) {
			self::assertSame($missing, $e);
		}
	}//end testAnUnknownObjectIsRethrown()

	/**
	 * Any other exception is left to the catch-all.
	 *
	 * @return void
	 */
	public function testAnyOtherExceptionIsLeftToTheCatchAll(): void {
		$this->host()->pass(new RuntimeException('Broken'));
		self::assertTrue(true);
	}//end testAnyOtherExceptionIsLeftToTheCatchAll()
}//end class
