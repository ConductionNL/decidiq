<?php

/**
 * The MCP provider interface resolves at runtime, so composer does not require OpenRegister and CI has a stub.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/mcp-tools/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Mcp;

use PHPUnit\Framework\TestCase;

/**
 * Reads composer.json and the test stubs.
 *
 * @spec openspec/specs/mcp-tools/spec.md
 */
class McpProviderResolutionTest extends TestCase {

	/**
	 * Scenario: Provider resolves interface without composer entry. composer
	 * requires no openregister package and the CI stub of the interface ships.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	public function testTheInterfaceNeedsNoComposerEntryAndHasACiStub(): void {
		$root     = dirname(__DIR__, 3);
		$composer = json_decode((string)file_get_contents($root . '/composer.json'), true);

		self::assertArrayNotHasKey('openregister/openregister', (array)($composer['require'] ?? []));
		self::assertFileExists($root . '/tests/Stubs/Mcp/IMcpToolProvider.php');
		self::assertStringContainsString('interface IMcpToolProvider', (string)file_get_contents($root . '/tests/Stubs/Mcp/IMcpToolProvider.php'));
	}//end testTheInterfaceNeedsNoComposerEntryAndHasACiStub()
}//end class
