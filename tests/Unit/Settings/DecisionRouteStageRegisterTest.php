<?php

/**
 * The decision stage as the register ships it: assignment, method and progress.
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
 * @spec openspec/specs/decision-route/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for the decision-route stage shape.
 *
 * @spec openspec/specs/decision-route/spec.md
 */
class DecisionRouteStageRegisterTest extends TestCase {

	/**
	 * Scenario: A decision carries an ordered route of stages. Each stage has a
	 * 1-based sequence, its own stageType, status and outcome, and points at its decision.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-route/spec.md
	 */
	public function testAStageIsOrderedAndOwnedByOneDecision(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'decision-stage');

		self::assertSame('integer', $schema['properties']['sequence']['type']);
		self::assertSame(1, $schema['properties']['sequence']['minimum']);
		self::assertSame('Decision', $schema['properties']['decision']['$ref']);
		foreach (['stageType', 'status', 'outcome'] as $field) {
			self::assertArrayHasKey($field, $schema['properties'], $field);
		}

	}//end testAStageIsOrderedAndOwnedByOneDecision()

	/**
	 * Scenario: A decision with no stages remains valid. The relation sits on the
	 * stage, so the decision schema does not require any stage.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-route/spec.md
	 */
	public function testADecisionDoesNotRequireStages(): void {
		$decision = MergedRegisterSchema::forSlug(slug: 'decision');

		self::assertNotEmpty($decision);
		self::assertNotContains('route', ($decision['required'] ?? []));
		self::assertNotContains('currentStage', ($decision['required'] ?? []));

	}//end testADecisionDoesNotRequireStages()

	/**
	 * Scenario: Stage assigned to a governance body. The body is the discriminator
	 * value, assignedBody references governance-body and assignedPerson stays empty.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-route/spec.md
	 */
	public function testAStageCanBeAssignedToAGovernanceBody(): void {
		$schema  = MergedRegisterSchema::forSlug(slug: 'decision-stage');
		$payload = [
			'sequence'          => 1,
			'stageType'         => 'decisive',
			'status'            => 'pending',
			'decisionMakerType' => 'body',
			'label'             => 'Gemeenteraad Amsterdam',
			'assignedBody'      => '0b1c2d3e-0000-4000-8000-000000000001',
		];

		self::assertSame('governance-body', $schema['properties']['assignedBody']['$ref']);
		self::assertSame([], MergedRegisterSchema::violations(slug: 'decision-stage', payload: $payload));
		self::assertArrayNotHasKey('assignedPerson', $payload);

	}//end testAStageCanBeAssignedToAGovernanceBody()

	/**
	 * Scenario: Stage assigned to an individual person. assignedPerson is a plain
	 * user id string, not a uuid reference.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-route/spec.md
	 */
	public function testAStageCanBeAssignedToAPersonByUserId(): void {
		$schema  = MergedRegisterSchema::forSlug(slug: 'decision-stage');
		$payload = [
			'sequence'          => 2,
			'stageType'         => 'ratifying',
			'status'            => 'pending',
			'decisionMakerType' => 'person',
			'label'             => 'Chair registers the outcome',
			'assignedPerson'    => 'anouk.bakker',
		];

		self::assertArrayNotHasKey('$ref', $schema['properties']['assignedPerson']);
		self::assertArrayNotHasKey('format', $schema['properties']['assignedPerson']);
		self::assertSame([], MergedRegisterSchema::violations(slug: 'decision-stage', payload: $payload));

	}//end testAStageCanBeAssignedToAPersonByUserId()

	/**
	 * Scenario: A route step that names a person by user id instantiates. The stage
	 * stores the user id such as annemiek.vos as assignedPerson.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-route/spec.md
	 */
	public function testAUserIdIsAcceptedAsAssignedPerson(): void {
		$payload = [
			'sequence'          => 1,
			'stageType'         => 'endorsement',
			'status'            => 'pending',
			'decisionMakerType' => 'person',
			'label'             => 'Parafering',
			'assignedPerson'    => 'annemiek.vos',
		];

		self::assertSame([], MergedRegisterSchema::violations(slug: 'decision-stage', payload: $payload));

	}//end testAUserIdIsAcceptedAsAssignedPerson()

	/**
	 * Scenario: A C4 route stage gains a resolution mechanism. A vote stage carries
	 * a votingRound relation to the round that resolves it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-route/spec.md
	 */
	public function testAVoteStageRelatesToItsVotingRound(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'decision-stage');

		self::assertContains('vote', $schema['properties']['method']['enum']);
		self::assertSame('voting-round', $schema['properties']['votingRound']['$ref']);

	}//end testAVoteStageRelatesToItsVotingRound()

	/**
	 * Scenario: The sign method value is renamed to signature. The enum has
	 * signature and no longer has sign.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-route/spec.md
	 */
	public function testTheSignMethodIsRenamedToSignature(): void {
		$enum = MergedRegisterSchema::forSlug(slug: 'decision-stage')['properties']['method']['enum'];

		self::assertContains('signature', $enum);
		self::assertNotContains('sign', $enum);

	}//end testTheSignMethodIsRenamedToSignature()

	/**
	 * Scenario: Stage progresses pending to active to decided. The status enum
	 * holds the four states, starts at pending, and an adopted outcome is a valid value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-route/spec.md
	 */
	public function testAStageStartsPendingAndCanEndDecidedAdopted(): void {
		$props = MergedRegisterSchema::forSlug(slug: 'decision-stage')['properties'];

		self::assertSame('pending', $props['status']['default']);
		self::assertSame(['pending', 'active', 'decided', 'skipped'], $props['status']['enum']);
		self::assertContains('adopted', $props['outcome']['enum']);
		self::assertArrayHasKey('decidedAt', $props);

	}//end testAStageStartsPendingAndCanEndDecidedAdopted()

	/**
	 * Scenario: Upstream outcome skips a downstream stage. Skipped is a status and
	 * a stage that is skipped carries a null outcome (the outcome is nullable).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-route/spec.md
	 */
	public function testASkippedStageHasNoOutcome(): void {
		$props = MergedRegisterSchema::forSlug(slug: 'decision-stage')['properties'];

		self::assertContains('skipped', $props['status']['enum']);
		self::assertTrue($props['outcome']['nullable']);

	}//end testASkippedStageHasNoOutcome()

	/**
	 * Scenarios: Municipal decision routed across ambtelijk and politiek bodies;
	 * Corporate decision routed MT, RvB, RvC. Stages of the types preparatory,
	 * advisory, decisive and ratifying each fit the schema with a different body.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-route/spec.md
	 */
	public function testARouteCanSpanSeveralBodiesWithDifferentStageTypes(): void {
		$route = [
			[1, 'preparatory', 'college'],
			[2, 'advisory', 'commissie'],
			[3, 'decisive', 'raad'],
			[4, 'ratifying', 'rvc'],
		];
		$bodies = [];
		foreach ($route as [$sequence, $stageType, $body]) {
			$payload = [
				'sequence'          => $sequence,
				'stageType'         => $stageType,
				'status'            => 'pending',
				'decisionMakerType' => 'body',
				'label'             => $body,
				'assignedBody'      => '0b1c2d3e-0000-4000-8000-00000000000' . $sequence,
			];
			self::assertSame([], MergedRegisterSchema::violations(slug: 'decision-stage', payload: $payload), $stageType);
			$bodies[] = $payload['assignedBody'];
		}

		self::assertCount(4, array_unique($bodies));

	}//end testARouteCanSpanSeveralBodiesWithDifferentStageTypes()

}//end class
