<?php

/**
 * Unit tests for BodyQuorum::threshold: an explicit count wins, a named
 * fraction is rounded up, any other rule is more than half.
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
 * @spec openspec/specs/meeting-management/spec.md#requirement-req-mrb-002-votes-follow-the-body-rules
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\BodyQuorum;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The quorum a meeting needs.
 */
#[CoversClass(\OCA\Decidiq\Service\BodyQuorum::class)]
class BodyQuorumTest extends TestCase {

	/**
	 * Each rule gives its threshold for a body of 37.
	 *
	 * @return void
	 */
	public function testTheThresholdFollowsTheRule(): void {
		$quorum = new BodyQuorum();

		self::assertSame(expected: 10, actual: $quorum->threshold(meeting: ['quorumRequired' => '10'], body: ['quorum' => 20], memberCount: 37));
		self::assertSame(expected: 20, actual: $quorum->threshold(meeting: ['quorumRequired' => 0], body: ['quorum' => 20], memberCount: 37));
		self::assertSame(expected: 25, actual: $quorum->threshold(meeting: [], body: ['quorumRule' => 'Two-Thirds'], memberCount: 37));
		self::assertSame(expected: 19, actual: $quorum->threshold(meeting: [], body: ['quorumRule' => 'majority'], memberCount: 37));
		self::assertSame(expected: 19, actual: $quorum->threshold(meeting: [], body: ['quorumRule' => 'something-else'], memberCount: 37));
		self::assertSame(expected: 0, actual: $quorum->threshold(meeting: [], body: [], memberCount: 37));
		self::assertSame(expected: 0, actual: $quorum->threshold(meeting: [], body: ['quorumRule' => 'majority'], memberCount: 0));
	}//end testTheThresholdFollowsTheRule()

	/**
	 * An explicit count of one is a count, and a negative or non-numeric one is not.
	 *
	 * @return void
	 */
	public function testAnExplicitCountOfOneIsHonoured(): void {
		$quorum = new BodyQuorum();

		self::assertSame(expected: 1, actual: $quorum->threshold(meeting: ['quorumRequired' => 1], body: ['quorum' => 20], memberCount: 37));
		self::assertSame(expected: 20, actual: $quorum->threshold(meeting: ['quorumRequired' => 'many'], body: ['quorum' => 20], memberCount: 37));
		self::assertSame(expected: 20, actual: $quorum->threshold(meeting: ['quorumRequired' => -3], body: ['quorum' => 20], memberCount: 37));
	}//end testAnExplicitCountOfOneIsHonoured()
}//end class
