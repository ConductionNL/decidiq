<?php

/**
 * Register test: a meeting cannot be saved without its required fields.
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

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The shipped meeting schema refuses a meeting without a title or a start date.
 *
 * @spec openspec/specs/meeting-crud/spec.md#scenario-validation-prevents-save-without-required-fields
 */
class MeetingRequiredFieldsRegisterTest extends TestCase {

	/**
	 * A meeting with every required field.
	 *
	 * @return array<string, string>
	 */
	private function meeting(): array {
		return [
			'title'         => 'Raadsvergadering 10 april 2025',
			'meetingType'   => 'regular',
			'scheduledDate' => '2025-04-10T19:30:00+02:00',
			'meetingMode'   => 'in-person',
			'lifecycle'     => 'draft',
		];

	}//end meeting()

	/**
	 * Scenario "Validation prevents save without required fields": a meeting
	 * with the title or the start date left out is refused by the schema the
	 * app ships, and the complete meeting is accepted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-crud/spec.md#scenario-validation-prevents-save-without-required-fields
	 */
	public function testAMeetingWithoutTitleOrStartDateIsRefused(): void {
		self::assertSame(
			expected: [],
			actual: MergedRegisterSchema::violations(slug: 'meeting', payload: $this->meeting())
		);

		$noTitle = $this->meeting();
		unset($noTitle['title']);
		self::assertSame(
			expected: ['missing required property title'],
			actual: MergedRegisterSchema::violations(slug: 'meeting', payload: $noTitle)
		);

		$noDate = $this->meeting();
		unset($noDate['scheduledDate']);
		self::assertSame(
			expected: ['missing required property scheduledDate'],
			actual: MergedRegisterSchema::violations(slug: 'meeting', payload: $noDate)
		);

	}//end testAMeetingWithoutTitleOrStartDateIsRefused()

	/**
	 * Scenario "User opens create dialog": the form's required fields are the
	 * five the spec names, so the dialog asks for exactly those.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-crud/spec.md#scenario-user-opens-create-dialog
	 */
	public function testTheRequiredFieldsAreTheFiveTheCreateDialogNames(): void {
		$required = (array) (MergedRegisterSchema::forSlug(slug: 'meeting')['required'] ?? []);
		sort($required);

		self::assertSame(
			expected: ['lifecycle', 'meetingMode', 'meetingType', 'scheduledDate', 'title'],
			actual: $required
		);

	}//end testTheRequiredFieldsAreTheFiveTheCreateDialogNames()

}//end class
