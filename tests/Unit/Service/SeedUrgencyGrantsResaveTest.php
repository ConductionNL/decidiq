<?php

/**
 * Unit test for the failing re-save in SeedUrgencyGrants.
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

use OCA\Decidiq\Service\SeedUrgencyGrants;
use OCA\Decidiq\Service\UrgencyWriteGrant;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A decision that cannot be saved again is logged; the import result stands and the grant is revoked.
 */
#[CoversClass(\OCA\Decidiq\Service\SeedUrgencyGrants::class)]
class SeedUrgencyGrantsResaveTest extends TestCase {

	/**
	 * A failing re-save is logged and does not fail the import.
	 *
	 * @return void
	 */
	public function testFailingResaveIsLogged(): void {
		$grant = $this->createMock(UrgencyWriteGrant::class);
		$grant->expects(self::once())->method('grant')->with('d-1');
		$grant->expects(self::once())->method('revoke')->with('d-1');
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects(self::once())->method('patchObject')->willThrowException(new \RuntimeException('validation'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'Decidiq: a seeded urgent decision could not be saved again after the import',
			['decision' => 'd-1', 'error' => 'validation']
		);
		$descriptor = ['x-openregister' => ['seedData' => ['objects' => ['decision' => [['id' => 'd-1', 'isUrgent' => true]]]]]];

		$result = (new SeedUrgencyGrants(grant: $grant, objectService: $objects, logger: $logger))->during(
			descriptor: $descriptor,
			import: static fn (): string => 'imported'
		);

		$this->assertSame('imported', $result);
	}//end testFailingResaveIsLogged()

}//end class
