<?php

/**
 * The works-council consultation list is reached on a route spelled in English.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Frontend
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/member-onboarding-in-plain-words/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Frontend;

use PHPUnit\Framework\TestCase;

/**
 * Reads the shipped manifest fragments and checks the works-council route.
 *
 * @spec openspec/specs/member-onboarding-in-plain-words/spec.md
 */
class WorksCouncilRouteTest extends TestCase {

	/**
	 * Every page route declared by the base manifest and its fragments.
	 *
	 * @return array<string,string> Route by page id.
	 */
	private static function routes(): array {
		$root  = dirname(__DIR__, 3);
		$files = array_merge([$root . '/src/manifest.json'], (glob($root . '/src/manifest.d/*.json') ?: []));
		$out   = [];
		foreach ($files as $file) {
			$manifest = json_decode((string)file_get_contents($file), true);
			foreach ((array)($manifest['pages'] ?? []) as $page) {
				if (isset($page['id'], $page['route']) === true) {
					$out[$page['id']] = $page['route'];
				}
			}
		}

		return $out;

	}//end routes()

	/**
	 * Scenario: A reader opens the works-council list. Its route reads
	 * /works-council-consultations and the retired Dutch route is gone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/member-onboarding-in-plain-words/spec.md
	 */
	public function testTheWorksCouncilListRouteReadsInEnglish(): void {
		$routes = self::routes();

		self::assertSame('/works-council-consultations', ($routes['WorksCouncilConsultations'] ?? null));
		foreach ($routes as $route) {
			self::assertStringNotContainsString('wor-trajecten', $route);
		}
	}//end testTheWorksCouncilListRouteReadsInEnglish()
}//end class
