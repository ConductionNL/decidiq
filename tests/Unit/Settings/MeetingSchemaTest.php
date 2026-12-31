<?php

/**
 * The Meeting schema: the fields a meeting cannot be saved without, and the
 * soft delete with its lifecycle values.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register tests for the meeting-core scenarios the register itself answers.
 */
class MeetingSchemaTest extends TestCase {

	/**
	 * A meeting without a title, type, date, mode or lifecycle is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-core/spec.md#requirement-req-mtc-001-create-a-meeting
	 */
	public function testAMeetingCannotBeSavedWithoutItsRequiredFields(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'meeting');

		foreach (['title', 'meetingType', 'scheduledDate', 'meetingMode', 'lifecycle'] as $field) {
			self::assertContains(needle: $field, haystack: $schema['required'], message: $field);
			self::assertArrayHasKey(key: $field, array: $schema['properties'], message: $field);
		}

	}//end testAMeetingCannotBeSavedWithoutItsRequiredFields()

	/**
	 * Deleting a meeting keeps it: the schema never hard-deletes, and a
	 * cancelled lifecycle value exists to hold it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-core/spec.md#requirement-req-mtc-004-delete-a-meeting-soft-delete
	 */
	public function testAMeetingIsNeverHardDeleted(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'meeting');

		self::assertFalse(condition: $schema['x-openregister']['hardDelete']);
		self::assertSame(
			expected: ['draft', 'scheduled', 'opened', 'paused', 'adjourned', 'closed', 'cancelled'],
			actual: $schema['properties']['lifecycle']['enum']
		);

	}//end testAMeetingIsNeverHardDeleted()
}//end class
