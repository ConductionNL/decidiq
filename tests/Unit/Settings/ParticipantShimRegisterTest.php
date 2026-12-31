<?php

/**
 * The deprecated Participant shim as the merged register ships it.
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
 * @spec openspec/specs/participant-crud/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for the Participant shim of participant-crud.
 *
 * @spec openspec/specs/participant-crud/spec.md
 */
class ParticipantShimRegisterTest extends TestCase {

	/**
	 * Scenario: Participant marked deprecated. The description says so and
	 * names Person + Membership as the canonical model.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/participant-crud/spec.md#requirement-req-pcr-010-participant-schema-deprecated-in-favour-of-person-membership
	 */
	public function testParticipantIsMarkedDeprecatedInFavourOfPersonAndMembership(): void {
		$description = (string)(MergedRegisterSchema::forSlug(slug: 'participant')['description'] ?? '');

		self::assertStringStartsWith('DEPRECATED', $description);
		self::assertStringContainsString('Person + Membership', $description);

	}//end testParticipantIsMarkedDeprecatedInFavourOfPersonAndMembership()

	/**
	 * Scenario: Participant shim still resolvable. The schema stays in the
	 * register, so quorum and vote-casting reads keep working.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/participant-crud/spec.md#requirement-req-pcr-010-participant-schema-deprecated-in-favour-of-person-membership
	 */
	public function testParticipantSchemaIsStillShipped(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'participant');

		self::assertNotSame([], $schema);
		self::assertArrayHasKey('displayName', $schema['properties']);

	}//end testParticipantSchemaIsStillShipped()

	/**
	 * Scenario: Participant's description names its exact remaining consumers.
	 * Four are named, and the two retargeted schemas no longer reference it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/participant-crud/spec.md#requirement-req-pcr-010-participant-schema-deprecated-in-favour-of-person-membership
	 */
	public function testParticipantNamesExactlyItsRemainingConsumers(): void {
		$description = (string)MergedRegisterSchema::forSlug(slug: 'participant')['description'];

		foreach (['Meeting quorum aggregation', 'VotingService:resolveParticipantUuid', 'Vote.participant', 'EngagementRecord.participant'] as $consumer) {
			self::assertStringContainsString($consumer, $description);
		}

		self::assertStringContainsString('no longer reference Participant', $description);

		$referenced = [];
		foreach (['conflict-of-interest', 'proxy-authorization'] as $slug) {
			$schema = MergedRegisterSchema::forSlug(slug: $slug);
			self::assertNotSame([], $schema, $slug);
			foreach ($schema['properties'] as $name => $property) {
				if (($property['$ref'] ?? null) === 'Participant') {
					$referenced[] = $slug . '.' . $name;
				}
			}
		}

		self::assertSame([], $referenced);

	}//end testParticipantNamesExactlyItsRemainingConsumers()

}//end class
