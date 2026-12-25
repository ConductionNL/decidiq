<?php

/**
 * Edge-case tests for OnboardingStepRules.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\OnboardingStepRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A step type that is not text, and a step that is not an array.
 */
#[CoversClass(\OCA\Decidiq\Service\OnboardingStepRules::class)]
class OnboardingStepRulesCoverageTest extends TestCase {

	/**
	 * A step type that is not text reads as none.
	 *
	 * @return void
	 */
	public function testANonTextStepTypeReadsAsNone(): void {
		$rules = new OnboardingStepRules();

		self::assertSame('', $rules->stepTypeOf(step: ['stepType' => ['revoke-groups']]));
		self::assertSame('revoke-groups', $rules->stepTypeOf(step: ['stepType' => 'revoke-groups']));
	}//end testANonTextStepTypeReadsAsNone()

	/**
	 * A malformed step in the checklist counts as open.
	 *
	 * @return void
	 */
	public function testAMalformedStepIsNeverSettled(): void {
		$rules = new OnboardingStepRules();

		self::assertFalse($rules->noStepOpen(kind: 'onboarding', steps: [['status' => 'completed'], 'completed']));
		self::assertTrue($rules->noStepOpen(kind: 'onboarding', steps: [['status' => 'completed']]));
	}//end testAMalformedStepIsNeverSettled()
}//end class
