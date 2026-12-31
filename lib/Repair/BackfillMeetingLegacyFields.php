<?php

/**
 * Repair step: meetings made before the configurable types keep their kind and attendance.
 *
 * @category Repair
 * @package  OCA\Decidiq\Repair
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

namespace OCA\Decidiq\Repair;

use OCA\Decidiq\Service\MeetingLegacyFieldsBackfill;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;

/**
 * Gives old meetings their MeetingType, attendance mode and location, and
 * names every meeting whose legacy type matched no type of its body.
 *
 * @spec openspec/changes/archive/2026-12-26-meeting-legacy-fields-backfill/specs/configurable-types-domain-model/spec.md#requirement-req-ctm-013-meetings-made-before-the-configurable-types-keep-their-kind-and-attendance
 *
 * @psalm-api Reached through IRepairStep, so psalm sees no caller of its public methods.
 */
class BackfillMeetingLegacyFields implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param MeetingLegacyFieldsBackfill $backfill The walk over the meetings.
	 */
	public function __construct(
		private readonly MeetingLegacyFieldsBackfill $backfill,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-26-meeting-legacy-fields-backfill/specs/configurable-types-domain-model/spec.md#requirement-req-ctm-013-meetings-made-before-the-configurable-types-keep-their-kind-and-attendance
	 */
	#[Override]
	public function getName(): string {
		return 'Move the legacy meeting type and attendance fields';
	}//end getName()

	/**
	 * Move every meeting's legacy fields and report the counts.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-26-meeting-legacy-fields-backfill/specs/configurable-types-domain-model/spec.md#requirement-req-ctm-013-meetings-made-before-the-configurable-types-keep-their-kind-and-attendance
	 */
	#[Override]
	public function run(IOutput $output): void {
		$result = $this->backfill->fill();
		$output->info(
			sprintf(
				'BackfillMeetingLegacyFields: %d meeting(s) got their meeting type, %d their attendance mode or location; '
					.'%d still rely on the legacy meeting type list.',
				$result['typed'],
				$result['filled'],
				count($result['unmatched'])
			)
		);
		foreach ($result['unmatched'] as $line) {
			$output->warning('BackfillMeetingLegacyFields: no meeting type of its body matches '.$line);
		}
	}//end run()
}//end class
