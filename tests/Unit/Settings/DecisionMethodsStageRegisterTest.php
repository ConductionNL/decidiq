<?php

/**
 * Decision-methods stages as the merged register accepts them: advice and
 * chair-register resolve a stage without a ballot.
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
 * @spec openspec/specs/decision-methods/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for the ballot-free decision methods.
 *
 * @spec openspec/specs/decision-methods/spec.md
 */
class DecisionMethodsStageRegisterTest extends TestCase {

	/**
	 * A stage of the route, before its method is chosen.
	 *
	 * @param array<string, mixed> $fields The method fields.
	 *
	 * @return array<string, mixed>
	 */
	private static function stage(array $fields): array {
		return $fields + [
			'sequence' => 2,
			'stageType' => 'advisory',
			'status' => 'active',
			'decisionMakerType' => 'body',
			'label' => 'Raadscommissie Ruimte',
			'assignedBody' => 'body-commissie-ruimte',
		];
	}//end stage()

	/**
	 * Scenario: An advice stage needs no mechanism relation. A method=advice stage
	 * with no votingRound, registeredBy or signedDocument fits the schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-methods/spec.md
	 */
	public function testAnAdviceStageNeedsNoMechanismRelation(): void {
		$payload = self::stage(['method' => 'advice']);

		self::assertSame([], MergedRegisterSchema::violations(slug: 'decision-stage', payload: $payload));
		$required = (MergedRegisterSchema::forSlug(slug: 'decision-stage')['required'] ?? []);
		foreach (['votingRound', 'registeredBy', 'signedDocument'] as $mechanism) {
			self::assertNotContains($mechanism, $required, $mechanism . ' must not be required of every stage');
		}

	}//end testAnAdviceStageNeedsNoMechanismRelation()

	/**
	 * A vote stage without a voting round is incomplete: the register records the
	 * rule as a validation note on the method and, by design, does not make the
	 * relation a required property, so a stage is "flagged" against the note.
	 *
	 * @spec openspec/specs/decision-methods/spec.md#scenario-a-vote-stage-without-a-voting-round-is-incomplete
	 *
	 * @return void
	 */
	public function testAVoteStageNamesItsRequiredMechanismInTheValidationNote(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'decision-stage');
		$note   = (string)($schema['properties']['method']['description'] ?? '');

		self::assertStringContainsString('vote⇒votingRound', $note);
		self::assertStringContainsString('chair-register⇒registeredBy', $note);
		self::assertStringContainsString('signature⇒signedDocument', $note);
		self::assertStringContainsString('advice and manual require no mechanism relation', $note);

		$vote = self::stage(['method' => 'vote', 'stageType' => 'decisive']);
		self::assertArrayNotHasKey('votingRound', $vote);
		self::assertContains('vote', $schema['properties']['method']['enum']);
		self::assertArrayHasKey('votingRound', $schema['properties'], 'the relation the note names exists on the stage');
	}//end testAVoteStageNamesItsRequiredMechanismInTheValidationNote()

	/**
	 * Scenario: Advisory body produces a non-binding advice. The body records
	 * outcome=advised on its advice stage with no ballot, and the schema derives
	 * no outcome of its own.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-methods/spec.md
	 */
	public function testAnAdvisoryBodyRecordsANonBindingAdvice(): void {
		$payload = self::stage(['method' => 'advice', 'status' => 'decided', 'outcome' => 'advised', 'decidedAt' => '2026-03-20T14:00:00Z']);
		$schema = MergedRegisterSchema::forSlug(slug: 'decision-stage');

		self::assertSame([], MergedRegisterSchema::violations(slug: 'decision-stage', payload: $payload));
		self::assertArrayNotHasKey('votingRound', $payload);
		self::assertArrayNotHasKey('x-openregister-calculations', $schema, 'the advice is recorded, never derived');

	}//end testAnAdvisoryBodyRecordsANonBindingAdvice()

	/**
	 * Scenario: Chair registers a consensus outcome directly. A chair-register
	 * stage is decided with outcome=adopted, the chair in registeredBy (a Person)
	 * and decidedAt stamped, without a voting round.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-methods/spec.md
	 */
	public function testTheChairRegistersAConsensusOutcomeDirectly(): void {
		$payload = self::stage(
			[
				'method' => 'chair-register',
				'stageType' => 'decisive',
				'status' => 'decided',
				'outcome' => 'adopted',
				'registeredBy' => 'person-chair',
				'decidedAt' => '2026-03-20T14:00:00Z',
			]
		);
		$schema = MergedRegisterSchema::forSlug(slug: 'decision-stage');

		self::assertSame([], MergedRegisterSchema::violations(slug: 'decision-stage', payload: $payload));
		self::assertSame('Person', $schema['properties']['registeredBy']['$ref']);
		self::assertContains('chair-register', $schema['properties']['method']['enum']);
		self::assertArrayNotHasKey('votingRound', $payload, 'no ballot');

	}//end testTheChairRegistersAConsensusOutcomeDirectly()
}//end class
