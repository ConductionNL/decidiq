<?php

/**
 * Tests for ConfidentialityRestrictions::isDecisionRestricted().
 *
 * @category  Test
 * @package   OCA\Decidiq\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/decidiq
 *
 * @spec openspec/specs/public-publication/spec.md#requirement-a-decision-under-a-confidentiality-restriction-is-never-published
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\ConfidentialityUnreadableException;
use OCA\Decidiq\Service\ConfidentialityRestrictions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Pins how a decision's confidentiality restrictions are read and judged.
 */
class ConfidentialityRestrictionsTest extends TestCase {

	/**
	 * A restrictions reader over the given findAll() answer.
	 *
	 * @param mixed      $answer  What findAll() returns.
	 * @param array|null $configs Captures each findAll() config.
	 *
	 * @return ConfidentialityRestrictions
	 */
	private function restrictions(mixed $answer, ?array &$configs = null): ConfidentialityRestrictions {
		$configs = [];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			static function (...$args) use ($answer, &$configs): mixed {
				$configs[] = $args;
				if ($answer instanceof RuntimeException) {
					throw $answer;
				}

				return $answer;
			}
		);
		return new ConfidentialityRestrictions($objects);

	}//end restrictions()

	/**
	 * Rows wrapped in a results envelope are judged too, and the read is
	 * narrowed to decision-scoped restrictions on this decision, unscoped.
	 *
	 * @return void
	 */
	public function testARestrictionInAResultsEnvelopeKeepsTheDecisionBack(): void {
		$configs = [];
		$reader = $this->restrictions(
			['results' => [['targetDecision' => 'decision-1', 'lifecycle' => 'imposed']], 'total' => 1],
			$configs
		);

		$this->assertTrue($reader->isDecisionRestricted('decision-1'));
		$this->assertSame(
			[
				[
					'filters' => [
						'register' => 'decidiq',
						'schema' => 'confidentiality-restriction',
						'scope' => 'decision',
						'targetDecision' => 'decision-1',
					],
				],
				false,
				false,
			],
			$configs[0]
		);

	}//end testARestrictionInAResultsEnvelopeKeepsTheDecisionBack()

	/**
	 * Only an imposed or ratified restriction on this very decision counts;
	 * entities are read through their serialisation.
	 *
	 * @return void
	 */
	public function testOnlyAnActiveRestrictionOnThisDecisionCounts(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('r-3');
		$entity->setObject(['targetDecision' => 'decision-1', 'lifecycle' => 'ratified']);

		$this->assertFalse(
			$this->restrictions(
				[
					['targetDecision' => 'decision-2', 'lifecycle' => 'imposed'],
					['targetDecision' => 'decision-1', 'lifecycle' => 'lifted'],
					['targetDecision' => 'decision-1'],
					'not a row',
				]
			)->isDecisionRestricted('decision-1')
		);
		$this->assertTrue($this->restrictions([$entity])->isDecisionRestricted('decision-1'));

	}//end testOnlyAnActiveRestrictionOnThisDecisionCounts()

	/**
	 * A failing read refuses publication instead of reading as "no restriction".
	 *
	 * @return void
	 */
	public function testAnUnreadableRestrictionListRefuses(): void {
		$this->expectException(ConfidentialityUnreadableException::class);

		$this->restrictions(new RuntimeException('register down'))->isDecisionRestricted('decision-1');

	}//end testAnUnreadableRestrictionListRefuses()
}//end class
