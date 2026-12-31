<?php

/**
 * Unit tests for ApprovalRouteFlowCapabilities: the features a compiled route
 * may use, given or read from the installed OpenRegister.
 *
 * @spec openspec/changes/archive/2026-12-07-approval-routes-on-flow-user-tasks/specs/approval-routes/spec.md#requirement-req-arf-009-a-route-that-needs-a-missing-openregister-feature-is-refused-when-saved
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalRouteFlowCapabilities;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Decidiq\Service\ApprovalRouteFlowCapabilities::class)]
class ApprovalRouteFlowCapabilitiesTest extends TestCase {

	public function testGivenFeaturesAreReportedAsIs(): void {
		$capabilities = new ApprovalRouteFlowCapabilities([ApprovalRouteFlowCapabilities::HOLD]);

		$this->assertSame([ApprovalRouteFlowCapabilities::HOLD], $capabilities->offered());
		$this->assertTrue($capabilities->offers(ApprovalRouteFlowCapabilities::HOLD));
		$this->assertFalse($capabilities->offers(ApprovalRouteFlowCapabilities::RETURN_EDGE));
	}//end testGivenFeaturesAreReportedAsIs()

	public function testOpenRegisterOffersOnlyWhatItsCatalogueProves(): void {
		// The test stubs mirror OpenRegister main: an exit router, and task
		// vocabularies without `hold`, `outcome` or a `rule` routing strategy.
		$capabilities = new ApprovalRouteFlowCapabilities();

		$this->assertSame([ApprovalRouteFlowCapabilities::RETURN_EDGE], $capabilities->offered());
		$this->assertTrue($capabilities->offers(ApprovalRouteFlowCapabilities::RETURN_EDGE));
		$this->assertFalse($capabilities->offers(ApprovalRouteFlowCapabilities::HOLD));
		$this->assertFalse($capabilities->offers(ApprovalRouteFlowCapabilities::LAPSE_OUTCOME));
		$this->assertFalse($capabilities->offers(ApprovalRouteFlowCapabilities::PERFORMER_RULE));
	}//end testOpenRegisterOffersOnlyWhatItsCatalogueProves()
	/**
	 * Run in its own process so this task entity, not the shared stub, is the
	 * one OpenRegister answers with: every vocabulary entry maps to a feature.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testEveryCatalogueEntryIsReported(): void {
		eval('namespace OCA\OpenRegister\Db; class Task { public const OUTCOME_BEHAVIOURS = ["hold", "outcome"]; public const ROUTING_STRATEGIES = ["rule"]; }');
		$capabilities = new ApprovalRouteFlowCapabilities();

		$this->assertSame(
			[
				ApprovalRouteFlowCapabilities::RETURN_EDGE,
				ApprovalRouteFlowCapabilities::HOLD,
				ApprovalRouteFlowCapabilities::LAPSE_OUTCOME,
				ApprovalRouteFlowCapabilities::PERFORMER_RULE,
			],
			$capabilities->offered()
		);
	}//end testEveryCatalogueEntryIsReported()

	/**
	 * A task entity without the vocabulary, or with one that is not a list,
	 * offers nothing from it.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testMissingOrMalformedVocabularyOffersNothing(): void {
		eval('namespace OCA\OpenRegister\Db; class Task { public const ROUTING_STRATEGIES = "rule"; }');
		$capabilities = new ApprovalRouteFlowCapabilities();

		$this->assertSame([ApprovalRouteFlowCapabilities::RETURN_EDGE], $capabilities->offered());
		$this->assertFalse($capabilities->offers(ApprovalRouteFlowCapabilities::PERFORMER_RULE));
	}//end testMissingOrMalformedVocabularyOffersNothing()
}//end class
