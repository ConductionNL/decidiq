<?php

/**
 * Tests for DecisionPublicationFacts.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\DecisionPublicationFacts;
use PHPUnit\Framework\TestCase;

/**
 * The remedy clause of a decision is trimmed and typed, or absent.
 */
class DecisionPublicationFactsTest extends TestCase {

	/**
	 * A clause with a kind or a text is returned trimmed, its term as whole days.
	 *
	 * @return void
	 */
	public function testRemedyClauseIsTrimmedAndTyped(): void {
		$facts = new DecisionPublicationFacts();
		$declared = ['kind' => ' bezwaar ', 'termDays' => '42', 'body' => ' het college ', 'text' => ' zes weken '];
		$clause = $facts->remedyClause(source: ['legalRemedyClause' => $declared]);

		$this->assertSame(['kind' => 'bezwaar', 'termDays' => 42, 'body' => 'het college', 'text' => 'zes weken'], $clause);
	}//end testRemedyClauseIsTrimmedAndTyped()

	/**
	 * A clause with only a kind, or only a text, still counts.
	 *
	 * @return void
	 */
	public function testRemedyClauseNeedsOnlyOneOfKindOrText(): void {
		$facts = new DecisionPublicationFacts();

		$this->assertSame('bezwaar', $facts->remedyClause(source: ['legalRemedyClause' => ['kind' => 'bezwaar']])['kind']);
		$this->assertSame('zes weken', $facts->remedyClause(source: ['legalRemedyClause' => ['text' => 'zes weken']])['text']);
	}//end testRemedyClauseNeedsOnlyOneOfKindOrText()

	/**
	 * Missing, empty, non-array and blank clauses are absent.
	 *
	 * @return void
	 */
	public function testRemedyClauseIsNullWhenNothingIsDeclared(): void {
		$facts = new DecisionPublicationFacts();

		$this->assertNull($facts->remedyClause(source: []));
		$this->assertNull($facts->remedyClause(source: ['legalRemedyClause' => []]));
		$this->assertNull($facts->remedyClause(source: ['legalRemedyClause' => 'bezwaar']));
		$this->assertNull($facts->remedyClause(source: ['legalRemedyClause' => ['kind' => ' ', 'text' => '', 'termDays' => 42]]));
	}//end testRemedyClauseIsNullWhenNothingIsDeclared()
}//end class
