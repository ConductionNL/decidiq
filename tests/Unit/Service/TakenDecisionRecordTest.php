<?php

/**
 * A taken decision's record: known fields are written trimmed, unknown and
 * empty ones dropped, the lifecycle becomes decided, and a record without a
 * decision date is refused.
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
 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\TakenDecisionRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Decidiq\Service\TakenDecisionRecord::class)]
class TakenDecisionRecordTest extends TestCase {

	/**
	 * Without a record block the decision is unchanged.
	 *
	 * @return void
	 */
	public function testNoRecordLeavesTheDecisionAlone(): void {
		$object = ['title' => 'Besluit', 'lifecycle' => 'draft'];
		$this->assertSame($object, (new TakenDecisionRecord())->apply($object, []));
		$this->assertSame($object, (new TakenDecisionRecord())->apply($object, ['record' => 'zgw']));
	}//end testNoRecordLeavesTheDecisionAlone()

	/**
	 * A record without a decision date is refused.
	 *
	 * @return void
	 */
	public function testARecordWithoutDateIsRefused(): void {
		$this->assertNull((new TakenDecisionRecord())->apply(['title' => 'Besluit'], ['record' => ['besluittype' => 'x']]));
	}//end testARecordWithoutDateIsRefused()

	/**
	 * Known fields are written trimmed and win over the built decision; the rest is dropped.
	 *
	 * @return void
	 */
	public function testKnownFieldsAreWrittenAndTheDecisionIsTaken(): void {
		$object = ['title' => 'Besluit', 'decisionDate' => '2026-12-01', 'lifecycle' => 'draft', 'background' => 'old'];
		$record = [
			'besluittype' => '  https://zgw/besluittypen/1 ',
			'effectiveDate' => '2026-12-02',
			'expiryDate' => '',
			'publicationDate' => '   ',
			'deliveryDate' => ['2026-12-03'],
			'responsibleOrganisation' => 123,
			'governingBody' => null,
			'background' => 'Toelichting',
			'lifecycle' => 'archived',
			'provenance' => 'forged',
		];

		$result = (new TakenDecisionRecord())->apply($object, ['record' => $record]);

		$this->assertSame(
			[
				'besluittype' => 'https://zgw/besluittypen/1',
				'effectiveDate' => '2026-12-02',
				'responsibleOrganisation' => '123',
				'background' => 'Toelichting',
				'title' => 'Besluit',
				'decisionDate' => '2026-12-01',
				'lifecycle' => 'decided',
			],
			$result
		);
	}//end testKnownFieldsAreWrittenAndTheDecisionIsTaken()
}//end class
