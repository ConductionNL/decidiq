<?php

/**
 * The decision-methods vocabulary as the merged register ships it.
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
 * A decision stage's method is one of five coarse values; vote variants and
 * signing live on their own objects, not in that enum.
 *
 * @spec openspec/specs/decision-methods/spec.md
 */
class DecisionMethodsRegisterTest extends TestCase {

	/**
	 * Scenario: Method enum offers the five coarse methods.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-methods/spec.md
	 */
	public function testTheMethodEnumHoldsExactlyTheFiveCoarseMethods(): void {
		$method = MergedRegisterSchema::forSlug(slug: 'decision-stage')['properties']['method'];

		self::assertSame(expected: ['manual', 'vote', 'signature', 'chair-register', 'advice'], actual: $method['enum']);
		self::assertSame(expected: 'manual', actual: $method['default']);
		self::assertNotContains(needle: 'sign', haystack: $method['enum']);

	}//end testTheMethodEnumHoldsExactlyTheFiveCoarseMethods()

	/**
	 * Scenario: Anonymous vote is expressed via VotingRound, not a new method
	 * value. The secret ballot is a boolean on the voting round the stage
	 * links to, and the stage's method enum carries no secret or anonymous value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-methods/spec.md
	 */
	public function testASecretBallotLivesOnTheVotingRound(): void {
		$stage = MergedRegisterSchema::forSlug(slug: 'decision-stage');
		$round = MergedRegisterSchema::forSlug(slug: 'voting-round');

		self::assertSame(expected: 'voting-round', actual: $stage['properties']['votingRound']['$ref']);
		self::assertSame(expected: 'boolean', actual: $round['properties']['isSecret']['type']);
		foreach ($stage['properties']['method']['enum'] as $value) {
			self::assertDoesNotMatchRegularExpression(pattern: '/secret|anonym|personal|general/i', string: $value);
		}

		self::assertSame(expected: [], actual: self::methodRefusals(method: 'vote'));
		self::assertNotSame(expected: [], actual: self::methodRefusals(method: 'secret-vote'));

	}//end testASecretBallotLivesOnTheVotingRound()

	/**
	 * Scenario: Signature is available regardless of mode. `signature` is a
	 * value of the shared decision-stage method, and its mechanism relation
	 * points at a plain digital document, not at a corporate-only board schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-methods/spec.md
	 */
	public function testSignatureNeedsNoCorporateOnlySchema(): void {
		$stage = MergedRegisterSchema::forSlug(slug: 'decision-stage');

		self::assertContains(needle: 'signature', haystack: $stage['properties']['method']['enum']);
		self::assertSame(expected: 'digital-document', actual: $stage['properties']['signedDocument']['$ref']);
		foreach ($stage['properties'] as $name => $property) {
			self::assertStringStartsNotWith(prefix: 'board-', string: (string)($property['$ref'] ?? ''), message: $name . ' needs a board schema');
		}

		self::assertNotSame(expected: [], actual: MergedRegisterSchema::forSlug(slug: 'digital-document'));

	}//end testSignatureNeedsNoCorporateOnlySchema()

	/**
	 * What the shipped decision-stage schema refuses about a method value.
	 *
	 * @param string $method The method value.
	 *
	 * @return list<string>
	 */
	private static function methodRefusals(string $method): array {
		return array_values(
			array_filter(
				MergedRegisterSchema::violations(slug: 'decision-stage', payload: ['method' => $method]),
				static fn (string $line): bool => str_contains($line, 'method')
			)
		);

	}//end methodRefusals()
}//end class
