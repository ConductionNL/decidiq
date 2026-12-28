<?php

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AgendaCsv;
use PHPUnit\Framework\TestCase;

/**
 * The agenda CSV has the export columns and a title without numbering.
 *
 * @spec openspec/specs/agenda-publication/spec.md
 */
class AgendaCsvTest extends TestCase {

	public function testTheHeadingRowHoldsTheExportColumns(): void {
		$lines = explode("\r\n", (new AgendaCsv())->render(items: []));

		$this->assertSame('Nummer,Titel,Type,Duur (min),Spreker,Bijlagen', $lines[0]);
	}//end testTheHeadingRowHoldsTheExportColumns()

	public function testTheTitleIsExportedWithoutItsOrderNumber(): void {
		$csv = (new AgendaCsv())->render(
			items: [['id' => 'a', 'orderNumber' => 3, 'title' => '3. Bestemmingsplan Centrum', 'itemType' => 'decision', 'estimatedDuration' => 20]]
		);

		$lines = explode("\r\n", $csv);
		$this->assertSame('3,Bestemmingsplan Centrum,decision,20,,', $lines[1]);
	}//end testTheTitleIsExportedWithoutItsOrderNumber()

	public function testATitleThatStartsWithAYearKeepsIt(): void {
		$this->assertSame('2026 budget', AgendaCsv::plainTitle(title: '2026 budget'));
		$this->assertSame('Start', AgendaCsv::plainTitle(title: '1.2. Start'));
	}//end testATitleThatStartsWithAYearKeepsIt()

	public function testRowsFollowTheAgendaOrderAndListTheirAttachments(): void {
		$csv = (new AgendaCsv())->render(
			items: [
				['id' => 'b', 'orderNumber' => 2, 'title' => 'Second', 'relations' => ['spokesperson' => [['owner' => 'jan']]]],
				['id' => 'a', 'orderNumber' => 1, 'title' => 'First'],
			],
			attachments: ['b' => ['nota.pdf', 'bijlage.docx']]
		);

		$lines = explode("\r\n", $csv);
		$this->assertSame('1,First,,,,', $lines[1]);
		$this->assertSame('2,Second,,,jan,"nota.pdf; bijlage.docx"', $lines[2]);
	}//end testRowsFollowTheAgendaOrderAndListTheirAttachments()

	public function testACellThatStartsAFormulaIsMadeInert(): void {
		$csv = (new AgendaCsv())->render(items: [['id' => 'a', 'orderNumber' => 1, 'title' => '=HYPERLINK("x")']]);

		$this->assertStringNotContainsString("\r\n=HYPERLINK", $csv);
		$this->assertStringNotContainsString(',=HYPERLINK', $csv);
	}//end testACellThatStartsAFormulaIsMadeInert()
}//end class
