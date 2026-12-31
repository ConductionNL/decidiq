<?php

/**
 * Unit tests for the ADR-037 modular register fragment deep-merge.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/register-seed-data/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * Verifies that disjoint register fragments union cleanly so concurrent
 * OpenSpec change builds never collide on the shared register file (ADR-037).
 */
final class RegisterFragmentMergeTest extends TestCase {
	/**
	 * Merge one fragment over a base with RegisterFragmentMerger::deepMerge().
	 *
	 * @param array<mixed> $base Base config.
	 * @param array<mixed> $overlay Fragment.
	 *
	 * @return array<mixed> Merged config.
	 */
	private function merge(array $base, array $overlay): array {
		return RegisterFragmentMerger::deepMerge(base: $base, overlay: $overlay);
	}//end merge()

	/**
	 * Two fragments adding disjoint OpenAPI schemas/paths union by key.
	 *
	 * @return void
	 */
	public function testDisjointFragmentsUnionSchemasAndPaths(): void {
		$base = [
			'components' => ['schemas' => ['Existing' => ['type' => 'object']]],
			'paths' => ['/existing' => ['get' => []]],
		];

		$base = $this->merge(
			$base,
			[
				'components' => ['schemas' => ['AlphaMotion' => ['type' => 'object']]],
				'paths' => ['/alpha' => ['get' => []]],
			]
		);
		$base = $this->merge(
			$base,
			[
				'components' => ['schemas' => ['BetaDecision' => ['type' => 'object']]],
				'paths' => ['/beta' => ['post' => []]],
			]
		);

		$this->assertArrayHasKey('Existing', $base['components']['schemas']);
		$this->assertArrayHasKey('AlphaMotion', $base['components']['schemas']);
		$this->assertArrayHasKey('BetaDecision', $base['components']['schemas']);
		$this->assertCount(3, $base['components']['schemas']);
		$this->assertArrayHasKey('/existing', $base['paths']);
		$this->assertArrayHasKey('/alpha', $base['paths']);
		$this->assertArrayHasKey('/beta', $base['paths']);
	}//end testDisjointFragmentsUnionSchemasAndPaths()

	/**
	 * List arrays are concatenated; scalars overwrite.
	 *
	 * @return void
	 */
	public function testListsConcatenateAndScalarsOverwrite(): void {
		$merged = $this->merge(
			['required' => ['a', 'b'], 'info' => ['version' => '0.1.0']],
			['required' => ['c'], 'info' => ['version' => '0.2.0']]
		);
		$this->assertSame(['a', 'b', 'c'], $merged['required']);
		$this->assertSame('0.2.0', $merged['info']['version']);
	}//end testListsConcatenateAndScalarsOverwrite()

	/**
	 * Seed objects a fragment declares under x-openregister.seedData.objects reach the merged config next to the base's.
	 *
	 * @return void
	 */
	public function testFragmentSeedObjectsSurviveTheMerge(): void {
		$base = ['x-openregister' => ['seedData' => ['objects' => ['process-template' => [['name' => 'Standard']]]]]];

		$fragment = ['process-template' => [['name' => 'Urgent']], 'governance-body' => [['name' => 'Board']]];
		$merged   = $this->merge(base: $base, overlay: ['x-openregister' => ['seedData' => ['objects' => $fragment]]]);

		$objects = $merged['x-openregister']['seedData']['objects'];
		$this->assertSame(expected: ['Standard', 'Urgent'], actual: array_column($objects['process-template'], 'name'));
		$this->assertSame(expected: ['Board'], actual: array_column($objects['governance-body'], 'name'));
	}//end testFragmentSeedObjectsSurviveTheMerge()
}//end class
