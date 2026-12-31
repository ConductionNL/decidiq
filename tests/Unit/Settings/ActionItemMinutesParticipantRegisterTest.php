<?php

/**
 * Register test: action items, minutes and participants keep their declared shape.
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
 * The shipped action item, minutes and participant schemas accept what the data-model spec lists
 * and refuse a value outside the declared enum or type.
 *
 * @spec openspec/specs/schemas-and-data-model/spec.md
 */
class ActionItemMinutesParticipantRegisterTest extends TestCase {

	/**
	 * Scenarios "ActionItem created as open task" and "ActionItem marked completed".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-010-actionitem-schema
	 */
	public function testAnActionItemKeepsAnEnumTaskStatus(): void {
		$item = ['title' => 'Verslag nalopen', 'taskStatus' => 'open', 'assignee' => 'Roos de Vries'];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'action-item', payload: $item));

		$item['taskStatus']  = 'completed';
		$item['completedAt'] = '2026-12-02T09:00:00+00:00';
		self::assertSame([], MergedRegisterSchema::violations(slug: 'action-item', payload: $item));

		$item['taskStatus'] = 'done';
		self::assertSame(
			['taskStatus is not one of the enum values'],
			MergedRegisterSchema::violations(slug: 'action-item', payload: $item)
		);

	}//end testAnActionItemKeepsAnEnumTaskStatus()

	/**
	 * Scenario "Minutes signed with multiple signatories": signedBy is stored as an array with an enum lifecycle.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-011-minutes-schema
	 */
	public function testMinutesKeepSignedByAnArrayAndAnEnumLifecycle(): void {
		$minutes = ['title' => 'Notulen december', 'lifecycle' => 'signed', 'signedBy' => ['Roos de Vries', 'Jan Bakker']];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'minutes', payload: $minutes));

		$wrongType = $minutes;
		$wrongType['signedBy'] = 'Roos de Vries';
		self::assertSame(
			['signedBy is not of type array'],
			MergedRegisterSchema::violations(slug: 'minutes', payload: $wrongType)
		);

		$wrongLifecycle = $minutes;
		$wrongLifecycle['lifecycle'] = 'archived';
		self::assertSame(
			['lifecycle is not one of the enum values'],
			MergedRegisterSchema::violations(slug: 'minutes', payload: $wrongLifecycle)
		);

	}//end testMinutesKeepSignedByAnArrayAndAnEnumLifecycle()

	/**
	 * Scenarios "Participant with voting weight created" and "Participant departure recorded".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-012-participant-schema
	 */
	public function testAParticipantKeepsANumericVotingWeightAndALeftAtDate(): void {
		$person = ['displayName' => 'Jan Bakker', 'role' => 'member', 'votingWeight' => 1];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'participant', payload: $person));

		$person['leftAt'] = '2026-12-31T00:00:00+00:00';
		self::assertSame([], MergedRegisterSchema::violations(slug: 'participant', payload: $person));

		$wrongWeight = $person;
		$wrongWeight['votingWeight'] = 'heavy';
		self::assertSame(
			['votingWeight is not of type number'],
			MergedRegisterSchema::violations(slug: 'participant', payload: $wrongWeight)
		);

	}//end testAParticipantKeepsANumericVotingWeightAndALeftAtDate()

}//end class
