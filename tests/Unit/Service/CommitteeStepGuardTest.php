<?php

/**
 * Unit tests for CommitteeStepGuard and AppIdentity: the two identifiers
 * they name exist where the rest of the system reads them.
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
 * @spec openspec/changes/archive/2026-11-29-the-decision-as-a-walked-process/specs/decision-as-a-walked-process/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Service\CommitteeStepGuard;
use PHPUnit\Framework\TestCase;

final class CommitteeStepGuardTest extends TestCase {

	/**
	 * The committee step kind is a stepKind value the DecisionStage schema declares.
	 *
	 * @return void
	 */
	public function testTheCommitteeKindIsADeclaredStepKind(): void {
		$file = __DIR__ . '/../../../lib/Settings/register.d/89-a-stage-carries-its-step-configuration.json';
		$data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

		$this->assertContains(
			CommitteeStepGuard::STEP_KIND_COMMITTEE,
			$data['components']['schemas']['DecisionStage']['properties']['stepKind']['enum']
		);
	}//end testTheCommitteeKindIsADeclaredStepKind()

	/**
	 * The app id the kernel names is the id in appinfo/info.xml.
	 *
	 * The file is read as a string: Nextcloud's boot replaces libxml's
	 * external entity loader, so simplexml_load_file() cannot open a path.
	 *
	 * @return void
	 */
	public function testTheAppIdIsTheOneInInfoXml(): void {
		$info = simplexml_load_string((string) file_get_contents(__DIR__ . '/../../../appinfo/info.xml'));
		$this->assertNotFalse($info);
		$this->assertSame((string) $info->id, AppIdentity::APP_ID);
	}//end testTheAppIdIsTheOneInInfoXml()
}//end class
