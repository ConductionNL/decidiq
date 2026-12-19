<?php

/**
 * The forward agenda (termijnagenda) item as the register declares it: the
 * period pattern and the lifecycle transition map.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/termijnagenda-register/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for termijnagenda-register (REQ-LTA-002, REQ-LTA-003).
 *
 * The spec still names the states in Dutch; the register carries the English
 * names since the-last-two-dutch-names: gepland = planned, verschoven =
 * postponed, gerealiseerd = realised, vervallen = lapsed.
 *
 * @spec openspec/specs/termijnagenda-register/spec.md
 */
class PlannedAgendaLifecycleRegisterTest extends TestCase {

	/**
	 * The live forward agenda schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function schema(): array {
		$schema = MergedRegisterSchema::forSlug(slug: 'planned-agenda-item');
		self::assertNotSame([], $schema, 'planned-agenda-item is declared');
		return $schema;

	}//end schema()

	/**
	 * The declared transitions as "from>to" strings.
	 *
	 * @return list<string>
	 */
	private static function transitions(): array {
		$lifecycle = self::schema()['x-openregister-lifecycle'];
		return array_map(
			static fn (array $t): string => $t['from'] . '>' . $t['to'],
			array_values((array)$lifecycle['transitions'])
		);

	}//end transitions()

	/**
	 * Scenario "Invalid period rejected": free text such as "november 2026" does
	 * not match the plannedPeriod pattern; a month, a quarter and the spec's own
	 * examples do.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijnagenda-register/spec.md
	 */
	public function testAFreeFormPeriodDoesNotMatchThePattern(): void {
		$property = self::schema()['properties']['plannedPeriod'];
		self::assertContains('plannedPeriod', self::schema()['required']);
		$pattern = '/' . str_replace('/', '\/', $property['pattern']) . '/';

		foreach (['november 2026', '2026-13', '2026-Q5', '2026-Q0', '26-Q4', '2026-11-01', '2026-q4'] as $refused) {
			self::assertSame(0, preg_match($pattern, $refused), $refused . ' is refused');
		}

		foreach (['2026-11', '2026-Q4', '2027-Q1', '2026-01', '2026-12'] as $accepted) {
			self::assertSame(1, preg_match($pattern, $accepted), $accepted . ' is accepted');
		}

	}//end testAFreeFormPeriodDoesNotMatchThePattern()

	/**
	 * Scenario "Item is shifted and later realised": planned -> postponed ->
	 * realised are both declared transitions, a repeat shift is too, and the
	 * item ends in a terminal state.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijnagenda-register/spec.md
	 */
	public function testAShiftedItemCanLaterBeRealisedAndEndsTerminal(): void {
		$lifecycle = self::schema()['x-openregister-lifecycle'];
		self::assertSame('lifecycle', $lifecycle['field']);
		self::assertSame('planned', $lifecycle['initial']);
		self::assertContains('planned>postponed', self::transitions());
		self::assertContains('postponed>postponed', self::transitions());
		self::assertContains('postponed>realised', self::transitions());
		self::assertContains('realised', $lifecycle['terminal']);

	}//end testAShiftedItemCanLaterBeRealisedAndEndsTerminal()

	/**
	 * Scenario "Terminal states are final": no declared transition leaves
	 * realised or lapsed, so realised -> planned is refused by the map alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijnagenda-register/spec.md
	 */
	public function testNoTransitionLeavesARealisedOrLapsedItem(): void {
		$lifecycle = self::schema()['x-openregister-lifecycle'];
		self::assertSame(['realised', 'lapsed'], $lifecycle['terminal']);
		foreach (self::transitions() as $transition) {
			[$from] = explode('>', $transition);
			self::assertNotContains($from, $lifecycle['terminal'], $transition . ' leaves a terminal state');
		}

		self::assertNotContains('realised>planned', self::transitions());

	}//end testNoTransitionLeavesARealisedOrLapsedItem()
}//end class
