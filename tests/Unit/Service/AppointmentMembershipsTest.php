<?php

/**
 * Unit tests for AppointmentMemberships: a failing save never breaks the
 * enactment, and is logged.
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

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AppointmentMemberships;
use OCA\Decidiq\Service\DecisionContextResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Materialising memberships is fail-soft.
 */
#[CoversClass(\OCA\Decidiq\Service\AppointmentMemberships::class)]
#[UsesClass(\OCA\Decidiq\Service\AppointmentPositionHolds::class)]
#[UsesClass(\OCA\Decidiq\Service\DecisionContextResolver::class)]
class AppointmentMembershipsTest extends TestCase {

	/**
	 * A membership that cannot be saved is logged, and the decision is not touched.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsLoggedNotThrown(): void {
		$objects = $this->createMock(type: ObjectServiceInterface::class);
		$objects->expects($this->once())->method('saveObject')->with(
			['role' => 'wethouder', 'startDate' => '2026-12-01', 'governanceBody' => 'body-college', 'person' => 'p-1']
		)->willThrowException(new \RuntimeException('validation failed'));
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Decidiq: decision enacted but appointment Membership materialization failed',
			['id' => 'dec-1', 'exception' => 'validation failed']
		);

		$memberships = new AppointmentMemberships(objectService: $objects, logger: $logger, contextResolver: new DecisionContextResolver(logger: $logger));
		$memberships->materialize(
			decision: [
				'candidates'  => [['person' => 'p-1']],
				'targetRole'  => 'wethouder',
				'targetBody'  => 'body-college',
				'enactedAt'   => '2026-12-01',
			],
			decisionId: 'dec-1'
		);
	}//end testAFailingSaveIsLoggedNotThrown()
}//end class
