<?php

/**
 * Picking a body's earliest open meeting inside a date window.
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

use OCA\Decidiq\Service\NextOpenMeeting;
use PHPUnit\Framework\TestCase;

/**
 * Tests for NextOpenMeeting.
 *
 * @spec openspec/specs/embargo-geheimhouding/spec.md#scenario-geheimhouding-lands-on-the-confirming-bodys-next-agenda
 */
class NextOpenMeetingTest extends TestCase {

	/**
	 * The window used by most cases: the body `raad`, 1 to 31 March 2027.
	 *
	 * @var array{body:string,from:string,until:string}
	 */
	private const SCOPE = ['body' => 'raad', 'from' => '2027-03-01', 'until' => '2027-03-31'];

	/**
	 * A meeting row.
	 *
	 * @param string $id   The id.
	 * @param string $date The scheduled date-time.
	 * @param array<string, mixed> $more Fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private static function meeting(string $id, string $date, array $more=[]): array {
		return array_merge(['id' => $id, 'governanceBody' => 'raad', 'lifecycle' => 'scheduled', 'scheduledDate' => $date], $more);
	}//end meeting()

	/**
	 * The earliest fitting meeting wins, whatever the row order.
	 *
	 * @return void
	 */
	public function testTheEarliestOpenMeetingInTheWindowIsPicked(): void {
		$meetings = [
			self::meeting('late', '2027-03-20T19:30:00+01:00'),
			self::meeting('early', '2027-03-05T19:30:00+01:00'),
			self::meeting('middle', '2027-03-12T19:30:00+01:00'),
		];

		self::assertSame('early', (new NextOpenMeeting())->pick(meetings: $meetings, scope: self::SCOPE)['id'] ?? null);
	}//end testTheEarliestOpenMeetingInTheWindowIsPicked()

	/**
	 * Both window ends are inclusive; dates outside it are skipped.
	 *
	 * @return void
	 */
	public function testTheWindowEndsAreInclusive(): void {
		$meetings = [
			self::meeting('before', '2027-02-28'),
			self::meeting('last-day', '2027-03-31T20:00:00+02:00'),
			self::meeting('after', '2027-04-01'),
		];
		self::assertSame('last-day', (new NextOpenMeeting())->pick(meetings: $meetings, scope: self::SCOPE)['id'] ?? null);

		$meetings[] = self::meeting('first-day', '2027-03-01');
		self::assertSame('first-day', (new NextOpenMeeting())->pick(meetings: $meetings, scope: self::SCOPE)['id'] ?? null);
	}//end testTheWindowEndsAreInclusive()

	/**
	 * A meeting of another body, a closed meeting and an undated meeting do not take the item.
	 *
	 * @return void
	 */
	public function testOtherBodiesClosedAndUndatedMeetingsAreSkipped(): void {
		$meetings = [
			self::meeting('other-body', '2027-03-02', ['governanceBody' => 'college']),
			self::meeting('closed', '2027-03-03', ['lifecycle' => 'closed']),
			self::meeting('undated', '', []),
			self::meeting('draft-no-lifecycle', '2027-03-09', ['lifecycle' => null]),
			self::meeting('draft', '2027-03-10', ['lifecycle' => 'draft']),
		];
		unset($meetings[3]['lifecycle']);

		self::assertSame('draft-no-lifecycle', (new NextOpenMeeting())->pick(meetings: $meetings, scope: self::SCOPE)['id'] ?? null);
	}//end testOtherBodiesClosedAndUndatedMeetingsAreSkipped()

	/**
	 * No fitting meeting answers null.
	 *
	 * @return void
	 */
	public function testNoFittingMeetingAnswersNull(): void {
		self::assertNull((new NextOpenMeeting())->pick(meetings: [], scope: self::SCOPE));
		self::assertNull((new NextOpenMeeting())->pick(meetings: [self::meeting('closed', '2027-03-03', ['lifecycle' => 'closed'])], scope: self::SCOPE));
	}//end testNoFittingMeetingAnswersNull()
}//end class
