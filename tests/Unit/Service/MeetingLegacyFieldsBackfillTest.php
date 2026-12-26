<?php

/**
 * Tests for the walk of the meeting legacy fields backfill.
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
 * @spec openspec/changes/archive/2026-12-26-meeting-legacy-fields-backfill/specs/configurable-types-domain-model/spec.md#requirement-req-ctm-013-meetings-made-before-the-configurable-types-keep-their-kind-and-attendance
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\MeetingLegacyFieldsBackfill;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The walk saves only meetings with something to write and reports counts.
 */
final class MeetingLegacyFieldsBackfillTest extends TestCase {

	/**
	 * Two meetings move, one is reported, one has nothing to write.
	 *
	 * @return void
	 */
	public function testItSavesWhatIsMissingAndReportsCounts(): void {
		$meetings = [
			['id' => 'm-1', 'meetingType' => 'committee', 'governanceBody' => 'body-raad'],
			['id' => 'm-2', 'meetingType' => 'public hearing', 'governanceBody' => 'body-raad'],
			['id' => 'm-3', 'eventAttendanceMode' => 'schema:OfflineEventAttendanceMode'],
			['id' => 'm-4', 'type' => 'type-chosen', 'meetingMode' => 'hybrid'],
		];
		$types    = [['id' => 'type-committee', 'name' => 'Committee', 'governanceBody' => 'body-raad']];

		$objects = $this->createStub(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			static fn (array $config): array => ($config['filters']['schema'] === 'meeting-type' ? $types : $meetings)
		);
		$saved = [];
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use (&$saved) {
				$saved[$object['id']] = $object;
				return $this->createStub(ObjectEntityInterface::class);
			}
		);

		$result = (new MeetingLegacyFieldsBackfill(objectService: $objects, logger: new NullLogger()))->fill();

		self::assertSame(1, $result['typed']);
		self::assertSame(1, $result['filled']);
		self::assertSame(['m-2: public hearing'], $result['unmatched']);
		self::assertSame(['m-1', 'm-2', 'm-3'], array_keys($saved));
		self::assertSame('type-committee', $saved['m-1']['type']);
		self::assertTrue($saved['m-2']['meetingTypeDeprecated']);
		self::assertSame('in-person', $saved['m-3']['meetingMode']);
	}//end testItSavesWhatIsMissingAndReportsCounts()
}//end class
