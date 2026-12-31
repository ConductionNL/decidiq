<?php

/**
 * Unit tests for RoomSystemRefusal: the plain reason and the member the seat resolved to.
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
 *
 * @spec openspec/changes/archive/2026-11-24-live-room-conference-system-link/specs/room-system-link/spec.md#requirement-req-rcsl-006-a-message-that-cannot-be-applied-is-kept-and-can-be-applied-again
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use Error;
use OCA\Decidiq\Service\RoomSystemRefusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for RoomSystemRefusal.
 */
#[CoversClass(\OCA\Decidiq\Service\RoomSystemRefusal::class)]
class RoomSystemRefusalTest extends TestCase {

	/**
	 * The reason is the message and the member the seat resolved to is kept.
	 *
	 * @return void
	 */
	public function testItCarriesTheReasonAndTheMember(): void {
		$refusal = new RoomSystemRefusal(message: 'The seat has no vote to cast.', participant: 'member-7');

		$this->assertInstanceOf(expected: RuntimeException::class, actual: $refusal);
		$this->assertSame(expected: 'The seat has no vote to cast.', actual: $refusal->getMessage());
		$this->assertSame(expected: 'member-7', actual: $refusal->participant);
	}//end testItCarriesTheReasonAndTheMember()

	/**
	 * A seat that did not resolve leaves the member empty, so the kept message names nobody.
	 *
	 * @return void
	 */
	public function testTheMemberIsNullWhenTheSeatDidNotResolve(): void {
		$refusal = new RoomSystemRefusal(message: 'No seat matches this badge.', participant: null);

		$this->assertSame(expected: 'No seat matches this badge.', actual: $refusal->getMessage());
		$this->assertNull(actual: $refusal->participant);
	}//end testTheMemberIsNullWhenTheSeatDidNotResolve()

	/**
	 * The member cannot be changed after the refusal is made.
	 *
	 * @return void
	 */
	public function testTheMemberCannotBeChanged(): void {
		$refusal = new RoomSystemRefusal(message: 'Refused.', participant: 'member-1');

		$this->expectException(exception: Error::class);
		$refusal->participant = 'member-2';
	}//end testTheMemberCannotBeChanged()
}//end class
