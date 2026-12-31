<?php

/**
 * Tests that the Decision lifecycle lets a closing written round decide the decision.
 *
 * @category  Test
 * @package   OCA\Decidiq\Tests\Unit\Settings
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/decidiq
 *
 * @spec openspec/specs/written-resolution/spec.md#requirement-req-wrs-004-the-round-closes-as-soon-as-its-outcome-is-known-and-at-the-latest-at-its-deadline
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A written round may be opened from proposed or deliberating, so the register must allow both to decided.
 */
class DecisionWrittenCloseLifecycleTest extends TestCase {

	/**
	 * The transition edges of the shipped Decision lifecycle, as "from>to".
	 *
	 * @return list<string>
	 */
	private function edges(): array {
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/decidesk_register.json');
		self::assertIsString($raw);
		$register = json_decode($raw, true);
		self::assertIsArray($register);
		$transitions = ($register['components']['schemas']['Decision']['x-openregister-lifecycle']['transitions'] ?? null);
		self::assertIsArray($transitions, 'Decision must declare lifecycle transitions');

		return array_map(
			static fn (array $edge): string => $edge['from'] . '>' . $edge['to'],
			$transitions
		);
	}//end edges()

	/**
	 * The states a written round may be opened from.
	 *
	 * @return array<string, array{string}>
	 */
	public static function startingStates(): array {
		return [
			'proposed' => ['proposed'],
			'deliberating' => ['deliberating'],
		];
	}//end startingStates()

	/**
	 * Both starting states can move to decided.
	 *
	 * @param string $from The state the round was opened from.
	 *
	 * @return void
	 */
	#[DataProvider('startingStates')]
	public function testAClosingRoundMayDecideFromTheState(string $from): void {
		self::assertContains($from . '>decided', $this->edges());
	}//end testAClosingRoundMayDecideFromTheState()

	/**
	 * A draft decision still cannot skip to decided.
	 *
	 * @return void
	 */
	public function testADraftCannotSkipToDecided(): void {
		self::assertNotContains('draft>decided', $this->edges());
	}//end testADraftCannotSkipToDecided()
}//end class
