<?php

/**
 * The VvE decision templates are DecisionTemplate seeds, and the VvE-only
 * template schemas they replaced stay declared but inactive.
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
 * @spec openspec/specs/vve-alv-pack/spec.md#scenario-the-six-built-in-vve-templates-exist-as-decisiontemplate-objects
 * @spec openspec/specs/vve-alv-pack/spec.md#scenario-vvedecisiontemplate-and-modelreglementpreset-remain-readable-but-inactive
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Service\SettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-VVE-010: VveDecisionTemplate and ModelreglementPreset superseded by DecisionTemplate.
 */
class VveAlvPackRegisterTest extends TestCase {

	/**
	 * The six template categories a VvE resolution comes in.
	 */
	private const VVE_CATEGORIES = [
		'amendment-internal-regulations',
		'annual-accounts',
		'authorisation-above-threshold',
		'discharge',
		'mjop-adoption',
		'reserve-fund-contribution',
	];

	/**
	 * The association profile's decision-template seeds that are VvE resolutions.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function associationResolutions(): array {
		$path    = __DIR__ . '/../../../lib/Settings/profiles/association.json';
		$profile = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
		$seeds   = ($profile['x-openregister']['seedData']['objects']['decision-template'] ?? []);

		return array_values(
			array_filter(
				$seeds,
				static fn (array $seed): bool => ($seed['decisionType'] ?? null) === 'resolution'
					&& ($seed['context'] ?? null) === 'association'
			)
		);
	}

	/**
	 * Scenario "The six built-in VvE templates exist as DecisionTemplate objects":
	 * every one of the six categories is seeded as an association resolution.
	 *
	 * @return void
	 */
	public function testEveryVveCategoryIsSeededAsAnAssociationResolution(): void {
		$categories = array_values(array_unique(array_column(self::associationResolutions(), 'templateCategory')));
		sort($categories);

		self::assertSame(self::VVE_CATEGORIES, $categories);
	}

	/**
	 * Scenario "The six built-in VvE templates exist as DecisionTemplate objects":
	 * each seed carries a proposed text and the regulation it rests on.
	 *
	 * @return void
	 */
	public function testEachVveResolutionCarriesItsTextAndRegulationSource(): void {
		$resolutions = self::associationResolutions();
		self::assertNotSame([], $resolutions);

		foreach ($resolutions as $seed) {
			$label = (string)($seed['slug'] ?? $seed['templateCategory']);
			self::assertNotSame('', trim((string)($seed['proposedText'] ?? '')), $label . ' has a proposed text');
			self::assertNotSame('', trim((string)($seed['regulationSource'] ?? '')), $label . ' names its regulation source');
		}
	}

	/**
	 * The two VvE-only template schemas.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function supersededVveSchemas(): array {
		return [
			'VvE decision template' => ['VveDecisionTemplate'],
			'modelreglement preset' => ['ModelreglementPreset'],
		];
	}

	/**
	 * Scenario "VveDecisionTemplate and ModelreglementPreset remain readable but
	 * inactive": the schema is still declared with its properties, inactive, and
	 * never hard deletes, so its existing objects stay readable.
	 *
	 * @param string $key The schema component name.
	 *
	 * @return void
	 */
	#[DataProvider('supersededVveSchemas')]
	public function testTheVveTemplateSchemaIsInactiveButKept(string $key): void {
		$schemas = (SettingsService::shippedRegisterDescriptor()['components']['schemas'] ?? []);

		self::assertArrayHasKey($key, $schemas, $key . ' is still declared');
		self::assertNotSame([], ($schemas[$key]['properties'] ?? []), $key . ' keeps its properties');
		self::assertFalse($schemas[$key]['x-openregister']['active'], $key . ' is inactive');
		self::assertFalse($schemas[$key]['x-openregister']['hardDelete'], $key . ' keeps its objects');
	}
}//end class
