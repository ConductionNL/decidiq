<?php

/**
 * Tests: a decision's available transitions and its body's process-template policy.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Kernel\Contracts\DecisionTransitionGuardInterface;
use OCA\Decidiq\Lifecycle\DecisionTransitionGuard;
use OCA\Decidiq\Service\DecisionContextResolver;
use OCA\Decidiq\Service\DecisionTransitionOptions;
use OCA\Decidiq\Service\ProcessTemplateService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The transitions the detail view lists for a decision.
 */
#[CoversClass(DecisionTransitionOptions::class)]
#[UsesClass(DecisionTransitionGuard::class)]
#[UsesClass(DecisionContextResolver::class)]
class DecisionTransitionOptionsTest extends TestCase {
	/**
	 * Options over the real guard, with the given template service.
	 *
	 * @param ProcessTemplateService $templates The template service.
	 *
	 * @return DecisionTransitionOptions
	 */
	private function options(ProcessTemplateService $templates): DecisionTransitionOptions {
		return new DecisionTransitionOptions(
			transitionGuard: new DecisionTransitionGuard(),
			contextResolver: new DecisionContextResolver(logger: new NullLogger()),
			objectService: $this->createStub(type: ObjectServiceInterface::class),
			templateService: $templates
		);
	}//end options()

	/**
	 * A draft decision without a body lists the guard's actions, each with its target state.
	 *
	 * @return void
	 */
	public function testADraftDecisionListsTheGuardsActions(): void {
		$guard   = new DecisionTransitionGuard();
		$options = $this->options(templates: $this->createStub(type: ProcessTemplateService::class));

		$result = $options->forDecision(decision: ['lifecycle' => 'draft']);

		$this->assertTrue(condition: $result['success']);
		$this->assertSame(expected: 'draft', actual: $result['lifecycle']);
		$this->assertSame(expected: DecisionContextResolver::UNRESOLVED_DOMAIN, actual: $result['domain']);
		$this->assertSame(expected: DecisionTransitionGuardInterface::STATES, actual: $result['states']);
		$this->assertSame(expected: $guard->isWithdrawable(lifecycle: 'draft'), actual: $result['withdrawable']);

		$expected = $guard->getAvailableActions(currentLifecycle: 'draft', domain: $result['domain'], policyOverride: null);
		$this->assertNotSame(expected: [], actual: $expected);
		$this->assertSame(expected: $expected, actual: array_column($result['actions'], 'action'));
		foreach ($result['actions'] as $action) {
			$this->assertSame(expected: ($guard->resolveTransition(action: $action['action'])['to'] ?? ''), actual: $action['to']);
			$this->assertIsBool(actual: $action['chairOnly']);
		}
	}//end testADraftDecisionListsTheGuardsActions()

	/**
	 * A decision without a lifecycle is read as a draft.
	 *
	 * @return void
	 */
	public function testAMissingLifecycleIsADraft(): void {
		$result = $this->options(templates: $this->createStub(type: ProcessTemplateService::class))->forDecision(decision: []);

		$this->assertSame(expected: 'draft', actual: $result['lifecycle']);
	}//end testAMissingLifecycleIsADraft()

	/**
	 * The policy comes from the decision's body, and there is none without a body.
	 *
	 * @return void
	 */
	public function testThePolicyComesFromTheBodysTemplate(): void {
		$templates = $this->createMock(type: ProcessTemplateService::class);
		$templates->expects($this->once())->method('resolvePolicyForBody')->with('body-1')->willReturn(['domain' => 'x']);
		$options = $this->options(templates: $templates);

		$this->assertSame(expected: ['domain' => 'x'], actual: $options->policyOverride(decision: ['governanceBody' => 'body-1'], meeting: null));
		$this->assertNull(actual: $options->policyOverride(decision: [], meeting: null));
	}//end testThePolicyComesFromTheBodysTemplate()

	/**
	 * The answer when transitions cannot be listed carries the reason and no actions.
	 *
	 * @return void
	 */
	public function testNoneCarriesTheReason(): void {
		$result = $this->options(templates: $this->createStub(type: ProcessTemplateService::class))->none(message: 'Not found.');

		$this->assertFalse(condition: $result['success']);
		$this->assertNull(actual: $result['lifecycle']);
		$this->assertSame(expected: [], actual: $result['actions']);
		$this->assertFalse(condition: $result['withdrawable']);
		$this->assertSame(expected: 'Not found.', actual: $result['message']);
	}//end testNoneCarriesTheReason()
}//end class
