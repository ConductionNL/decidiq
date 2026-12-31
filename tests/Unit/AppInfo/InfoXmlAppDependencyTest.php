<?php

/**
 * info.xml documents every app the manifest depends on.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/beta-alignment/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\AppInfo;

use DOMComment;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;

/**
 * Scenario "OpenRegister dependency is documented in info.xml".
 *
 * @spec openspec/specs/beta-alignment/spec.md
 */
class InfoXmlAppDependencyTest extends TestCase {

	/**
	 * Every app in src/manifest.json's dependencies is named in a comment inside
	 * info.xml's dependencies block, since app-info.xsd has no element for it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beta-alignment/spec.md
	 */
	public function testEveryManifestDependencyIsNamedInTheDependenciesBlock(): void {
		$root = __DIR__ . '/../../..';
		$manifest = json_decode((string)file_get_contents($root . '/src/manifest.json'), true);
		$xml = new DOMDocument();
		// Parsed from a string: the Nextcloud test bootstrap's entity loader refuses file loads.
		self::assertTrue($xml->loadXML((string)file_get_contents($root . '/appinfo/info.xml')));

		$comments = '';
		foreach ((new DOMXPath($xml))->query('/info/dependencies/comment()') as $comment) {
			self::assertInstanceOf(DOMComment::class, $comment);
			$comments .= $comment->data;
		}

		self::assertContains('openregister', $manifest['dependencies']);
		foreach ($manifest['dependencies'] as $app) {
			self::assertStringContainsStringIgnoringCase($app, $comments, $app . ' is documented as a dependency');
		}

		self::assertMatchesRegularExpression('/App dependency[^:]*:\s*OpenRegister/', $comments, 'named as the required data layer');
	}//end testEveryManifestDependencyIsNamedInTheDependenciesBlock()
}//end class
