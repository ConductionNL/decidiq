<?php

/**
 * Architecture tests for what decidiq leaves to OpenRegister in records
 * management: MDTO serialisation, the retention calculation and any
 * retention trigger OpenRegister cannot express yet.
 *
 * Decidiq's part is to let OpenRegister do it: the dossier schema switches
 * OpenRegister's archive configuration on, stores no disposition date of its
 * own, and no decidiq class writes MDTO or computes an archiefactiedatum.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service\Records
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-002-dossier-level-mdto-via-openregister
 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-003-retention-via-openregister-selectielijst-and-retentionservice
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service\Records;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Decidiq builds no MDTO, retention or trigger code of its own.
 */
#[CoversNothing]
class RecordsLeftToOpenRegisterTest extends TestCase {

	private const FRAGMENT = __DIR__ . '/../../../../lib/Settings/register.d/115-records-management-archiving.json';

	private const LIB = __DIR__ . '/../../../../lib';

	private const DESIGN = __DIR__ . '/../../../../openspec/changes/archive/2026-11-29-records-management-archiving/design.md';

	/**
	 * The archival dossier schema as the register fragment ships it.
	 *
	 * @return array<string, mixed>
	 */
	private static function dossierSchema(): array {
		$fragment = json_decode((string)file_get_contents(self::FRAGMENT), true, 512, JSON_THROW_ON_ERROR);

		return $fragment['components']['schemas']['ArchivalDossier'];
	}//end dossierSchema()

	/**
	 * Every PHP file under lib/, as relative path => source.
	 *
	 * @return array<string, string>
	 */
	private static function libSources(): array {
		$root    = (string)realpath(self::LIB);
		$sources = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
			if ($file->getExtension() === 'php') {
				$sources[substr($file->getPathname(), strlen($root) + 1)] = (string)file_get_contents($file->getPathname());
			}
		}

		return $sources;
	}//end libSources()

	/**
	 * Scenario "Dossier is MDTO-describable through OR fields" and "Members need
	 * no decidiq-side MDTO derivation": no decidiq class is an MDTO mapper,
	 * serializer or derivation; OpenRegister's MdtoXmlGenerator serves the record.
	 *
	 * @return void
	 */
	public function testNoDecidiqCodeWritesOrDerivesMdto(): void {
		$offenders = [];
		foreach (self::libSources() as $path => $source) {
			if (preg_match('/mdto/i', basename($path)) === 1
				|| preg_match('/\b(class|function)\s+\w*mdto\w*/i', $source) === 1
				|| preg_match('/(XMLWriter|DOMDocument|SimpleXMLElement)/', $source) === 1 && stripos($source, 'mdto') !== false
			) {
				$offenders[] = $path;
			}
		}

		self::assertSame([], $offenders, 'decidiq must not map, serialize or derive MDTO; OpenRegister does');
	}//end testNoDecidiqCodeWritesOrDerivesMdto()

	/**
	 * Scenario "Dossier is MDTO-describable through OR fields": the dossier
	 * schema switches OpenRegister's archive configuration on with its
	 * Selectielijst category, so OpenRegister fills `retention` with the
	 * classificatie and waardering it resolves.
	 *
	 * @return void
	 */
	public function testTheDossierSchemaHandsRetentionToOpenRegister(): void {
		$archive = self::dossierSchema()['archive'] ?? [];

		self::assertTrue($archive['enabled'] ?? false, 'OpenRegister applies archival metadata only to an archive-enabled schema');
		self::assertSame('2.1', $archive['classification'] ?? null, 'the Selectielijst category OpenRegister resolves');
		self::assertSame('selectielijstCategorie', $archive['classificationProperty'] ?? null);
		self::assertArrayHasKey('selectielijstCategorie', self::dossierSchema()['properties']);
	}//end testTheDossierSchemaHandsRetentionToOpenRegister()

	/**
	 * Scenario "Destruction-category retention resolved by OpenRegister":
	 * decidiq keeps no disposition date of its own. The dossier's properties
	 * hold no archiefactiedatum, bewaartermijn or archiefnominatie, and no
	 * date property other than when the records were gathered and frozen.
	 *
	 * @return void
	 */
	public function testTheDossierStoresNoDispositionDateOfItsOwn(): void {
		$properties = self::dossierSchema()['properties'];

		foreach (['archiefactiedatum', 'bewaartermijn', 'archiefnominatie', 'retention', 'dispositionDate', 'destructionDate', 'transferDate'] as $field) {
			self::assertArrayNotHasKey($field, $properties, $field . ' is OpenRegister\'s, in the persisted retention field');
		}

		$dates = array_keys(array_filter($properties, static fn (array $property): bool => in_array($property['format'] ?? null, ['date', 'date-time'], true)));
		sort($dates);
		self::assertSame(['assembledAt', 'closedAt'], $dates);
		self::assertSame(['transfer', 'destruction'], $properties['disposition']['enum'], 'disposition is the route, not a date');
	}//end testTheDossierStoresNoDispositionDateOfItsOwn()

	/**
	 * Scenarios "Destruction-category retention resolved by OpenRegister" and
	 * "An inexpressible trigger becomes an OR follow-up, not decidiq code": no
	 * decidiq class computes an archiefactiedatum or a council-term trigger,
	 * and the design records the council-term trigger as an OpenRegister
	 * follow-up.
	 *
	 * @return void
	 */
	public function testNoLocalRetentionCalculatorAndTheTriggerIsAnOpenRegisterFollowUp(): void {
		$offenders = [];
		foreach (self::libSources() as $path => $source) {
			if (preg_match('/archiefactiedatum|bewaartermijn|council.?term|raadsperiode/i', $source) === 1) {
				$offenders[] = $path;
			}
		}

		self::assertSame([], $offenders, 'retention dates and triggers are computed by OpenRegister');

		$design = (string)file_get_contents(self::DESIGN);
		self::assertStringContainsString('first-class council-term trigger are OR\'s', $design);
		self::assertStringContainsString('`end-of-council-term` via OR\'s `eigenschap` afleidingswijze vs a first-class OR trigger (provisional: `eigenschap` + OR follow-up)', $design);
	}//end testNoLocalRetentionCalculatorAndTheTriggerIsAnOpenRegisterFollowUp()
}//end class
