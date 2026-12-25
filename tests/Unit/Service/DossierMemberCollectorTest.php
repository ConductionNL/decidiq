<?php

/**
 * Tests for DossierMemberCollector: a meeting with nothing recorded.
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

use OCA\Decidiq\Service\DossierMemberCollector;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The gaps of a meeting that has neither minutes nor a close.
 */
#[CoversClass(\OCA\Decidiq\Service\DossierMemberCollector::class)]
class DossierMemberCollectorTest extends TestCase {

	/**
	 * An open meeting without anything recorded names both gaps and holds no members.
	 *
	 * @return void
	 */
	public function testAnOpenEmptyMeetingNamesBothGaps(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn([]);

		$collected = (new DossierMemberCollector(objectService: $objects))->collect(meetingId: 'meet-1', meeting: ['lifecycle' => 'scheduled']);

		$this->assertSame(
			[
				'minutes' => [],
				'decisions' => [],
				'votingRounds' => [],
				'documents' => [],
				'gaps' => [DossierMemberCollector::GAP_MINUTES_MISSING, DossierMemberCollector::GAP_MEETING_NOT_CLOSED],
				'restrictiveMember' => null,
			],
			$collected
		);
	}//end testAnOpenEmptyMeetingNamesBothGaps()
}//end class
