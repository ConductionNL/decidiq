<?php

/**
 * The app store metadata declares the licence the repository ships under.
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
 * @spec openspec/specs/app-foundation/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\AppInfo;

use PHPUnit\Framework\TestCase;

/**
 * Licence metadata in appinfo/info.xml.
 *
 * @spec openspec/specs/app-foundation/spec.md
 */
class InfoXmlLicenceTest extends TestCase {

	/**
	 * The parsed info.xml.
	 *
	 * @return \SimpleXMLElement
	 */
	private static function info(): \SimpleXMLElement {
		// String parse, not simplexml_load_file(): under the Nextcloud bootstrap
		// the libxml external entity loader returns null and load_file() then
		// returns false for a well-formed info.xml (see ConnectionReportJobTest).
		$xml = simplexml_load_string((string)file_get_contents(__DIR__ . '/../../../appinfo/info.xml'));
		self::assertNotFalse($xml);
		return $xml;

	}//end info()

	/**
	 * Scenario: info.xml licence equals the repository licence. The one licence
	 * element is EUPL-1.2, as composer.json and package.json say, and no element
	 * declares AGPL.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/app-foundation/spec.md
	 */
	public function testTheLicenceIsTheRepositoryLicence(): void {
		$licences = array_map('strval', iterator_to_array(self::info()->licence, false));
		self::assertSame(['EUPL-1.2'], $licences);

		foreach (['composer.json', 'package.json'] as $manifest) {
			$doc = json_decode((string)file_get_contents(__DIR__ . '/../../../' . $manifest), true, 512, JSON_THROW_ON_ERROR);
			self::assertSame('EUPL-1.2', $doc['license'], $manifest);
		}

		self::assertStringNotContainsStringIgnoringCase('agpl', (string)file_get_contents(__DIR__ . '/../../../appinfo/info.xml'));

	}//end testTheLicenceIsTheRepositoryLicence()

	/**
	 * Scenario: description and metadata agree. Every description names the
	 * licence the licence element declares.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/app-foundation/spec.md
	 */
	public function testEveryDescriptionNamesTheDeclaredLicence(): void {
		$info    = self::info();
		$licence = (string)$info->licence;
		$checked = 0;
		foreach ($info->description as $description) {
			self::assertStringContainsString($licence, (string)$description);
			$checked++;
		}

		self::assertGreaterThan(0, $checked);

	}//end testEveryDescriptionNamesTheDeclaredLicence()
}//end class
