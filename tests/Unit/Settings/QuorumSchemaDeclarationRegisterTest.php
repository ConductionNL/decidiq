<?php

/**
 * The meeting's quorum aggregations and calculation as the merged register ships them.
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
 * @spec openspec/specs/quorum-schema-declaration/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for quorum-schema-declaration.
 *
 * @spec openspec/specs/quorum-schema-declaration/spec.md
 */
class QuorumSchemaDeclarationRegisterTest extends TestCase {

	/**
	 * The meeting schema's aggregation named $name.
	 *
	 * @param string $name Aggregation name.
	 *
	 * @return array<string,mixed> The aggregation, or [] when absent.
	 */
	private static function aggregation(string $name): array {
		return (MergedRegisterSchema::forSlug(slug: 'meeting')['x-openregister-aggregations'][$name] ?? []);

	}//end aggregation()

	/**
	 * Scenario: totalParticipantCount aggregation present. A count over
	 * Participant, filtered on the meeting's own governance body.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quorum-schema-declaration/spec.md
	 */
	public function testTotalParticipantCountCountsTheBodysParticipants(): void {
		self::assertSame(
			expected: [
				'metric' => 'count',
				'schema' => 'Participant',
				'filter' => ['governanceBody' => '@self.governanceBody'],
			],
			actual: self::aggregation(name: 'totalParticipantCount')
		);

	}//end testTotalParticipantCountCountsTheBodysParticipants()

	/**
	 * Scenario: presentParticipantCount aggregation present. The same count,
	 * narrowed to participants whose attendance is present.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quorum-schema-declaration/spec.md
	 */
	public function testPresentParticipantCountAlsoFiltersOnPresence(): void {
		self::assertSame(
			expected: [
				'metric' => 'count',
				'schema' => 'Participant',
				'filter' => [
					'governanceBody'   => '@self.governanceBody',
					'attendanceStatus' => 'present',
				],
			],
			actual: self::aggregation(name: 'presentParticipantCount')
		);

	}//end testPresentParticipantCountAlsoFiltersOnPresence()

	/**
	 * Scenario: quorumPercentage calculation present and guarded. It is a
	 * number, computed only while totalParticipantCount is above zero, and null
	 * otherwise, so it never divides by zero.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quorum-schema-declaration/spec.md
	 */
	public function testQuorumPercentageIsANumberGuardedAgainstZeroParticipants(): void {
		$calculation = (MergedRegisterSchema::forSlug(slug: 'meeting')['x-openregister-calculations']['quorumPercentage'] ?? []);

		self::assertSame(expected: 'number', actual: ($calculation['type'] ?? null));
		$branches = $calculation['expression']['if'];
		self::assertSame(expected: ['gt' => [['prop' => '@aggregate.totalParticipantCount'], 0]], actual: $branches[0]);
		self::assertSame(
			expected: [['prop' => '@aggregate.presentParticipantCount'], ['prop' => '@aggregate.totalParticipantCount']],
			actual: $branches[1]['*'][0]['/']
		);
		self::assertNull(actual: $branches[2]);

	}//end testQuorumPercentageIsANumberGuardedAgainstZeroParticipants()

	/**
	 * Scenario: quorumWith boolean present. A boolean that is true when no
	 * quorum is required, or when the present count reaches the required one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/quorum-schema-declaration/spec.md
	 */
	public function testQuorumWithIsABooleanTrueWhenNoQuorumIsRequiredOrPresenceReachesIt(): void {
		$calculation = (MergedRegisterSchema::forSlug(slug: 'meeting')['x-openregister-calculations']['quorumWith'] ?? []);

		self::assertSame(expected: 'boolean', actual: ($calculation['type'] ?? null));
		self::assertSame(
			expected: [
				'or' => [
					['eq' => [['prop' => 'quorumRequired'], null]],
					['gte' => [['prop' => '@aggregate.presentParticipantCount'], ['prop' => 'quorumRequired']]],
				],
			],
			actual: ($calculation['expression'] ?? null)
		);

	}//end testQuorumWithIsABooleanTrueWhenNoQuorumIsRequiredOrPresenceReachesIt()

}//end class
