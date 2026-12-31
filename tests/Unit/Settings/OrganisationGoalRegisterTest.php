<?php

/**
 * The goal as the register ships it: required fields, lifecycle, rollups and links.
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
 * @spec openspec/specs/organisation-goals/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for organisation-goals.
 *
 * @spec openspec/specs/organisation-goals/spec.md
 */
class OrganisationGoalRegisterTest extends TestCase {

	private const BODY = '0b1c2d3e-0000-4000-8000-000000000003';

	/**
	 * A goal payload that fits the schema.
	 *
	 * @param array<string,mixed> $extra Extra properties.
	 *
	 * @return array<string,mixed> The payload.
	 */
	private static function goal(array $extra=[]): array {
		return array_merge(
			[
				'title'       => 'Duurzame omzetgroei 2028',
				'description' => 'Structurele groei',
				'horizon'     => 'annual',
				'body'        => self::BODY,
				'deadline'    => '2027-01-01',
				'status'      => 'draft',
			],
			$extra
		);

	}//end goal()

	/**
	 * Whether the lifecycle declares a transition.
	 *
	 * @param string $from Source state.
	 * @param string $to   Target state.
	 *
	 * @return bool True when declared.
	 */
	private static function declared(string $from, string $to): bool {
		$lifecycle = MergedRegisterSchema::forSlug(slug: 'goal')['x-openregister-lifecycle'];
		return in_array(['from' => $from, 'to' => $to], $lifecycle['transitions'], true);

	}//end declared()

	/**
	 * Scenario: Creating a minimal goal. The minimal payload fits, the initial
	 * lifecycle state is draft, and omitting title, body or deadline is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/organisation-goals/spec.md
	 */
	public function testAMinimalGoalFitsAndStartsAsDraft(): void {
		self::assertSame([], MergedRegisterSchema::violations(slug: 'goal', payload: self::goal()));
		self::assertSame('draft', MergedRegisterSchema::forSlug(slug: 'goal')['x-openregister-lifecycle']['initial']);
		foreach (['title', 'body', 'deadline'] as $field) {
			$payload = self::goal();
			unset($payload[$field]);
			self::assertContains('missing required property ' . $field, MergedRegisterSchema::violations(slug: 'goal', payload: $payload), $field);
		}

	}//end testAMinimalGoalFitsAndStartsAsDraft()

	/**
	 * Scenario: Goal horizon spans every planning cadence. Multi-year, annual and
	 * quarterly are all enum values.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/organisation-goals/spec.md
	 */
	public function testTheHorizonSpansEveryCadence(): void {
		foreach (['multi-year', 'annual', 'quarterly'] as $horizon) {
			self::assertSame([], MergedRegisterSchema::violations(slug: 'goal', payload: self::goal(['horizon' => $horizon])), $horizon);
		}

		self::assertContains('horizon is not one of the enum values', MergedRegisterSchema::violations(slug: 'goal', payload: self::goal(['horizon' => 'weekly'])));

	}//end testTheHorizonSpansEveryCadence()

	/**
	 * Scenario: Goal without a named owner is still valid. The owner is nullable
	 * and not required.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/organisation-goals/spec.md
	 */
	public function testAGoalWithoutAnOwnerIsValid(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'goal');

		self::assertNotContains('owner', $schema['required']);
		self::assertTrue($schema['properties']['owner']['nullable']);
		self::assertSame([], MergedRegisterSchema::violations(slug: 'goal', payload: self::goal()));

	}//end testAGoalWithoutAnOwnerIsValid()

	/**
	 * Scenario: Guarded transition. active to draft is not declared, active to
	 * achieved is.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/organisation-goals/spec.md
	 */
	public function testOnlyDeclaredTransitionsAreAllowed(): void {
		self::assertFalse(self::declared(from: 'active', to: 'draft'));
		self::assertTrue(self::declared(from: 'active', to: 'achieved'));

	}//end testOnlyDeclaredTransitionsAreAllowed()

	/**
	 * Scenario: Terminal state has no outgoing transition. Nothing leaves achieved
	 * or abandoned.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/organisation-goals/spec.md
	 */
	public function testTerminalStatesHaveNoOutgoingTransition(): void {
		$lifecycle = MergedRegisterSchema::forSlug(slug: 'goal')['x-openregister-lifecycle'];

		self::assertSame(['achieved', 'abandoned'], $lifecycle['terminal']);
		foreach ($lifecycle['transitions'] as $transition) {
			self::assertNotContains($transition['from'], $lifecycle['terminal']);
		}

	}//end testTerminalStatesHaveNoOutgoingTransition()

	/**
	 * Scenarios: Progress reflects linked commitments and linked action items. The
	 * total counts every linked object and the settled count narrows by lifecycle disposed
	 * or taskStatus completed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/organisation-goals/spec.md
	 */
	public function testProgressCountsLinkedCommitmentsAndActionItems(): void {
		$refs = MergedRegisterSchema::forSlug(slug: 'goal')['x-openregister-aggregate-refs'];

		self::assertSame(['goal' => '@self.id'], $refs['linkedCommitmentCount']['filters']);
		self::assertSame(['goal' => '@self.id', 'lifecycle' => 'disposed'], $refs['settledCommitmentCount']['filters']);
		self::assertSame(['goal' => '@self.id'], $refs['linkedActionItemCount']['filters']);
		self::assertSame(['goal' => '@self.id', 'taskStatus' => 'completed'], $refs['completedActionItemCount']['filters']);

	}//end testProgressCountsLinkedCommitmentsAndActionItems()

	/**
	 * Scenarios: Department goal cascades; Multi-level cascade is out of scope. The
	 * parent link is nullable and childGoalCount counts only goals whose parentGoal is this goal.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/organisation-goals/spec.md
	 */
	public function testTheCascadeIsSingleLevel(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'goal');

		self::assertTrue($schema['properties']['parentGoal']['nullable']);
		self::assertSame('Goal', $schema['properties']['parentGoal']['$ref']);
		self::assertSame('goal', $schema['x-openregister-aggregate-refs']['childGoalCount']['schema']);
		self::assertSame(['parentGoal' => '@self.id'], $schema['x-openregister-aggregate-refs']['childGoalCount']['filters']);

	}//end testTheCascadeIsSingleLevel()

	/**
	 * Scenario: Commitment linked to a goal. The commitment's goal reference is
	 * optional, so a commitment from before the change stays valid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/organisation-goals/spec.md
	 */
	public function testACommitmentMayReferenceAGoal(): void {
		$commitment = MergedRegisterSchema::forSlug(slug: 'governance-commitment');

		self::assertSame('Goal', $commitment['properties']['goal']['$ref']);
		self::assertTrue($commitment['properties']['goal']['nullable']);
		self::assertNotContains('goal', $commitment['required']);

	}//end testACommitmentMayReferenceAGoal()

}//end class
