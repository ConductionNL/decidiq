<?php

/**
 * Scenarios of configurable-types-domain-model on the step-down schedule.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service\StepDown
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/configurable-types-domain-model/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service\StepDown;

use DateTimeImmutable;
use OCA\Decidiq\Service\StepDown\StepDownSchedule;
use PHPUnit\Framework\TestCase;

/**
 * The schedule reads the person and both end dates where they live.
 *
 * @spec openspec/specs/configurable-types-domain-model/spec.md
 */
class StepDownScheduleScenariosTest extends TestCase {

	/**
	 * Anna's membership of the board and her hold of the treasurer position.
	 *
	 * @param string $holdEnd The hold's end date.
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>, 2: array<string, array<string, mixed>>}
	 */
	private static function annaOnTheBoard(string $holdEnd): array {
		return [
			[['id' => 'ms-anna', 'person' => 'p-anna', 'endDate' => '2027-06-30']],
			[['id' => 'ph-anna', 'membership' => 'ms-anna', 'position' => 'pt-treasurer', 'termNumber' => 1, 'endDate' => $holdEnd]],
			['pt-treasurer' => ['id' => 'pt-treasurer', 'name' => 'Treasurer', 'maxTerms' => 2]],
		];
	}//end annaOnTheBoard()

	/**
	 * Scenario: Renaming a person updates the schedule. The line's name is read
	 * from the Person on every render, so the next render shows the new name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/configurable-types-domain-model/spec.md
	 */
	public function testRenamingAPersonUpdatesTheSchedule(): void {
		[$memberships, $holds, $types] = self::annaOnTheBoard('2027-01-31');
		$now = new DateTimeImmutable('2026-12-21T00:00:00Z');
		$schedule = new StepDownSchedule();

		$before = $schedule->lines(['memberships' => $memberships, 'holds' => $holds, 'persons' => ['p-anna' => ['name' => 'Anna de Vries']], 'positionTypes' => $types], null, $now);
		$after = $schedule->lines(['memberships' => $memberships, 'holds' => $holds, 'persons' => ['p-anna' => ['name' => 'Anna Jansen']], 'positionTypes' => $types], null, $now);

		self::assertSame(['Anna de Vries', 'Anna de Vries'], array_column($before, 'name'));
		self::assertSame(['Anna Jansen', 'Anna Jansen'], array_column($after, 'name'));

	}//end testRenamingAPersonUpdatesTheSchedule()

	/**
	 * Scenario: Both end dates appear as separate rows. A membership end and a
	 * differing position-hold end give two rows, soonest first, each naming what ends.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/configurable-types-domain-model/spec.md
	 */
	public function testBothEndDatesAppearAsSeparateRows(): void {
		[$memberships, $holds, $types] = self::annaOnTheBoard('2027-01-31');

		$lines = (new StepDownSchedule())->lines(
			['memberships' => $memberships, 'holds' => $holds, 'persons' => ['p-anna' => ['name' => 'Anna de Vries']], 'positionTypes' => $types],
			null,
			new DateTimeImmutable('2026-12-21T00:00:00Z')
		);

		self::assertCount(2, $lines);
		self::assertSame(['position-hold', 'membership'], array_column($lines, 'kind'));
		self::assertSame(['2027-01-31', '2027-06-30'], array_column($lines, 'endDate'));
		self::assertSame('Treasurer', $lines[0]['position'], 'the hold row names the position that ends');
		self::assertSame('', $lines[1]['position'], 'the membership row is the seat itself');

	}//end testBothEndDatesAppearAsSeparateRows()

	/**
	 * Scenario: a treasurer in the last allowed term (governance-bodies). The
	 * Penningmeester allows 2 consecutive terms and Joost holds term 2, so his
	 * line is last-term, which the widget words as "Laatste termijn" in Dutch.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governance-bodies/spec.md
	 */
	public function testATreasurerInTheLastAllowedTerm(): void {
		$penningmeester = ['id' => 'pt-penningmeester', 'name' => 'Penningmeester', 'maxConsecutiveTerms' => 2];
		$schedule = new StepDownSchedule();

		$lines = $schedule->lines(
			[
				'memberships'   => [['id' => 'ms-joost', 'person' => 'p-joost', 'endDate' => '2028-06-30']],
				'holds'         => [['id' => 'ph-joost', 'membership' => 'ms-joost', 'position' => 'pt-penningmeester', 'termNumber' => 2, 'endDate' => '2027-06-30']],
				'persons'       => ['p-joost' => ['name' => 'Joost Hendriks']],
				'positionTypes' => ['pt-penningmeester' => $penningmeester],
			],
			null,
			new DateTimeImmutable('2026-12-21T00:00:00Z')
		);

		self::assertSame('Penningmeester', $lines[0]['position']);
		self::assertSame('last-term', $lines[0]['reappointable']);
		self::assertSame('yes', $schedule->holdReappointable(['termNumber' => 1], $penningmeester), 'term 1 of 2 is not the last');

		$nl = json_decode((string)file_get_contents(__DIR__ . '/../../../../l10n/source/nl.json'), true);
		self::assertSame('Laatste termijn', $nl['translations']['Last term']);
	}//end testATreasurerInTheLastAllowedTerm()
}//end class
