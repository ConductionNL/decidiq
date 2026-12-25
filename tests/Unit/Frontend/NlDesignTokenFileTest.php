<?php

/**
 * The NL Design System token file and its primary colour mapping.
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
 * @spec openspec/specs/nl-design-theming/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Frontend;

use PHPUnit\Framework\TestCase;

/**
 * Source test for nl-design-theming.
 *
 * @spec openspec/specs/nl-design-theming/spec.md
 */
class NlDesignTokenFileTest extends TestCase {

	/**
	 * Scenario: Token file exists and maps primary colour. The file is shipped
	 * and maps --nldesign-color-brand-1 to Nextcloud's --color-primary.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/nl-design-theming/spec.md
	 */
	public function testTheTokenFileMapsTheBrandColourToThePrimaryColour(): void {
		$path = dirname(__DIR__, 3).'/src/assets/nl-design.css';
		self::assertFileExists(filename: $path);

		self::assertMatchesRegularExpression(
			pattern: '/--nldesign-color-brand-1:\s*var\(--color-primary\)\s*;/',
			string: (string)file_get_contents(filename: $path)
		);

	}//end testTheTokenFileMapsTheBrandColourToThePrimaryColour()

}//end class
