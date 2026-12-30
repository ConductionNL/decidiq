<?php

/**
 * Register test: the example sets seed idempotently, and the decision keeps its mail and publication fields.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Settings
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

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The seed objects of the shipped example sets carry a unique slug each, the sets together
 * carry enough governance bodies and meetings, and the decision schema keeps the fields the
 * mail linking and the publication scenarios of the data-model spec rely on.
 *
 * @spec openspec/specs/schemas-and-data-model/spec.md
 */
class SeedMailAndPublicationRegisterTest extends TestCase {

	/**
	 * Every seed object of every example set, grouped by schema slug.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 */
	private static function seedsPerSet(): array {
		$files = (glob(pattern: __DIR__ . '/../../../lib/Settings/profiles/*.json') ?: []);
		self::assertNotSame([], $files);

		$sets = [];
		foreach ($files as $file) {
			$data = json_decode(json: (string)file_get_contents(filename: $file), associative: true, flags: JSON_THROW_ON_ERROR);
			$sets[basename($file)] = ($data['x-openregister']['seedData']['objects'] ?? []);
		}

		return $sets;

	}//end seedsPerSet()

	/**
	 * Scenario "Seed data present after install": at least three governance bodies, meetings and
	 * motions are seeded. A motion is a decision of decisionType motion since the Motion schema
	 * was folded into Decision.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-019-seed-data-loaded-on-install
	 */
	public function testTheExampleSetsSeedAtLeastThreeGovernanceBodiesMeetingsAndMotions(): void {
		$slugs = ['governance-body' => [], 'meeting' => []];
		$motions = [];
		foreach (self::seedsPerSet() as $objects) {
			foreach (array_keys($slugs) as $schema) {
				foreach (($objects[$schema] ?? []) as $object) {
					$slugs[$schema][(string)$object['slug']] = true;
				}
			}

			foreach (($objects['decision'] ?? []) as $decision) {
				if (($decision['decisionType'] ?? null) === 'motion') {
					$motions[(string)$decision['slug']] = true;
				}
			}
		}

		self::assertGreaterThanOrEqual(3, count($slugs['governance-body']));
		self::assertGreaterThanOrEqual(3, count($slugs['meeting']));
		self::assertGreaterThanOrEqual(3, count($motions));

	}//end testTheExampleSetsSeedAtLeastThreeGovernanceBodiesMeetingsAndMotions()

	/**
	 * Scenario "Seed data import is idempotent": no slug repeats inside one schema of one set, so an upsert by slug adds no duplicate.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-019-seed-data-loaded-on-install
	 */
	public function testNoSeedSlugRepeatsWithinASchemaOfAnExampleSet(): void {
		foreach (self::seedsPerSet() as $set => $objects) {
			foreach ($objects as $schema => $list) {
				$slugs = array_map(static fn (array $object): string => (string)($object['slug'] ?? ''), $list);
				self::assertNotContains('', $slugs, "A seed in {$set} / {$schema} has no slug");
				self::assertSame(
					count($slugs),
					count(array_unique($slugs)),
					"A slug repeats in {$set} / {$schema}"
				);
			}
		}

	}//end testNoSeedSlugRepeatsWithinASchemaOfAnExampleSet()

	/**
	 * Scenarios of REQ-SDM-020: the decision schema takes part in the mail linking.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-020-email-to-decision-linking-via-mail-metadata
	 */
	public function testTheDecisionSchemaIsMailEnabledAndRegistersNoMailFieldOfItsOwn(): void {
		$schema = MergedRegisterSchema::forSlug(slug: 'decision');

		self::assertTrue($schema['x-openregister']['mailEnabled']);
		self::assertArrayNotHasKey('_mail', (array)$schema['properties']);

	}//end testTheDecisionSchemaIsMailEnabledAndRegistersNoMailFieldOfItsOwn()

	/**
	 * Scenarios of REQ-SDM-021: the decision carries a filterable publication state and a publication timestamp.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-021-resolution-register-supports-ori-publication
	 */
	public function testTheDecisionCarriesAFilterablePublicationStateAndTimestamp(): void {
		$props = MergedRegisterSchema::forSlug(slug: 'decision')['properties'];

		self::assertTrue($props['isPublished']['facetable']);
		self::assertSame(['internal', 'public', 'confidential'], $props['isPublished']['enum']);
		self::assertSame('date-time', $props['publishedAt']['format']);
		self::assertSame(['decidiq-publication-flow'], $props['isPublished']['authorization']['update']);
		self::assertSame(['decidiq-publication-flow'], $props['publishedAt']['authorization']['update']);

	}//end testTheDecisionCarriesAFilterablePublicationStateAndTimestamp()
}//end class
