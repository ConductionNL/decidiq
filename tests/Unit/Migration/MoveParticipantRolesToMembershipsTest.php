<?php

/**
 * Tests for the repair step that moves participant roles to memberships.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Migration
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

namespace OCA\Decidiq\Tests\Unit\Migration;

use OCA\Decidiq\Migration\MoveParticipantRolesToMemberships;
use OCA\Decidiq\Service\ParticipantRolesToMemberships;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The step reports the counts, and an unavailable register is a warning.
 */
#[CoversClass(MoveParticipantRolesToMemberships::class)]
class MoveParticipantRolesToMembershipsTest extends TestCase {

	/**
	 * The counts are reported as one info line.
	 *
	 * @return void
	 */
	public function testReportsTheCounts(): void {
		$migration = $this->createMock(ParticipantRolesToMemberships::class);
		$migration->method('run')->willReturn(['updated' => 2, 'created' => 3, 'unmatched' => 1]);
		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())->method('info')->with(
			'Body roles moved to memberships: 2 updated, 3 created, 1 participants without a matching person.'
		);
		$output->expects(self::never())->method('warning');

		$step = new MoveParticipantRolesToMemberships(migration: $migration, logger: $this->createMock(LoggerInterface::class));
		$step->run($output);

		self::assertSame('Move Decidiq body roles from participants to memberships', $step->getName());
	}//end testReportsTheCounts()

	/**
	 * A failure is logged and reported as a warning, and never thrown.
	 *
	 * @return void
	 */
	public function testAFailureIsAWarning(): void {
		$migration = $this->createMock(ParticipantRolesToMemberships::class);
		$migration->method('run')->willThrowException(new RuntimeException('register missing'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning');
		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())->method('warning')->with('Moving participant roles to memberships skipped: register missing');

		(new MoveParticipantRolesToMemberships(migration: $migration, logger: $logger))->run($output);
	}//end testAFailureIsAWarning()
}//end class
