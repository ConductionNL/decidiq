<?php

/**
 * Unit tests for AdmissibilityTrail.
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
 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-004)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AdmissibilityTrail;
use OCA\Decidiq\Service\RegisterObjectStore;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The newest admissibility verdict on a subject wins; actions that are no verdict are ignored.
 *
 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md (REQ-DWP-004)
 */
class AdmissibilityTrailTest extends TestCase {

	/**
	 * The trail over a store that answers with these approval actions.
	 *
	 * @param list<array<string, mixed>> $actions The stored approval actions.
	 *
	 * @return AdmissibilityTrail
	 */
	private function trail(array $actions): AdmissibilityTrail {
		/** @var RegisterObjectStore&MockObject $store */
		$store = $this->createMock(originalClassName: RegisterObjectStore::class);
		$store->method('findAll')->willReturn($actions);

		return new AdmissibilityTrail(store: $store);
	}//end trail()

	/**
	 * No verdict action means no verdict; other actions do not count.
	 *
	 * @return void
	 */
	public function testNoVerdictWithoutAVerdictAction(): void {
		$verdict = $this->trail(actions: [['action' => 'approve', 'recordedAt' => '2026-01-01T10:00:00+00:00']])->verdictOn(subject: 's-1');

		self::assertNull(actual: $verdict);
	}//end testNoVerdictWithoutAVerdictAction()

	/**
	 * The latest recorded verdict wins, whatever the order of the actions.
	 *
	 * @return void
	 */
	public function testTheLatestVerdictWins(): void {
		$verdict = $this->trail(
			actions: [
				['action' => 'ontvankelijk', 'recordedAt' => '2026-01-02T10:00:00+00:00', 'actor' => 'late', 'comment' => 'ok'],
				['action' => 'approve', 'recordedAt' => '2026-01-09T10:00:00+00:00', 'actor' => 'noise'],
				['action' => 'niet-ontvankelijk', 'recordedAt' => '2026-01-01T10:00:00+00:00', 'actor' => 'early'],
			]
		)->verdictOn(subject: 's-1');

		self::assertSame(
			expected: ['ontvankelijkheid' => 'ontvankelijk', 'ground' => 'ok', 'decidedBy' => 'late', 'decidedAt' => '2026-01-02T10:00:00+00:00'],
			actual: $verdict
		);
	}//end testTheLatestVerdictWins()

	/**
	 * Of two verdicts recorded at the same moment, the one stored last wins.
	 *
	 * @return void
	 */
	public function testTheLaterStoredVerdictWinsATie(): void {
		$verdict = $this->trail(
			actions: [
				['action' => 'ontvankelijk', 'recordedAt' => '2026-01-01T10:00:00+00:00', 'actor' => 'first'],
				['action' => 'niet-ontvankelijk', 'recordedAt' => '2026-01-01T10:00:00+00:00', 'actor' => 'second'],
			]
		)->verdictOn(subject: 's-1');

		self::assertSame(expected: 'niet-ontvankelijk', actual: $verdict['ontvankelijkheid']);
		self::assertSame(expected: 'second', actual: $verdict['decidedBy']);
	}//end testTheLaterStoredVerdictWinsATie()
}//end class
